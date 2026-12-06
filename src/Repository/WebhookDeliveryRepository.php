<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\WebhookDelivery;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class WebhookDeliveryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, WebhookDelivery::class);
    }

    /**
     * Deliveries queued for the worker: never attempted, or a retry that
     * is due, not yet exhausted.
     *
     * @return WebhookDelivery[]
     */
    public function findDue(int $limit = 10): array
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return $this->createQueryBuilder('d')
            ->where('d.status = :pending')
            ->andWhere('(d.nextAttemptAt IS NULL OR d.nextAttemptAt <= :now)')
            ->andWhere('d.attempts < :max')
            ->setParameter('pending', WebhookDelivery::STATUS_PENDING)
            ->setParameter('now', $now)
            ->setParameter('max', WebhookDelivery::MAX_ATTEMPTS)
            ->orderBy('d.createdAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
