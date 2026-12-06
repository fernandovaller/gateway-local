<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\ApiKey;
use App\Repository\ApiKeyRepository;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;

/**
 * Verifies Pagar.me style Basic credentials: the secret key as username
 * and an empty password. Some clients send the key as the password, so
 * both slots are accepted.
 */
class ApiKeyAuthenticator
{
    public function __construct(
        private ApiKeyRepository $apiKeyRepository,
        #[Autowire('%env(GATEWAY_DEFAULT_KEY)%')]
        private string $defaultKey,
        private ?LoggerInterface $logger = null,
    ) {
    }

    public function authenticate(Request $request): ?ApiKey
    {
        $header = (string) $request->headers->get('Authorization', '');
        $candidateKeys = self::extractCandidateKeys($header);

        foreach ($candidateKeys as $candidate) {
            if ($candidate === '') {
                continue;
            }

            $apiKey = $this->apiKeyRepository->findOneByActiveKey($candidate);
            if ($apiKey !== null) {
                $apiKey->markUsed();
                $this->apiKeyRepository->getEntityManager()->flush();

                return $apiKey;
            }
        }

        return $this->seedOnFirstUse($candidateKeys);
    }

    /**
     * Splits an Authorization header value into credential candidates.
     */
    public static function extractCandidateKeys(string $header): array
    {
        if (!preg_match('/^Basic\s+(.+)$/i', trim($header), $m)) {
            return [];
        }

        $decoded = base64_decode(trim($m[1]), true);
        if ($decoded === false) {
            return [];
        }

        $candidates = [];
        $userPass = explode(':', $decoded, 2);
        $candidates[] = $userPass[0];
        $candidates[] = $userPass[1] ?? '';

        return $candidates;
    }

    /**
     * First-boot convenience: if the api_keys table is empty and the client
     * presents an sk_… key (or the configured default), create it and accept.
     */
    private function seedOnFirstUse(array $candidateKeys): ?ApiKey
    {
        if (!$candidateKeys || $this->apiKeyRepository->count([]) > 0) {
            return null;
        }

        $candidate = null;
        if ($this->defaultKey !== '' && in_array($this->defaultKey, $candidateKeys, true)) {
            $candidate = $this->defaultKey;
        } else {
            foreach ($candidateKeys as $c) {
                if (is_string($c) && $c !== '' && str_starts_with($c, 'sk_')) {
                    $candidate = $c;
                    break;
                }
            }
        }

        if ($candidate === null) {
            return null;
        }

        $apiKey = $this->apiKeyRepository->ensureDefaultKey($candidate);
        $this->logger?->notice('Bootstrapped first api key from incoming basic auth', ['label' => $apiKey->getLabel()]);

        return $apiKey;
    }
}
