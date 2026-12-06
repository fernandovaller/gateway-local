<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\GatewayException;
use App\Api\JsonBody;
use App\Api\Paginator;
use App\Api\PayloadBuilder;
use App\Entity\Charge;
use App\Repository\ChargeRepository;
use App\Webhooks\ChargeCancellation;
use App\Webhooks\ChargeSettlement;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
class ChargeController
{
    public function __construct(
        private ChargeRepository $charges,
        private ChargeCancellation $cancellation,
        private ChargeSettlement $settlement,
        private EntityManagerInterface $em,
    ) {
    }

    #[Route('/core/v5/charges', name: 'api_charges_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $qb = $this->charges->createQueryBuilder('c')
            ->orderBy('c.createdAt', 'DESC');

        if ($status = (string) $request->query->get('status', '')) {
            $qb->where('c.status = :status')->setParameter('status', $status);
        }
        if ($orderId = (string) $request->query->get('order_id', '')) {
            $qb->andWhere('c.order = :order')->setParameter('order', $orderId);
        }

        return new JsonResponse(
            Paginator::paginate($qb, $request, 'c.id', static fn (Charge $c) => PayloadBuilder::charge($c)),
        );
    }

    #[Route('/core/v5/charges/{chargeId}', name: 'api_charges_get', methods: ['GET'])]
    public function get(string $chargeId): JsonResponse
    {
        $charge = $this->charges->find($chargeId);
        if ($charge === null) {
            throw new GatewayException(\sprintf('charge not found: %s', $chargeId), 404);
        }

        return new JsonResponse(PayloadBuilder::charge($charge));
    }

    /**
     * Real gateway semantics: DELETE /charges/{id} cancels a pending charge
     * or refunds a paid one (credit card synchronous, pix/boleto async into
     * 'processing' with a pending_refund transaction).
     */
    #[Route('/core/v5/charges/{chargeId}', name: 'api_charges_delete', methods: ['DELETE'])]
    public function delete(string $chargeId, Request $request): JsonResponse
    {
        $charge = $this->charges->find($chargeId);
        if ($charge === null) {
            throw new GatewayException(\sprintf('charge not found: %s', $chargeId), 404);
        }

        $body = [];
        if ($request->getContent() !== '') {
            $body = JsonBody::parse($request);
        }

        if (isset($body['amount']) && (!is_int($body['amount']) || $body['amount'] <= 0)) {
            throw new GatewayException('amount must be a positive integer', 400);
        }
        if (isset($body['amount']) && $body['amount'] !== $charge->getAmount()) {
            throw new GatewayException('partial cancel/refund is not simulated (amount must equal the charge total for now)', 400);
        }

        $reason = isset($body['reason']) ? (string) $body['reason'] : null;

        // Real gateway semantics per payment method and status.
        match ($charge->getStatus()) {
            Charge::STATUS_PENDING => $this->cancellation->cancelPending($charge, $reason),
            Charge::STATUS_PAID => $this->cancellation->refund($charge, $reason),
            Charge::STATUS_PROCESSING => $this->cancellation->completeRefund($charge),
            default => throw new GatewayException(
                \sprintf('charge %s cannot be canceled/refunded from status "%s"', $chargeId, $charge->getStatus()),
                400,
            ),
        };

        return new JsonResponse(PayloadBuilder::charge($charge));
    }
}
