<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\CreateOrderHandler;
use App\Api\GatewayException;
use App\Api\JsonBody;
use App\Api\Paginator;
use App\Api\PayloadBuilder;
use App\Entity\Order;
use App\Repository\OrderRepository;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
class OrderController
{
    public function __construct(
        private CreateOrderHandler $handler,
        private OrderRepository $orders,
    ) {
    }

    #[Route('/core/v5/orders', name: 'api_orders_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $order = $this->handler->handle(JsonBody::parse($request));

        return new JsonResponse(PayloadBuilder::order($order), 200);
    }

    #[Route('/core/v5/orders', name: 'api_orders_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $qb = $this->orders->createQueryBuilder('o')
            ->orderBy('o.createdAt', 'DESC');

        if ($status = (string) $request->query->get('status', '')) {
            $qb->where('o.status = :status')->setParameter('status', $status);
        }

        return new JsonResponse(
            Paginator::paginate($qb, $request, 'o.id', static fn (Order $o) => PayloadBuilder::order($o)),
        );
    }

    #[Route('/core/v5/orders/{orderId}', name: 'api_orders_get', methods: ['GET'])]
    public function get(string $orderId): JsonResponse
    {
        $order = $this->orders->find($orderId);
        if ($order === null) {
            throw new GatewayException(\sprintf('order not found: %s', $orderId), 404);
        }

        return new JsonResponse(PayloadBuilder::order($order));
    }
}
