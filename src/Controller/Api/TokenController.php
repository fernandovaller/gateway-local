<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\BrandDetector;
use App\Api\CardValidator;
use App\Api\GatewayException;
use App\Api\IdGenerator;
use App\Api\JsonBody;
use App\Api\PayloadBuilder;
use App\Entity\CardToken;
use App\Repository\CardTokenRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Real gateway contract: this endpoint is the target of client-side
 * tokenization ( pagarme.js / TokenizeCard.js ) and authenticates EXCLUSIVELY
 * with the merchant public key in the appId query parameter — no Basic auth.
 */
#[AsController]
class TokenController
{
    public function __construct(
        private CardTokenRepository $tokens,
        private EntityManagerInterface $em,
    ) {
    }

    #[Route('/core/v5/tokens', name: 'api_tokens_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $appId = (string) $request->query->get('appId', '');
        if ($appId === '' || !str_starts_with($appId, 'pk_')) {
            throw new GatewayException('authentication requires the merchant public key in the appId query parameter (pk_...) and forbids secret keys here', 401);
        }

        $body = JsonBody::parse($request);

        if (($body['type'] ?? null) !== 'card') {
            throw new GatewayException('type is required and must be "card"', 400);
        }

        $card = $body['card'] ?? null;
        if (!is_array($card) || !isset($card['number'])) {
            throw new GatewayException('card is required (number, holder_name, exp_month, exp_year)', 400);
        }

        $digits = CardValidator::normalize((string) $card['number']);
        if (strlen($digits) < 13 || strlen($digits) > 19) {
            throw new GatewayException('card.number must contain 13 to 19 digits', 400);
        }
        if (!CardValidator::luhn($digits)) {
            throw new GatewayException('card.number is invalid (Luhn check failed)', 400);
        }

        $expMonth = $card['exp_month'] ?? null;
        $expYear = $card['exp_year'] ?? null;
        if (!is_int($expMonth) || !is_int($expYear) || $expMonth < 1 || $expMonth > 12) {
            throw new GatewayException('card.exp_month and card.exp_year are required (exp_month 1-12)', 400);
        }
        if (CardValidator::isExpired($expMonth, $expYear)) {
            throw new GatewayException('card expired', 400);
        }

        $cvv = isset($card['cvv']) ? (string) $card['cvv'] : null;
        if ($cvv !== null && !preg_match('/^\d{3,4}$/', $cvv)) {
            throw new GatewayException('card.cvv must be 3 or 4 digits', 400);
        }

        [$name, $ok] = $this->validatedHolderName($card);
        if (!$ok) {
            throw new GatewayException('card.holder_name is required (max 64 chars)', 400);
        }

        $brand = isset($card['brand']) && is_string($card['brand']) && $card['brand'] !== ''
            ? strtolower($card['brand'])
            : (BrandDetector::detect($digits) ?? 'visa');

        $token = new CardToken(IdGenerator::id('token'), $digits, $brand);
        $token->setHolderName($name);
        $token->setExpMonth(CardValidator::expiry($expMonth, $expYear)['month']);
        $token->setExpYear(CardValidator::expiry($expMonth, $expYear)['year']);
        $token->setCvv($cvv);
        if (isset($card['holder_document']) && is_scalar($card['holder_document'])) {
            $token->setHolderDocument((string) $card['holder_document']);
        }
        if (isset($card['label']) && is_string($card['label'])) {
            $token->setLabel($card['label']);
        }

        $this->em->persist($token);
        $this->em->flush();

        return new JsonResponse(self::payload($token), 200);
    }

    public static function payload(CardToken $token): array
    {
        return [
            'id' => $token->getId(),
            'type' => $token->getType(),
            'card' => [
                'last_four_digits' => $token->getLastFourDigits(),
                'holder_name' => $token->getHolderName(),
                'exp_month' => $token->getExpMonth(),
                'exp_year' => $token->getExpYear(),
                'brand' => $token->getBrand(),
                'label' => $token->getLabel(),
            ],
            'created_at' => PayloadBuilder::datetime($token->getCreatedAt()),
            'expires_at' => PayloadBuilder::datetime($token->getExpiresAt()),
        ];
    }

    /**
     * @return array{0: string, 1: bool}
     */
    private function validatedHolderName(array $card): array
    {
        $value = $card['holder_name'] ?? null;
        if (!is_string($value) || $value === '' || mb_strlen($value) > 64) {
            return ['', false];
        }

        return [$value, true];
    }
}
