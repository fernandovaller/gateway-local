<?php

declare(strict_types=1);

namespace App\Webhooks;

use App\Api\GatewayException;
use App\Api\IdGenerator;
use App\Api\OrderStatusSync;
use App\Entity\Charge;
use App\Entity\Order;
use App\Entity\Transaction;
use App\Webhooks\WebhookDispatcher;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Charge cancellation (void) and refund flow, mirroring the real gateway's
 * DELETE /charges/{id} semantics:
 *
 * - pending charge  -> charge 'canceled', transaction 'canceled',
 *                      order eventually 'canceled' (+ order.canceled)
 * - paid credit card -> charge 'canceled' immediately, NEW transaction
 *                      'refunded' with operation_type 'cancel'
 *                      (+ charge.refunded, order 'canceled' when fully refunded)
 * - paid pix/boleto  -> charge 'processing', NEW transaction
 *                      'pending_refund' (+ charge.processing); the refund is
 *                      completed later (real acquirer lag) — dashboard button
 *                      or gateway:charge:settle --outcome=refund-complete
 */
class ChargeCancellation
{
    public function __construct(
        private EntityManagerInterface $em,
        private WebhookDispatcher $webhooks,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Cancels a pending charge before payment (void).
     *
     * @return array{charge: string, order: string}
     */
    public function cancelPending(Charge $charge, ?string $reason = null): array
    {
        $this->assertMutable($charge, [Charge::STATUS_PENDING, Charge::STATUS_AUTHORIZED_PENDING_CAPTURE]);
        $order = $charge->getOrder();
        $orderWasCanceled = $order->getStatus() === Order::STATUS_CANCELED;

        $transaction = $charge->getLastTransaction();
        $transaction?->setStatus(Transaction::STATUS_CANCELED);
        $transaction?->setGatewayResponse([
            'code' => 'canceled',
            'message' => $reason !== null ? 'Canceled (reason '.$reason.')' : 'Canceled',
        ]);

        $charge->setStatus(Charge::STATUS_CANCELED);
        $charge->setCanceledAmount($charge->getAmount());

        $orderStatus = OrderStatusSync::sync($order);
        $this->em->flush();

        $this->webhooks->dispatch(WebhookEvents::CHARGE_CANCELED, $charge);
        if ($orderStatus === Order::STATUS_CANCELED && !$orderWasCanceled) {
            $this->webhooks->dispatch(WebhookEvents::ORDER_CANCELED, $order);
        }

        $this->logger?->info('Charge canceled before payment', ['charge' => $charge->getId(), 'reason' => $reason]);

        return ['charge' => $charge->getStatus(), 'order' => $orderStatus];
    }

    /**
     * Refunds a paid charge (estorno), full or partial. Full refunds follow
     * the real gateway: credit card settles immediately (charge 'canceled',
     * NEW transaction 'refunded' with operation_type 'cancel'); pix/boleto
     * enter 'processing' with a 'pending_refund' transaction. Partial
     * refunds (amount < remaining balance) settle immediately into
     * 'partial_refunded' for every method (documented simplification).
     *
     * @return array{charge: string, order: string}
     */
    public function refund(Charge $charge, ?string $reason = null, ?int $amount = null): array
    {
        $this->assertMutable($charge, [Charge::STATUS_PAID, Charge::STATUS_PARTIAL_REFUNDED]);
        $total = $charge->getAmount();
        $already = $charge->getCanceledAmount();

        if ($amount !== null) {
            if ($amount <= 0 || $amount > $total) {
                throw new GatewayException('amount must be a positive integer up to the charge total', 400);
            }
            if ($already + $amount > $total) {
                throw new GatewayException(\sprintf('amount exceeds the refundable balance (%d of %d already refunded)', $already, $total), 400);
            }
        } else {
            $amount = $total - $already;
        }

        $order = $charge->getOrder();
        $source = $charge->getLastTransaction();

        $refundTx = new Transaction(IdGenerator::transactionId());
        $refundTx->setTransactionType($source?->getTransactionType() ?? $charge->getPaymentMethod());
        $refundTx->setAmount($amount);
        $refundTx->setInstallments($source?->getInstallments() ?? 1);
        $refundTx->setOperationType('cancel');
        $refundTx->setCard($source?->getCard());
        $refundTx->setAcquirerName($source?->getAcquirerName());
        $refundTx->setAcquirerTid($source?->getAcquirerTid());
        $refundTx->setAcquirerNsu($source?->getAcquirerNsu());
        $refundTx->setAcquirerReturnCode('0000');

        $refundMessage = $reason !== null ? 'Refunded (reason '.$reason.')' : 'Refunded';
        $isFull = ($already + $amount) === $total;

        if ($charge->getPaymentMethod() === Transaction::TYPE_CREDIT_CARD || !$isFull) {
            // Synchronous: credit card always; partial refunds for all methods.
            $refundTx->setStatus($isFull ? Transaction::STATUS_REFUNDED : Transaction::STATUS_PARTIAL_REFUNDED);
            $refundTx->setSuccess(true);
            $refundTx->setAcquirerMessage($refundMessage);
            $refundTx->setGatewayResponse(['code' => '0000', 'message' => $refundMessage]);

            if ($isFull) {
                $charge->setStatus(Charge::STATUS_CANCELED);
            } else {
                $charge->setStatus(Charge::STATUS_PARTIAL_REFUNDED);
            }
        } else {
            // Full pix/boleto refunds lag at the acquirer (two-phase).
            $refundTx->setStatus(Transaction::STATUS_PENDING_REFUND);
            $refundTx->setSuccess(false);

            $charge->setStatus(Charge::STATUS_PROCESSING);
        }

        $charge->setCanceledAmount($already + $amount);
        $charge->addTransaction($refundTx);

        $orderStatus = OrderStatusSync::sync($order);
        $this->em->flush();

        if ($charge->getStatus() === Charge::STATUS_PROCESSING) {
            $this->webhooks->dispatch(WebhookEvents::CHARGE_PROCESSING, $charge);
        } else {
            $this->webhooks->dispatch(WebhookEvents::CHARGE_REFUNDED, $charge);
        }
        $this->maybeDispatchOrderCanceled($order, $orderStatus);

        $this->logger?->info($isFull ? 'Charge refunded (full)' : 'Charge refunded (partial)', [
            'charge' => $charge->getId(),
            'method' => $charge->getPaymentMethod(),
            'amount' => $amount,
        ]);

        return ['charge' => $charge->getStatus(), 'order' => $orderStatus];
    }

    /**
     * Completes an in-flight pix/boleto refund: 'processing' -> 'canceled'.
     *
     * @return array{charge: string, order: string}
     */
    public function completeRefund(Charge $charge): array
    {
        $this->assertMutable($charge, [Charge::STATUS_PROCESSING]);

        $refundTx = $charge->getLastTransaction();
        if ($refundTx === null || $refundTx->getStatus() !== Transaction::STATUS_PENDING_REFUND) {
            throw new GatewayException('charge has no pending refund to complete', 400);
        }

        $refundTx->setStatus(Transaction::STATUS_REFUNDED);
        $refundTx->setSuccess(true);
        $refundTx->setAcquirerReturnCode('0000');
        $refundTx->setAcquirerMessage('Refund completed (simulated)');
        $refundTx->setGatewayResponse(['code' => '0000', 'message' => 'Refund completed']);

        $charge->setStatus(Charge::STATUS_CANCELED);
        $charge->setCanceledAmount($charge->getAmount());

        $orderStatus = OrderStatusSync::sync($order = $charge->getOrder());
        $this->em->flush();

        $this->webhooks->dispatch(WebhookEvents::CHARGE_REFUNDED, $charge);
        $this->maybeDispatchOrderCanceled($order, $orderStatus);

        return ['charge' => $charge->getStatus(), 'order' => $orderStatus];
    }

    /**
     * Simulator tool: opens a chargeback dispute on a paid (or partially
     * refunded) charge, per real vocabulary charge -> 'chargedback' and the
     * 'chargeback.received' event (replaces charge.chargedback, which the
     * real gateway retires by 2026-09).
     *
     * @return array{charge: string, order: string}
     */
    public function openChargeback(Charge $charge, ?string $reason = null): array
    {
        $this->assertMutable($charge, [Charge::STATUS_PAID, Charge::STATUS_PARTIAL_REFUNDED]);

        $order = $charge->getOrder();
        $charge->setStatus(Charge::STATUS_CHARGEDBACK);
        $orderStatus = OrderStatusSync::sync($order);
        $this->em->flush();

        $this->webhooks->dispatch(WebhookEvents::CHARGEBACK_RECEIVED, $charge);
        $this->logger?->info('Chargeback opened', ['charge' => $charge->getId(), 'reason' => $reason]);

        return ['charge' => $charge->getStatus(), 'order' => $orderStatus];
    }

    private function maybeDispatchOrderCanceled(Order $order, string $orderStatus): void
    {
        if ($orderStatus === Order::STATUS_CANCELED) {
            $this->webhooks->dispatch(WebhookEvents::ORDER_CANCELED, $order);
        }
    }

    private function assertMutable(Charge $charge, array $allowedFrom): void
    {
        if (!in_array($charge->getStatus(), $allowedFrom, true)) {
            throw new GatewayException(
                \sprintf('charge %s is in status "%s"; operation allowed from: %s', $charge->getId(), $charge->getStatus(), implode(', ', $allowedFrom)),
                400,
            );
        }
    }
}
