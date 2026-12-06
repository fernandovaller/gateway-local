<?php

declare(strict_types=1);

namespace App\Controller\Dashboard;

use App\Api\GatewayException;
use App\Entity\Charge;
use App\Entity\Order;
use App\Repository\ChargeRepository;
use App\Repository\OrderRepository;
use App\Webhooks\ChargeCancellation;
use App\Webhooks\ChargeSettlement;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[AsController]
class DashboardOrdersController
{
    public function __construct(
        private Environment $twig,
        private OrderRepository $orders,
        private ChargeRepository $charges,
        private ChargeSettlement $settlement,
        private ChargeCancellation $cancellation,
    ) {
    }

    #[Route('/dashboard/orders', name: 'dash_orders', methods: ['GET'])]
    public function list(Request $request): Response
    {
        $qb = $this->orders->createQueryBuilder('o')
            ->orderBy('o.createdAt', 'DESC');

        if ($status = (string) $request->query->get('status', '')) {
            $qb->where('o.status = :s')->setParameter('s', $status);
        }

        return new Response($this->twig->render('dashboard/orders.html.twig', [
            'orders' => $qb->setMaxResults(50)->getQuery()->getResult(),
            'status_filter' => $status,
            'available_statuses' => [
                Order::STATUS_OPEN, Order::STATUS_PENDING, Order::STATUS_PAID,
                Order::STATUS_FAILED, Order::STATUS_CANCELED,
            ],
        ]));
    }

    #[Route('/dashboard/orders/{orderId}', name: 'dash_order_show', methods: ['GET'])]
    public function show(string $orderId): Response
    {
        $order = $this->orders->find($orderId);
        if ($order === null) {
            throw new GatewayException(\sprintf('order not found: %s', $orderId), 404);
        }

        return new Response($this->twig->render('dashboard/order.html.twig', ['order' => $order]));
    }

    /**
     * Simulation actions on a charge: pay/fail (settlement), cancel/refund/
     * complete-refund (cancellation lifecycle).
     */
    #[Route('/dashboard/charges/{chargeId}/{action}', name: 'dash_charge_action', methods: ['POST'],
        requirements: ['action' => 'pay|fail|cancel|refund|capture|chargeback|complete-refund'])]
    public function chargeAction(string $chargeId, string $action, Request $request): RedirectResponse
    {
        $charge = $this->charges->find($chargeId);
        $orderId = $charge?->getOrder()->getId();

        if ($charge === null) {
            throw new GatewayException(\sprintf('charge not found: %s', $chargeId), 404);
        }

        try {
            $refundAmount = $action === 'refund' && (int) $request->request->get('amount', 0) > 0
                ? (int) $request->request->get('amount')
                : null;

            match ($action) {
                'pay' => $this->settlement->settle($charge, ChargeSettlement::OUTCOME_PAID, 'Paid from dashboard'),
                'fail' => $this->settlement->settle($charge, ChargeSettlement::OUTCOME_FAILED, 'Failed from dashboard'),
                'cancel' => $this->cancellation->cancelPending($charge),
                'refund' => $this->cancellation->refund($charge, null, $refundAmount),
                'capture' => $this->settlement->capture($charge),
                'chargeback' => $this->cancellation->openChargeback($charge, 'Opened from dashboard'),
                'complete-refund' => $this->cancellation->completeRefund($charge),
            };
        } catch (\Throwable $e) {
            $request->getSession()->getFlashBag()
                ->add($e instanceof GatewayException ? 'warning' : 'error', $e->getMessage());
        }

        return new RedirectResponse($orderId !== null ? '/dashboard/orders/'.$orderId : '/dashboard/orders');
    }
}
