<?php

declare(strict_types=1);

namespace App\Controller\Dashboard;

use App\Api\GatewayException;
use App\Api\IdGenerator;
use App\Entity\ApiKey;
use App\Entity\WebhookDelivery;
use App\Entity\WebhookEndpoint;
use App\Repository\InboxMessageRepository;
use App\Repository\WebhookDeliveryRepository;
use App\Repository\WebhookEndpointRepository;
use App\Webhooks\Signature;
use App\Webhooks\WebhookEvents;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[AsController]
class DashboardWebhooksController
{
    public function __construct(
        private Environment $twig,
        private WebhookEndpointRepository $endpoints,
        private WebhookDeliveryRepository $deliveries,
        private InboxMessageRepository $inbox,
        private EntityManagerInterface $em,
        #[Autowire('%env(GATEWAY_WEBHOOK_SECRET)%')]
        private string $webhookSecret,
    ) {
    }

    #[Route('/dashboard/webhooks', name: 'dash_webhooks', methods: ['GET'])]
    public function index(): Response
    {
        return new Response($this->twig->render('dashboard/webhooks.html.twig', [
            'endpoints' => $this->endpoints->findBy([], ['createdAt' => 'DESC']),
            'all_events' => WebhookEvents::ALL,
        ]));
    }

    #[Route('/dashboard/webhooks', name: 'dash_webhooks_create', methods: ['POST'])]
    public function create(Request $request): RedirectResponse
    {
        $url = trim((string) $request->request->get('url', ''));
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            $request->getSession()->getFlashBag()->add('warning', 'URL inválida.');

            return new RedirectResponse('/dashboard/webhooks');
        }

        $events = [];
        foreach ((array) $request->request->all('events') as $event) {
            if (is_string($event) && in_array($event, WebhookEvents::ALL, true)) {
                $events[] = $event;
            }
        }

        $endpoint = new WebhookEndpoint(IdGenerator::id('hook'));
        $endpoint->setUrl($url);
        $endpoint->setEvents($events);
        $endpoint->setChaosMode($request->request->get('chaos_mode', 'none'));
        $endpoint->setChaosSeconds((int) $request->request->get('chaos_seconds', 0));
        if (($request->attributes->get('api_key')) instanceof ApiKey) {
            $endpoint->setApiKey($request->attributes->get('api_key'));
        }

        $this->em->persist($endpoint);
        $this->em->flush();

        $request->getSession()->getFlashBag()->add('success', 'Endpoint registrado.');

        return new RedirectResponse('/dashboard/webhooks');
    }

    #[Route('/dashboard/webhooks/{id}/toggle', name: 'dash_webhooks_toggle', methods: ['POST'])]
    public function toggle(string $id, Request $request): RedirectResponse
    {
        if (($endpoint = $this->endpoints->find($id)) !== null) {
            $endpoint->setEnabled(!$endpoint->isEnabled());
            $this->em->flush();
        }

        return new RedirectResponse('/dashboard/webhooks');
    }

    #[Route('/dashboard/webhooks/{id}/delete', name: 'dash_webhooks_delete', methods: ['POST'])]
    public function delete(string $id, Request $request): RedirectResponse
    {
        if (($endpoint = $this->endpoints->find($id)) !== null) {
            $this->em->remove($endpoint);
            $this->em->flush();
            $request->getSession()->getFlashBag()->add('success', 'Endpoint removido.');
        }

        return new RedirectResponse('/dashboard/webhooks');
    }

    #[Route('/dashboard/webhooks/deliveries', name: 'dash_webhooks_deliveries', methods: ['GET'])]
    public function deliveries(): Response
    {
        return new Response($this->twig->render('dashboard/deliveries.html.twig', [
            'deliveries' => $this->deliveries->findBy([], ['createdAt' => 'DESC'], 50),
        ]));
    }

    #[Route('/dashboard/webhooks/deliveries/{id}/resend', name: 'dash_webhooks_resend', methods: ['POST'])]
    public function resend(string $id, Request $request): RedirectResponse
    {
        if (($delivery = $this->deliveries->find($id)) !== null) {
            // Allow one more attempt even when retries were exhausted.
            if ($delivery->getAttempts() >= WebhookDelivery::MAX_ATTEMPTS) {
                $delivery->setAttempts(WebhookDelivery::MAX_ATTEMPTS - 1);
            }
            $delivery->setStatus(WebhookDelivery::STATUS_PENDING);
            $delivery->setNextAttemptAt(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            $this->em->flush();

            $request->getSession()->getFlashBag()->add('success', 'Entrega reenfileirada (execute gateway:worker).');
        }

        return new RedirectResponse('/dashboard/webhooks/deliveries');
    }

    #[Route('/dashboard/inbox', name: 'dash_inbox', methods: ['GET'])]
    public function inbox(): Response
    {
        $view = [];
        foreach ($this->inbox->findRecent(30) as $message) {
            $decoded = null;
            try {
                $decoded = json_decode((string) $message->getBody(), true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
            }

            $view[] = [
                'message' => $message,
                'type' => is_array($decoded) ? ($decoded['type'] ?? null) : null,
                'entity_id' => is_array($decoded) ? (is_array($decoded['data'] ?? null) ? ($decoded['data']['id'] ?? null) : null) : null,
            ];
        }

        return new Response($this->twig->render('dashboard/inbox.html.twig', [
            'entries' => $view,
        ]));
    }

    #[Route('/dashboard/inbox/clear', name: 'dash_inbox_clear', methods: ['POST'])]
    public function inboxClear(Request $request): RedirectResponse
    {
        $count = $this->inbox->clearAll();
        $request->getSession()->getFlashBag()->add('success', \sprintf('%d mensagem(ns) removida(s) do inbox.', $count));

        return new RedirectResponse('/dashboard/inbox');
    }

    /**
     * Signature validation helper shown next to each inbox entry.
     */
    public function verifyInboxSignature(?string $header, ?string $body): bool
    {
        return $header !== null && $body !== null
            && Signature::verify($header, $body, $this->webhookSecret);
    }
}
