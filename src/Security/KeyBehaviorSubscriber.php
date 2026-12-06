<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\ApiKey;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Per-key simulation behaviors: applies the optional artificial latency an
 * API key may carry (GATEWAY scenarios like "my client is slow") after auth.
 */
class KeyBehaviorSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::REQUEST => ['onKernelRequest', 40]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $apiKey = $event->getRequest()->attributes->get('api_key');
        if (!$apiKey instanceof ApiKey || !str_starts_with($event->getRequest()->getPathInfo(), '/core/')) {
            return;
        }

        $latency = $apiKey->latencyMs();
        if ($latency > 0) {
            usleep($latency * 1000);
        }
    }
}
