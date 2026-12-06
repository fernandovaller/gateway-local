<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Guards the /core/ API surface with Basic secret-key auth, mimicking the
 * real gateway (401 with a JSON body on missing/invalid credentials).
 * Non-API paths (dashboard) are not guarded.
 */
class RequireApiKeySubscriber implements EventSubscriberInterface
{
    public function __construct(private ApiKeyAuthenticator $authenticator)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onKernelRequest', 64],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $path = $request->getPathInfo();

        $isPublic = $path === '/core/v5/ping'
            || str_starts_with($path, '/core/v5/pix/qr-codes/')
            || str_starts_with($path, '/core/v5/boleto/')
            || str_starts_with($path, '/core/inbox/')
            || str_starts_with($path, '/core/v5/tokens');

        if ($isPublic || !str_starts_with($path, '/core/')) {
            return;
        }

        $apiKey = $this->authenticator->authenticate($request);
        if ($apiKey === null) {
            $event->setResponse(new JsonResponse(['message' => 'Unauthorized'], 401));

            return;
        }

        $request->attributes->set('api_key', $apiKey);
    }
}
