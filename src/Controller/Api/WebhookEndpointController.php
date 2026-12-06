<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\GatewayException;
use App\Api\IdGenerator;
use App\Api\JsonBody;
use App\Api\Paginator;
use App\Api\PayloadBuilder;
use App\Entity\ApiKey;
use App\Entity\WebhookEndpoint;
use App\Repository\WebhookEndpointRepository;
use App\Webhooks\WebhookEvents;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
class WebhookEndpointController
{
    public function __construct(
        private WebhookEndpointRepository $endpoints,
        private EntityManagerInterface $em,
    ) {
    }

    #[Route('/core/v5/webhooks', name: 'api_webhooks_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $body = JsonBody::parse($request);

        $url = (string) ($body['url'] ?? '');
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)
            || !in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            throw new GatewayException('url must be a valid http(s) URL', 400);
        }

        $events = [];
        if (isset($body['events'])) {
            if (!is_array($body['events']) || array_is_list($body['events']) === false) {
                throw new GatewayException('events must be an array of event names', 400);
            }
            $events = array_map(strval(...), $body['events']);
            $unknown = array_diff($events, WebhookEvents::ALL);
            if ($unknown !== []) {
                throw new GatewayException(
                    'unknown events: '.implode(', ', $unknown).' (supported: '.implode(', ', WebhookEvents::ALL).')',
                    400,
                );
            }
        }

        $endpoint = new WebhookEndpoint(IdGenerator::id('hook'));
        $endpoint->setUrl($url);
        $endpoint->setEvents($events);
        if (isset($body['enabled'])) {
            if (!is_bool($body['enabled'])) {
                throw new GatewayException('enabled must be a boolean', 400);
            }
            $endpoint->setEnabled($body['enabled']);
        }
        // chaos simulation (simulator-only feature)
        if (isset($body['chaos_mode'])) {
            if (!is_string($body['chaos_mode']) || !in_array($body['chaos_mode'], ['none', 'fail', 'timeout', 'slow'], true)) {
                throw new GatewayException('chaos_mode must be one of: none, fail, timeout, slow', 400);
            }
            $endpoint->setChaosMode($body['chaos_mode']);
        }
        if (isset($body['chaos_seconds'])) {
            if (!is_int($body['chaos_seconds']) || $body['chaos_seconds'] < 0 || $body['chaos_seconds'] > 60) {
                throw new GatewayException('chaos_seconds must be an integer between 0 and 60', 400);
            }
            $endpoint->setChaosSeconds($body['chaos_seconds']);
        }

        if (($apiKey = $request->attributes->get('api_key')) instanceof ApiKey) {
            $endpoint->setApiKey($apiKey);
        }

        $this->em->persist($endpoint);
        $this->em->flush();

        return new JsonResponse(self::payload($endpoint), 200);
    }

    #[Route('/core/v5/webhooks', name: 'api_webhooks_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $qb = $this->endpoints->createQueryBuilder('w')
            ->orderBy('w.createdAt', 'DESC');

        return new JsonResponse(
            Paginator::paginate($qb, $request, 'w.id', self::payload(...)),
        );
    }

    #[Route('/core/v5/webhooks/{webhookId}', name: 'api_webhooks_get', methods: ['GET'])]
    public function get(string $webhookId): JsonResponse
    {
        $endpoint = $this->endpoints->find($webhookId);
        if ($endpoint === null) {
            throw new GatewayException(\sprintf('webhook not found: %s', $webhookId), 404);
        }

        return new JsonResponse(self::payload($endpoint));
    }

    #[Route('/core/v5/webhooks/{webhookId}', name: 'api_webhooks_delete', methods: ['DELETE'])]
    public function delete(string $webhookId): JsonResponse
    {
        $endpoint = $this->endpoints->find($webhookId);
        if ($endpoint === null) {
            throw new GatewayException(\sprintf('webhook not found: %s', $webhookId), 404);
        }

        $this->em->remove($endpoint);
        $this->em->flush();

        return new JsonResponse(null, 204);
    }

    public static function payload(WebhookEndpoint $endpoint): array
    {
        return [
            'id' => $endpoint->getId(),
            'url' => $endpoint->getUrl(),
            'events' => $endpoint->getEvents() !== [] ? $endpoint->getEvents() : WebhookEvents::ALL,
            'enabled' => $endpoint->isEnabled(),
            'chaos' => [
                'mode' => $endpoint->getChaosMode(),
                'seconds' => $endpoint->getChaosSeconds(),
            ],
            'created_at' => PayloadBuilder::datetime($endpoint->getCreatedAt()),
        ];
    }
}
