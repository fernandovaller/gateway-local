<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\GatewayException;
use App\Api\IdGenerator;
use App\Api\JsonBody;
use App\Api\Paginator;
use App\Api\PayloadBuilder;
use App\Entity\PaymentLink;
use App\Repository\PaymentLinkRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Real contract: POST /core/v5/paymentlinks with type, payment_settings
 * (accepted_payment_methods) and cart_settings.items; response carries
 * pl_... id plus the hosted checkout url.
 */
#[AsController]
class PaymentLinkController
{
    public function __construct(
        private PaymentLinkRepository $links,
        private EntityManagerInterface $em,
    ) {
    }

    #[Route('/core/v5/paymentlinks', name: 'api_paymentlinks_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $body = JsonBody::parse($request);

        $type = (string) ($body['type'] ?? 'order');
        if ($type !== PaymentLink::TYPE_ORDER) {
            throw new GatewayException(\sprintf('type "%s" is not simulated (only "order" links)', $type), 400);
        }

        $link = new PaymentLink(IdGenerator::id('pl', 34));
        $link->setType(PaymentLink::TYPE_ORDER);

        if (isset($body['name'])) {
            if (!is_string($body['name']) || mb_strlen($body['name']) > 64) {
                throw new GatewayException('name must be a string up to 64 chars', 400);
            }
            $link->setName($body['name']);
        }

        $this->applyPaymentSettings($link, $body['payment_settings'] ?? null);
        $this->applyCartSettings($link, $body['cart_settings'] ?? null);
        $this->applyExpiry($link, $body);

        if (isset($body['max_sessions'])) {
            if (!is_int($body['max_sessions']) || $body['max_sessions'] < 1) {
                throw new GatewayException('max_sessions must be a positive integer', 400);
            }
            $link->setMaxSessions($body['max_sessions']);
        }
        if (isset($body['max_paid_sessions'])) {
            if (!is_int($body['max_paid_sessions']) || $body['max_paid_sessions'] < 1) {
                throw new GatewayException('max_paid_sessions must be a positive integer', 400);
            }
            $link->setMaxPaidSessions($body['max_paid_sessions']);
        }
        if (isset($body['flow_settings']['success_url'])) {
            if (!is_string($body['flow_settings']['success_url'])) {
                throw new GatewayException('flow_settings.success_url must be a string', 400);
            }
            $link->setSuccessUrl($body['flow_settings']['success_url']);
        }

        $this->em->persist($link);
        $this->em->flush();

