<?php

declare(strict_types=1);

namespace App\Webhooks;

use App\Entity\WebhookDelivery;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Performs a signed webhook HTTP delivery and records the result on the
 * pending delivery row (retry schedule: 15s, 60s, 5min, 15min, 30min).
 */
class DeliverySender
{
    private const RETRY_DELAYS_SECONDS = [15, 60, 300, 900, 1800];

    public function __construct(
        private HttpClientInterface $client,
        private EntityManagerInterface $em,
        #[Autowire('%env(GATEWAY_WEBHOOK_SECRET)%')]
        private string $webhookSecret,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * @return bool true when delivered (2xx)
     */
    public function send(WebhookDelivery $delivery): bool
    {
        $endpoint = $delivery->getEndpoint();
        if ($endpoint === null) {
            $delivery->setStatus(WebhookDelivery::STATUS_FAILED);

            return false;
        }

        $body = json_encode($delivery->getPayload(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $headers = [
            'Content-Type' => 'application/json',
            Signature::HEADER => Signature::sign($body, $this->webhookSecret),
            'User-Agent' => 'gateway-local/1.0 (+pagarme-v5-simulator)',
        ];

        $status = 0;
        $responseBody = null;
        try {
            $response = $this->client->request('POST', $endpoint->getUrl(), [
                'body' => $body,
                'headers' => $headers,
                'timeout' => 8,
                'max_redirects' => 3,
            ]);
            $status = $response->getStatusCode();
            $responseBody = substr($response->getContent(false), 0, 500);
        } catch (TransportExceptionInterface|\Throwable $e) {
            $responseBody = substr('transport error: '.$e->getMessage(), 0, 300);
        }

        $delivered = $status >= 200 && $status < Response::HTTP_MULTIPLE_CHOICES;
        $delivery->incrementAttempts();
        $delivery->setLastResponseStatus($status);
        $delivery->setLastResponseBody($responseBody);

        if ($delivered) {
            $delivery->setStatus(WebhookDelivery::STATUS_DELIVERED);
            $delivery->setDeliveredAt(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        } else {
            $attempts = $delivery->getAttempts();
            if ($attempts >= WebhookDelivery::MAX_ATTEMPTS) {
                $delivery->setStatus(WebhookDelivery::STATUS_FAILED);
                $delivery->setNextAttemptAt(null);
                $this->logger?->warning('Webhook delivery exhausted retries', ['id' => $delivery->getId(), 'status' => $status]);
            } else {
                $delay = self::RETRY_DELAYS_SECONDS[min($attempts, count(self::RETRY_DELAYS_SECONDS)) - 1];
                $delivery->setNextAttemptAt(
                    (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify(\sprintf('+%d seconds', $delay)),
                );
            }
        }

        $this->em->flush();
        $this->logger?->info('Webhook delivered', [
            'id' => $delivery->getId(),
            'event' => $delivery->getEvent(),
            'url' => $endpoint->getUrl(),
            'response_status' => $status,
            'delivered' => $delivered,
        ]);

        return $delivered;
    }
}
