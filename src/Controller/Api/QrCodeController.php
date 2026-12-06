<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\GatewayException;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\PngWriter;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
class QrCodeController
{
    /**
     * Public route (no auth): serves the pending Pix charge QR as PNG.
     */
    #[Route('/core/v5/pix/qr-codes/{transactionId}', name: 'api_pix_qrcode', methods: ['GET'],
        requirements: ['transactionId' => '[A-Za-z0-9_]+(\.png)?'])]
    public function __invoke(string $transactionId, \App\Repository\TransactionRepository $transactions): Response
    {
        $transactionId = str_replace('.png', '', $transactionId);
        $transaction = $transactions->find($transactionId);
        if ($transaction === null || $transaction->getQrCode() === null) {
            throw new GatewayException('pix qr code not found', 404);
        }

        $qrCode = new QrCode(
            data: $transaction->getQrCode(),
            size: 240,
            margin: 8,
            errorCorrectionLevel: ErrorCorrectionLevel::Low,
        );

        $png = (new PngWriter())->write($qrCode)->getString();

        return new Response($png, 200, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
