<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\InboxMessage;
use App\Repository\InboxMessageRepository;
use App\Webhooks\Signature;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Debug inbox (RequestBin style): records any POST under /core/inbox/*
 * and validates the Pagar.me signature so webhook payloads can be inspected.
 */
#[AsController]
class InboxController
{
    public function __construct(
        private InboxMessageRepository $messages,
        private EntityManagerInterface $em,
        #[Autowire('%env(GATEWAY_WEBHOOK_SECRET)%')]
        private string $webhookSecret,
    ) {
    }

    #[Route('/core/inbox/{rest}', name: 'api_inbox_capture', methods: ['POST'], requirements: ['rest' => '.+'])]
    public function capture(string $rest, Request $request): JsonResponse
    {
        $body = $request->getContent();

        $signatureHeader = null;
        $interesting = ['content-type', 'user-agent', 'x-request-id'];
        $headers = [];
        foreach ($request->headers->all() as $name => $values) {
            if (str_ends_with(strtolower($name), 'signature')) {
                $signatureHeader = implode(', ', $values);
            }
            if (in_array(strtolower($name), $interesting, true)) {
                $headers[$name] = $values;
            }
        }

        $message = new InboxMessage();
        $message->setPath('/'.$rest);
        $message->setBody(substr($body, 0, 10000) ?: null);
        $message->setSignatureHeader($signatureHeader);
        $message->setVerified($signatureHeader !== null ? Signature::verify($signatureHeader, $body, $this->webhookSecret) : null);
        $message->setHeaders(array_map(fn ($v) => $v, $headers));

        $this->em->persist($message);
        $this->em->flush();

        $decoded = json_decode($body, true);
        $type = is_array($decoded) ? ($decoded['type'] ?? null) : null;

        return new JsonResponse(['ok' => true, 'id' => $message->getId(), 'type' => $type]);
    }
}
