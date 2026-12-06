<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\GatewayException;
use App\Api\PayloadBuilder;
use App\Entity\Charge;
use App\Repository\ChargeRepository;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
class BoletoDocumentController
{
    /**
     * Public route (no auth): fake "boleto" page for a pending charge.
     */
    #[Route('/core/v5/boleto/charges/{chargeId}', name: 'api_boleto_doc', methods: ['GET'])]
    public function __invoke(string $chargeId, ChargeRepository $charges): Response
    {
        $charge = $charges->find($chargeId);
        if ($charge === null || $charge->getLastTransaction() === null || $charge->getOrder()->getCustomer() === null) {
            throw new GatewayException('boleto not found', 404);
        }

        $tx = $charge->getLastTransaction();
        if ($tx->getLine() === null) {
            throw new GatewayException('boleto not found', 404);
        }

        $esc = static fn (?string $s): string => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');

        $html = <<<HTML
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Boleto de teste {$esc($charge->getId())} — gateway-local</title>
<style>
  body { font-family: monospace; background: #f4f4f2; color: #222; padding: 2rem; }
  .boleto { background: #fff; max-width: 640px; margin: 0 auto; padding: 1.5rem;
            border: 1px solid #999; }
  .linha { font-size: 1.05rem; letter-spacing: .04em; word-break: break-all;
           border: 2px solid #222; padding: .6rem; margin: 1rem 0; }
  dt { font-weight: bold; margin-top: .8rem; }
  dd { margin-left: 0; }
  .banner { background: #ffd54f; padding: .5rem; font-size: .8rem; text-transform: uppercase; }
</style>
</head>
<body>
<div class="boleto">
  <div class="banner">Documento de teste — gateway-local (não pagável)</div>
  <h1>Boleto simulado</h1>
  <dl>
    <dt>Linha digitável</dt>
    <dd class="linha">{$esc($tx->getLine())}</dd>
    <dt>Vencimento</dt>
    <dd>{$esc(PayloadBuilder::datetime($tx->getDueAt()))}</dd>
    <dt>Valor</dt>
    <dd>R\$ {$esc(number_format($tx->getAmount() / 100, 2, ',', '.'))}</dd>
    <dt>Pagador</dt>
    <dd>{$esc($charge->getOrder()->getCustomer()->getName())}</dd>
    <dt>Instruções</dt>
    <dd>{$esc($tx->getInstructions() ?? '—')}</dd>
    <dt>Cobrança</dt>
    <dd>{$esc($charge->getId())} (status: {$esc($charge->getStatus())})</dd>
  </dl>
</div>
</body>
</html>
HTML;

        return new Response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
    }
}
