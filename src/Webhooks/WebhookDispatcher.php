<?php

declare(strict_types=1);

namespace App\Webhooks;

use App\Api\IdGenerator;
use App\Api\PayloadBuilder;
use App\Entity\Charge;
use App\Entity\Order;
use App\Repository\WebhookEndpointRepository;
use App\Repository\WebhookDeliveryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Creates webhook deliveries whenever gateway events occur.
 */
class WebhookDispatcher
{
    public function __construct(
        private EntityManagerInterface $em,
        private WebhookEndpointRepository $endpoints,
        private WebhookDeliveryRepository $deliveries,
        #[Autowire('%env(GATEWAY_WEBHOOK_SECRET)%')]
        private string $webhookSecret,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function getSecret(): string
    {
        return $this->webhookSecret;
    }

    /**
     * Dispatches an event for an Order or Charge entity; returns delivery count.
     */
    public function dispatch(string $event, Order|Charge $entity): int
    {
        $endpoints = $this->endpoints->findEnabledSubscribedTo($event);
        if ($endpoints === []) {
            return 0;
        }

        if (!$this->em->contains($entity) && $this->em->isOpen()) {
            $refetched = $this->em->find($entity::class, $entity->getId());
            $entity = $refetched ?? $entity;
        }

        $payload = [
            'id' => IdGenerator::id('ev'),
            'type' => $event,
            'created_at' => PayloadBuilder::datetime(new \DateTimeImmutable('now', new \DateTimeZone('UTC'))),
            'data' => $entity instanceof Order ? PayloadBuilder::order($entity) : PayloadBuilder::charge($entity),
        ];

        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        foreach ($endpoints as $endpoint) {
            $delivery = new \App\Entity\WebhookDelivery(IdGenerator::id('hw'));
            $delivery->setEndpoint($endpoint);
            $delivery->setEvent($event);
            $delivery->setPayload($payload);
            $delivery->setEntityId($entity->getId());
            $delivery->setNextAttemptAt($now);
            $this->em->persist($delivery);
        }

        $this->em->flush();
        $this->logger?->info('Webhook event queued', ['event' => $event, 'entity' => $entity->getId(), 'deliveries' => count($endpoints)]);

        return count($endpoints);
    }
}
