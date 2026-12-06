<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\InboxMessage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class InboxMessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, InboxMessage::class);
    }

    /**
     * @return InboxMessage[]
     */
    public function findRecent(int $limit = 30): array
    {
        return $this->createQueryBuilder('m')
            ->orderBy('m.receivedAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function clearAll(): int
    {
        return $this->createQueryBuilder('m')->delete()->getQuery()->execute();
    }
}
