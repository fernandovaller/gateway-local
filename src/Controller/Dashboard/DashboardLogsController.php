<?php

declare(strict_types=1);

namespace App\Controller\Dashboard;

use App\Api\GatewayException;
use App\Entity\ApiRequestLog;
use App\Repository\ApiRequestLogRepository;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;
use Twig\Environment;

#[AsController]
class DashboardLogsController
{
    public function __construct(
        private Environment $twig,
        private ApiRequestLogRepository $logs,
    ) {
    }

    #[Route('/dashboard/logs', name: 'dash_logs', methods: ['GET'])]
    public function index(Request $request): Response
    {
        $status = $request->query->get('status');
        $statusFilter = in_array($status, ['2', '4', '5'], true) ? (int) $status : null;

        return new Response($this->twig->render('dashboard/logs.html.twig', [
            'entries' => $this->logs->findRecent(100, $statusFilter),
            'status_filter' => $statusFilter,
        ]));
    }

    #[Route('/dashboard/logs/{id}', name: 'dash_log_show', methods: ['GET'])]
    public function show(int $id): Response
    {
        $entry = $this->logs->find($id);
        if ($entry === null) {
            throw new GatewayException('log entry not found', 404);
        }

        return new Response($this->twig->render('dashboard/log_request.html.twig', [
            'entry' => $entry,
            'request_pretty' => self::pretty($entry->getRequestBody()),
            'response_pretty' => self::pretty($entry->getResponseBody()),
        ]));
    }

    #[Route('/dashboard/logs', name: 'dash_logs_clear', methods: ['POST'])]
    public function clear(Request $request): RedirectResponse
    {
        $count = $this->logs->clearAll();
        $request->getSession()->getFlashBag()->add('success', \sprintf('%d entrada(s) de log removida(s).', $count));

        return new RedirectResponse('/dashboard/logs');
    }

    /**
     * Renders JSON bodies pretty (or keeps the raw text when not JSON).
     */
    private static function pretty(?string $body): ?string
    {
        if ($body === null || $body === '') {
            return null;
        }

        $decoded = json_decode($body, true, 512, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (json_last_error() === JSON_ERROR_NONE && (is_array($decoded) || is_object($decoded))) {
            return json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        return $body;
    }
}
