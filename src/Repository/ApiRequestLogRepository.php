<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ApiRequestLog;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class ApiRequestLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ApiRequestLog::class);
    }

    /**
     * @return ApiRequestLog[]
     */
    public function findRecent(int $limit = 100, ?int $status = null): array
    {
        $qb = $this->createQueryBuilder('l')
            ->orderBy('l.id', 'DESC')
            ->setMaxResults($limit);

        if ($status !== null) {
            $qb->where('l.status LIKE :statusClass')
                ->setParameter('statusClass', $status.'%');
        }

        return $qb->getQuery()->getResult();
    }

    public function clearAll(): int
    {
        return $this->createQueryBuilder('l')->delete()->getQuery()->execute();
    }

    /**
     * Keeps only the newest $keep entries (cheap: monotonic autoincrement ids).
     */
    public function prune(int $keep): void
    {
        $maxId = (int) $this->createQueryBuilder('l')
            ->select('MAX(l.id)')
            ->getQuery()
            ->getSingleScalarResult();

        $floor = $maxId - $keep;
        if ($floor > 0) {
            $this->createQueryBuilder('l')
                ->delete()
                ->where('l.id <= :floor')
                ->setParameter('floor', $floor)
                ->getQuery()
                ->execute();
        }
    }
}
