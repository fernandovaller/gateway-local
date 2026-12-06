<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Customer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class CustomerRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Customer::class);
    }

    /**
     * Finds an existing customer by explicit id or by matching document,
     * mirroring the dedupe behaviour expected from a PSP integration.
     */
    public function findByIdentifier(string $id, ?string $code = null): ?Customer
    {
        $qb = $this->createQueryBuilder('c')
            ->where('c.id = :id')
            ->setParameter('id', $id);

        if ($code !== null && $code !== '') {
            $qb->orWhere('c.code = :code')->setParameter('code', $code);
        }

        return $qb->setMaxResults(1)->getQuery()->getOneOrNullResult();
    }
}
