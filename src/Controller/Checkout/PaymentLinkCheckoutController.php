<?php

declare(strict_types=1);

namespace App\Controller\Checkout;

use App\Api\CreateOrderHandler;
use App\Api\GatewayException;
use App\Api\JsonBody;
use App\Api\PayloadBuilder;
use App\Entity\Customer;
use App\Entity\Order;
use App\Entity\PaymentLink;
use App\Controller\Api\PaymentLinkController;
use App\Repository\ChargeRepository;
use App\Repository\OrderRepository;
use App\Repository\PaymentLinkRepository;
use App\Webhooks\ChargeCancellation;
use App\Webhooks\ChargeSettlement;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

/**
 * Hosted fake checkout for payment links (RequestBin-style public routing):
 * GET /payment-links/{id} renders the page; POST .../pay creates the order
 * through the same handler as POST /orders; POST .../settle simulates the
 * bank outcome for pending pix/boleto orders.
 */
#[AsController]
class PaymentLinkCheckoutController
{
    public function __construct(
        private Environment $twig,
        private PaymentLinkRepository $links,
        private OrderRepository $orders,
        private ChargeRepository $charges,
        private CreateOrderHandler $handler,
        private ChargeSettlement $settlement,
        private ChargeCancellation $cancellation,
        private EntityManagerInterface $em,
        #[Autowire('%env(GATEWAY_WEBHOOK_SECRET)%')]
        private string $webhookSecret,
    ) {
    }

    #[Route('/payment-links/{linkId}', name: 'checkout_payment_link', methods: ['GET'])]
    public function checkout(string $linkId, Request $request): Response
    {
        $link = $this->requireLink($linkId);
        $link->incrementSessions();
        $this->em->flush();

        return new Response($this->twig->render('checkout/payment_link.html.twig', [
            'link' => $link,
            'payload' => PaymentLinkController::payload($link, $request->getSchemeAndHttpHost()),
            'total' => number_format($link->getTotalCost() / 100, 2, ',', '.'),
            'expired' => $link->isExpired(),
        ]));
    }

    #[Route('/payment-links/{linkId}/pay', name: 'checkout_payment_link_pay', methods: ['POST'])]
    public function pay(string $linkId, Request $request): JsonResponse
    {
        $link = $this->requireLink($linkId);

        if ($link->getStatus() !== PaymentLink::STATUS_ACTIVE) {
            throw new GatewayException('payment link is not active', 400);
        }
        if ($link->isExpired()) {
            throw new GatewayException('payment link expired', 400);
        }
        if ($link->getMaxPaidSessions() !== null && $link->getTotalPaidSessions() >= $link->getMaxPaidSessions()) {
            throw new GatewayException('payment link reached max_paid_sessions', 400);
        }

        $body = JsonBody::parse($request);
        $method = (string) ($body['payment_method'] ?? '');
        if (!$link->isMethodAccepted($method)) {
            throw new GatewayException(\sprintf('payment method "%s" is not accepted by this link (%s)', $method, implode(', ', $link->getAcceptedPaymentMethods())), 400);
        }

        $payment = $this->buildPayment($link, $method, $body);
        $order = $this->handler->handle([
            'items' => array_map(static fn (array $item) => [
                'code' => 'link-'.substr($link->getId(), 0, 8),
                'description' => $item['name'] ?? $item['description'] ?? 'Item do link de pagamento',
                'amount' => $item['amount'],
                'quantity' => $item['quantity'] ?? 1,
            ], $link->getItems()),
            'customer' => $this->buildCustomer($body),
            'payments' => [$payment],
            'metadata' => ['payment_link_id' => $link->getId()],
            'closed' => true,
        ]);

        if ($order->getStatus() === Order::STATUS_PAID) {
            $link->incrementPaidSessions();
        }
        $this->em->flush();

        return new JsonResponse([
            'order_id' => $order->getId(),
            'order_status' => $order->getStatus(),
            'charge' => PayloadBuilder::charge($order->getCharges()->first()),
            'success_url' => $link->getSuccessUrl(),
        ]);
    }

    /**
     * Simulates the bank outcome for orders created from the checkout
     * (pending pix/boleto): the "já paguei" button.
     */
    #[Route('/payment-links/{linkId}/settle', name: 'checkout_payment_link_settle', methods: ['POST'])]
    public function settle(string $linkId, Request $request): JsonResponse
    {
        $link = $this->requireLink($linkId);
        $body = JsonBody::parse($request);

        $order = $this->orders->find((string) ($body['order_id'] ?? ''));
        $orderLinkId = is_array($order?->getMetadata()) ? ($order->getMetadata()['payment_link_id'] ?? null) : null;
        if ($order === null || $orderLinkId !== $link->getId()) {
            throw new GatewayException('order not found for this payment link', 404);
        }

        $outcome = ($body['outcome'] ?? 'paid') === 'failed' ? ChargeSettlement::OUTCOME_FAILED : ChargeSettlement::OUTCOME_PAID;
        $charge = $order->getCharges()->first();

        $result = $outcome === ChargeSettlement::OUTCOME_PAID
            ? $this->settlement->settle($charge, ChargeSettlement::OUTCOME_PAID, 'Paid from payment link checkout')
            : $this->settlement->settle($charge, ChargeSettlement::OUTCOME_FAILED, 'Failed from payment link checkout');

        if ($order->getStatus() === Order::STATUS_PAID) {
            $link->incrementPaidSessions();
        }
        $this->em->flush();

        return new JsonResponse([
            'order_id' => $order->getId(),
            'order_status' => $order->getStatus(),
            'charge_status' => $result['charge'],
            'success_url' => $link->getSuccessUrl(),
        ]);
    }

    private function requireLink(string $id): PaymentLink
    {
        $link = $this->links->find($id);
        if ($link === null) {
            throw new GatewayException(\sprintf('payment link not found: %s', $id), 404);
        }

        return $link;
    }

    private function buildPayment(PaymentLink $link, string $method, array $body): array
    {
        $payment = ['payment_method' => $method];

        if ($method === PaymentLink::METHOD_CARD) {
            $card = $body['card'] ?? null;
            if (!is_array($card) || !isset($card['number'])) {
                throw new GatewayException('card is required (number, holder_name, exp_month, exp_year)', 400);
            }
            $payment['credit_card'] = ['card' => $card];

            return $payment;
        }

        if ($method === PaymentLink::METHOD_PIX) {
            $payment['pix'] = ['expires_in' => max(30, (int) ($body['expires_in'] ?? 600))];

            return $payment;
        }

        $payment['boleto'] = [];
        if (isset($body['due_at']) && is_string($body['due_at'])) {
            $payment['boleto']['due_at'] = $body['due_at'];
        }

        return $payment;
    }

    private function buildCustomer(array $body): array
    {
        return [
            'name' => (string) ($body['name'] ?? '') !== '' ? (string) $body['name'] : 'Consumidor do checkout',
            'email' => (string) ($body['email'] ?? '') !== '' ? (string) $body['email'] : 'checkout@paymentlink.local',
        ];
    }
}
