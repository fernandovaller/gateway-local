<?php

declare(strict_types=1);

namespace App\Webhooks;

use App\Api\OrderStatusSync;
use App\Entity\Charge;
use App\Entity\Order;
use App\Entity\Transaction;
use App\Webhooks\WebhookDispatcher;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Applies a bank-like outcome (paid/failed) to a pending Pix or boleto
 * charge and fires the corresponding webhooks. Shared by the CLI settle
 * command, the auto-pay worker and (in M3) the dashboard.
 */
class ChargeSettlement
{
    public const OUTCOME_PAID = 'paid';
    public const OUTCOME_FAILED = 'failed';

    public function __construct(
        private EntityManagerInterface $em,
        private WebhookDispatcher $webhooks,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * Settles a charge; already-terminal charges are ignored.
     *
     * @return array{charge: ?string, order: ?string} final statuses or null when nothing changed
     */
    public function settle(Charge $charge, string $outcome, ?string $detail = null): array
    {
        if (in_array($charge->getStatus(), [Charge::STATUS_PAID, Charge::STATUS_FAILED, Charge::STATUS_CANCELED], true)) {
            return ['charge' => null, 'order' => null];
        }

        $order = $charge->getOrder();
        $orderWasPaid = $order->getStatus() === Order::STATUS_PAID;
        $orderWasFailed = $order->getStatus() === Order::STATUS_FAILED;

        $transaction = $charge->getLastTransaction();

        if ($outcome === self::OUTCOME_PAID) {
            if ($transaction !== null) {
                $transaction->setStatus(Transaction::STATUS_CAPTURED);
                $transaction->setSuccess(true);
                $transaction->setAcquirerReturnCode('0000');
                $transaction->setAcquirerMessage($detail ?? 'Approved (simulated)');
                $transaction->setGatewayResponse([
                    'code' => '0000',
                    'message' => $detail ?? 'Approved (simulated)',
                ]);
            }

            $charge->setStatus(Charge::STATUS_PAID);
            $charge->setPaidAmount($charge->getAmount());
        } else {
            if ($transaction !== null) {
                $transaction->setStatus(Transaction::STATUS_FAILED);
                $transaction->setSuccess(false);
                $transaction->setAcquirerReturnCode('simulated_failure');
                $transaction->setAcquirerMessage($detail ?? 'Payment failed (simulated)');
                $transaction->setGatewayResponse([
                    'code' => 'simulated_failure',
                    'message' => $detail ?? 'Payment failed (simulated)',
                ]);
            }

            $charge->setStatus(Charge::STATUS_FAILED);
        }

        $orderStatus = OrderStatusSync::sync($order);
        $this->em->flush();

        $chargeEvent = $outcome === self::OUTCOME_PAID
            ? WebhookEvents::CHARGE_PAID
            : WebhookEvents::CHARGE_PAYMENT_FAILED;
        $this->webhooks->dispatch($chargeEvent, $charge);

        if ($orderStatus === Order::STATUS_PAID && !$orderWasPaid) {
            $this->webhooks->dispatch(WebhookEvents::ORDER_PAID, $order);
        } elseif ($orderStatus === Order::STATUS_FAILED && !$orderWasFailed) {
            $this->webhooks->dispatch(WebhookEvents::ORDER_PAYMENT_FAILED, $order);
        } else {
            $this->webhooks->dispatch(WebhookEvents::CHARGE_UPDATED, $charge);
        }

        $this->logger?->info('Charge settled', ['charge' => $charge->getId(), 'outcome' => $outcome]);

        return ['charge' => $charge->getStatus(), 'order' => $orderStatus];
    }

    /**
     * Captures an authorized (auth_only) charge: charge -> 'paid',
     * transaction -> 'captured', order settles accordingly.
     *
     * @return array{charge: ?string, order: ?string}
     */
    public function capture(Charge $charge): array
    {
        if ($charge->getStatus() !== Charge::STATUS_AUTHORIZED_PENDING_CAPTURE) {
            return ['charge' => null, 'order' => null];
        }

        $order = $charge->getOrder();
        $orderWasPaid = $order->getStatus() === Order::STATUS_PAID;

        $transaction = $charge->getLastTransaction();
        $transaction?->setStatus(Transaction::STATUS_CAPTURED);
        $transaction?->setAcquirerReturnCode('0000');
        $transaction?->setAcquirerMessage('Captured (simulated)');
        $transaction?->setGatewayResponse(['code' => '0000', 'message' => 'Captured']);

        $charge->setStatus(Charge::STATUS_PAID);
        $charge->setPaidAmount($charge->getAmount());

        $orderStatus = OrderStatusSync::sync($order);
        $this->em->flush();

        $this->webhooks->dispatch(WebhookEvents::CHARGE_PAID, $charge);
        if ($orderStatus === Order::STATUS_PAID && !$orderWasPaid) {
            $this->webhooks->dispatch(WebhookEvents::ORDER_PAID, $order);
        }

        $this->logger?->info('Charge captured', ['charge' => $charge->getId()]);

        return ['charge' => $charge->getStatus(), 'order' => $orderStatus];
    }
}
