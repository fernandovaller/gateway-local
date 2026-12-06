<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\ApiKey;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class ApiKeyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ApiKey::class);
    }

    public function findOneByActiveKey(string $key): ?ApiKey
    {
        $apiKey = $this->findOneBy(['key' => $key]);

        return ($apiKey !== null && $apiKey->isActive()) ? $apiKey : null;
    }

    /**
     * Creates the seed key when the table is empty so a fresh install works
     * out-of-the-box (GATEWAY_DEFAULT_KEY or a random sk_local_ key).
     */
    public function ensureDefaultKey(?string $defaultKey): ApiKey
    {
        $existing = $this->findOneBy([], ['id' => 'ASC']);
        if ($existing !== null) {
            return $existing;
        }

        $key = new ApiKey();
        $key->setKey($defaultKey ?? $this->generateRandomLocalKey());
        $key->setLabel('seed default key');

        $this->getEntityManager()->persist($key);
        $this->getEntityManager()->flush();

        return $key;
    }

    private function generateRandomLocalKey(): string
    {
        return 'sk_local_'.bin2hex(random_bytes(20));
    }
}
