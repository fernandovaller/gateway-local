<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\WebhookEndpoint;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class WebhookEndpointRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WebhookEndpoint::class);
    }

    /**
     * @return WebhookEndpoint[]
     */
    public function findEnabledSubscribedTo(string $event): array
    {
        $endpoints = $this->findBy(['enabled' => true]);

        return array_values(array_filter(
            $endpoints,
            static fn (WebhookEndpoint $e) => $e->isSubscribedTo($event),
        ));
    }

    /**
     * @return WebhookEndpoint[]
     */
    public function findEnabledSubscribedToAny(array $events): array
    {
        $matches = [];
        foreach ($events as $event) {
            foreach ($this->findEnabledSubscribedTo($event) as $endpoint) {
                $matches[spl_object_id($endpoint)] = $endpoint;
            }
        }

        return array_values($matches);
    }
}
