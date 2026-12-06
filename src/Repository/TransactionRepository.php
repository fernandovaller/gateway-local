<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Transaction;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class TransactionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Transaction::class);
    }

    /**
     * Pending Pix/boleto transactions old enough for auto-pay.
     *
     * @return Transaction[]
     */
    public function findPendingPixBoletoOlderThan(int $seconds, int $limit = 50): array
    {
        $cutoff = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->modify(\sprintf('-%d seconds', $seconds));

        return $this->createQueryBuilder('t')
            ->join('t.charge', 'c')
            ->where('t.transactionType IN (:types)')
            ->andWhere('t.status = :pending')
            ->andWhere('c.status = :chargePending')
            ->andWhere('t.createdAt <= :cutoff')
            ->setParameter('types', [Transaction::TYPE_PIX, Transaction::TYPE_BOLETO])
            ->setParameter('pending', Transaction::STATUS_PENDING_PAYMENT)
            ->setParameter('chargePending', \App\Entity\Charge::STATUS_PENDING)
            ->setParameter('cutoff', $cutoff)
            ->orderBy('t.createdAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }
}
