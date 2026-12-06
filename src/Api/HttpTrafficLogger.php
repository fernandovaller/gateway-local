<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\ApiKey;
use App\Entity\ApiRequestLog;
use App\Repository\ApiRequestLogRepository;
use App\Security\ApiKeyAuthenticator;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Records the /core/v5 API traffic: what the project sent and what the
 * gateway returned. Excludes dashboard pages, assets, ping and asset-ish
 * public routes (QR/boleto). The Authorization header is summarized (never
 * stored): authenticated key label or "invalid"/"none".
 */
class HttpTrafficLogger implements EventSubscriberInterface
{
    private const MAX_BODY_BYTES = 16384;

    private const LOGGED_HEADER_WHITELIST = ['content-type', 'user-agent', 'accept', 'accept-language'];

    public function __construct(
        private EntityManagerInterface $em,
        private ApiRequestLogRepository $logs,
        #[Autowire('%env(bool:GATEWAY_TRAFFIC_LOG_ENABLED)%')]
        private bool $enabled,
        #[Autowire('%env(int:GATEWAY_TRAFFIC_LOG_LIMIT)%')]
        private int $keep = 200,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 8],
            KernelEvents::RESPONSE => ['onKernelResponse', 32],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || !$this->shouldLog($event->getRequest())) {
            return;
        }

        $event->getRequest()->attributes->set('_traffic_started_at', microtime(true));
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest() || !$this->shouldLog($event->getRequest())) {
            return;
        }

        $request = $event->getRequest();
        $response = $event->getResponse();

        $log = new ApiRequestLog();
        $log->setMethod($request->getMethod());
        $path = $request->getRequestUri();
        [$pathPart, $queryPart] = array_pad(explode('?', $path, 2), 2, null);
        $log->setPath(substr($pathPart, 0, 255));
        $log->setQueryString($queryPart !== null ? substr($queryPart, 0, 255) : null);

        $headers = [];
        foreach (self::LOGGED_HEADER_WHITELIST as $header) {
            if (($value = $request->headers->get($header)) !== null) {
                $headers[$header] = $value;
            }
        }
        $log->setHeaders($headers);

        $startedAt = $request->attributes->get('_traffic_started_at');
        $log->setDurationMs(is_float($startedAt) ? (int) round((microtime(true) - $startedAt) * 1000) : null);
        $log->setKeyLabel($this->resolveKeySummary($request));

        $requestBody = $request->getContent();
        $log->setRequestBody($requestBody !== '' ? substr($requestBody, 0, self::MAX_BODY_BYTES) : null);
        $log->setStatus($response->getStatusCode());
        $log->setResponseBody(self::bodyFrom($response->getContent()));

        $this->em->persist($log);
        $this->em->flush();
        $this->logs->prune($this->keep);
    }

    public function shouldLog(Request $request): bool
    {
        if (!$this->enabled) {
            return false;
        }

        $path = $request->getPathInfo();
        if (!str_starts_with($path, '/core/v5/')) {
            return false;
        }

        return !in_array(true, [
            $path === '/core/v5/ping',
            str_starts_with($path, '/core/v5/pix/qr-codes/'),
            str_starts_with($path, '/core/v5/boleto/'),
        ], true);
    }

    /**
     * Never exposes the raw Authorization header; the secret key stays local.
     */
    private function resolveKeySummary(Request $request): string
    {
        if ($request->attributes->get('api_key') instanceof ApiKey) {
            $key = $request->attributes->get('api_key');

            return \sprintf('%s (ativa: %s)', $key->getLabel(), substr($key->getKey(), -4));
        }

        $authorization = $request->headers->get('Authorization', '');
        if ($authorization === '') {
            return 'none';
        }

        $candidate = ApiKeyAuthenticator::extractCandidateKeys($authorization);
        $value = $candidate[0] ?? '';

        return 'invalid ('.substr($value, 0, 4).'…)';
    }

    private static function bodyFrom(string $raw): ?string
    {
        return $raw !== '' ? substr($raw, 0, self::MAX_BODY_BYTES) : null;
    }
}
