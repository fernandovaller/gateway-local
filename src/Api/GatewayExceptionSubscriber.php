<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Renders exceptions on /core/ paths as Pagar.me style JSON errors.
 */
class GatewayExceptionSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onKernelException', 64]];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $path = $event->getRequest()->getPathInfo();
        $isApiPath = str_starts_with($path, '/core/') || str_starts_with($path, '/payment-links/');
        if (!$isApiPath) {
            return;
        }

        $throwable = $event->getThrowable();
        $event->allowCustomResponseCode();

        if ($throwable instanceof GatewayException) {
            $event->setResponse(new JsonResponse([
                'message' => $throwable->getMessage(),
                'errors' => $throwable->getErrors(),
            ], $throwable->getStatus()));

            return;
        }

        if ($throwable instanceof NotFoundHttpException) {
            $event->setResponse(new JsonResponse(['message' => 'resource not found'], 404));

            return;
        }

        if ($throwable instanceof HttpExceptionInterface) {
            $event->setResponse(new JsonResponse([
                'message' => Response::$statusTexts[$throwable->getStatusCode()] ?? 'error',
            ], $throwable->getStatusCode()));

            return;
        }

        $event->setResponse(new JsonResponse([
            'message' => 'internal error',
            'detail' => $event->getThrowable()->getMessage(),
            'file' => $event->getThrowable()->getFile().':'.$event->getThrowable()->getLine(),
            'trace' => substr($event->getThrowable()->getTraceAsString(), 0, 1500),
        ], 500));
    }
}