        return new JsonResponse(self::payload($link, $request->getSchemeAndHttpHost()), 200);
    }

    #[Route('/core/v5/paymentlinks', name: 'api_paymentlinks_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $qb = $this->links->createQueryBuilder('p')
            ->orderBy('p.createdAt', 'DESC');

        return new JsonResponse(
            Paginator::paginate($qb, $request, 'p.id', static fn (PaymentLink $p) => $this->payload($p, $request->getSchemeAndHttpHost())),
        );
    }

    #[Route('/core/v5/paymentlinks/{linkId}', name: 'api_paymentlinks_get', methods: ['GET'])]
    public function get(string $linkId, Request $request): JsonResponse
    {
        $link = $this->requireLink($linkId);

        return new JsonResponse(self::payload($link, $request->getSchemeAndHttpHost()));
    }

    #[Route('/core/v5/paymentlinks/{linkId}', name: 'api_paymentlinks_delete', methods: ['DELETE'])]
    public function delete(string $linkId, Request $request): JsonResponse
    {
        $link = $this->requireLink($linkId);
        $link->setStatus(PaymentLink::STATUS_CANCELED);
        $this->em->flush();

        return new JsonResponse(self::payload($link, $request->getSchemeAndHttpHost()));
    }

    // ---- payload / helpers ----

    public static function payload(PaymentLink $link, string $host): array
    {
        $items = array_map(static fn (array $item) => [
            'name' => $item['name'] ?? null,
            'description' => $item['description'] ?? null,
            'amount' => $item['amount'],
            'quantity' => $item['quantity'] ?? 1,
        ], $link->getItems());

        return [
            'id' => $link->getId(),
            'status' => $link->getStatus(),
            'type' => $link->getType(),
            'name' => $link->getName(),
            'url' => $host.'/payment-links/'.$link->getId(),
            'payment_settings' => [
                'accepted_payment_methods' => $link->getAcceptedPaymentMethods(),
            ],
            'cart_settings' => [
                'items' => $items,
                'items_total_cost' => $link->getTotalCost(),
            ],
            'items_total_cost' => $link->getTotalCost(),
            'total_cost' => $link->getTotalCost(),
            'shipping_cost' => 0,
            'shipping_total_cost' => 0,
            'total_sessions' => $link->getTotalSessions(),
            'total_paid_sessions' => $link->getTotalPaidSessions(),
            'max_sessions' => $link->getMaxSessions(),
            'max_paid_sessions' => $link->getMaxPaidSessions(),
            'expires_at' => PayloadBuilder::datetime($link->getExpiresAt()),
            'flow_settings' => $link->getSuccessUrl() !== null ? ['success_url' => $link->getSuccessUrl()] : null,
            'created_at' => PayloadBuilder::datetime($link->getCreatedAt()),
            'updated_at' => PayloadBuilder::datetime($link->getUpdatedAt()),
        ];
    }

    private function requireLink(string $id): PaymentLink
    {
        $link = $this->links->find($id);
        if ($link === null) {
            throw new GatewayException(\sprintf('payment link not found: %s', $id), 404);
        }

        return $link;
    }

    private function applyPaymentSettings(PaymentLink $link, mixed $paymentSettings): void
    {
        if ($paymentSettings === null) {
            return;
        }
        if (!is_array($paymentSettings)) {
            throw new GatewayException('payment_settings must be an object', 400);
        }

        $methods = $paymentSettings['accepted_payment_methods'] ?? null;
        if ($methods === null) {
            return;
        }
        if (!is_array($methods) || $methods === [] || !array_is_list($methods)) {
            throw new GatewayException('payment_settings.accepted_payment_methods must be a non-empty array', 400);
        }

        foreach ($methods as $method) {
            if (!in_array($method, PaymentLink::ALL_METHODS, true)) {
                throw new GatewayException(
                    \sprintf('payment method "%s" is not simulated (accepted: %s)', is_scalar($method) ? (string) $method : '?', implode(', ', PaymentLink::ALL_METHODS)),
                    400,
                );
            }
        }

        $link->setAcceptedPaymentMethods($methods);
    }

    private function applyCartSettings(PaymentLink $link, mixed $cartSettings): void
    {
        if (!is_array($cartSettings) || !is_array($cartSettings['items'] ?? null) || $cartSettings['items'] === []) {
            throw new GatewayException('cart_settings.items is required (at least one item with amount)', 400);
        }

        $items = [];
        foreach ($cartSettings['items'] as $index => $item) {
            if (!is_array($item) || !isset($item['amount']) || !is_int($item['amount']) || $item['amount'] <= 0) {
                throw new GatewayException(\sprintf("cart_settings.items[$index].amount must be an integer greater than zero"), 400);
            }
            $quantity = $item['quantity'] ?? 1;
            if (!is_int($quantity) || $quantity <= 0) {
                throw new GatewayException(\sprintf("cart_settings.items[$index].quantity must be an integer greater than zero"), 400);
            }

            $normalized = [
                'amount' => $item['amount'],
                'quantity' => $quantity,
            ];
            if (isset($item['name']) && is_string($item['name'])) {
                $normalized['name'] = $item['name'];
            }
            if (isset($item['description']) && is_string($item['description'])) {
                $normalized['description'] = $item['description'];
            }
            $items[] = $normalized;
        }

        $link->setItems($items)->recomputeTotalCost();
    }

    private function applyExpiry(PaymentLink $link, array $body): void
    {
        $hasExpiresAt = isset($body['expires_at']);
        $hasExpiresIn = isset($body['expires_in']);
        if ($hasExpiresAt && $hasExpiresIn) {
            throw new GatewayException('expires_at and expires_in are mutually exclusive', 400);
        }

        if ($hasExpiresAt) {
            try {
                $link->setExpiresAt(new \DateTimeImmutable((string) $body['expires_at']));
            } catch (\Exception) {
                throw new GatewayException('expires_at must be an ISO 8601 date', 400);
            }
        } elseif ($hasExpiresIn) {
            if (!is_int($body['expires_in']) || $body['expires_in'] < 1) {
                throw new GatewayException('expires_in must be a positive integer (minutes)', 400);
            }
            $link->setExpiresAt((new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify(\sprintf('+%d minutes', $body['expires_in'])));
        }
    }
}
