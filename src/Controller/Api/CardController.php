<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Api\BrandDetector;
use App\Api\CardValidator;
use App\Api\GatewayException;
use App\Api\IdGenerator;
use App\Api\JsonBody;
use App\Api\Paginator;
use App\Api\PayloadBuilder;
use App\Entity\Card;
use App\Repository\CustomerRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\Routing\Attribute\Route;

#[AsController]
class CardController
{
    public function __construct(
        private CustomerRepository $customers,
        private EntityManagerInterface $em,
    ) {
    }

    #[Route('/core/v5/customers/{customerId}/cards', name: 'api_cards_create', methods: ['POST'])]
    public function create(string $customerId, Request $request): JsonResponse
    {
        $customer = $this->customers->find($customerId);
        if ($customer === null) {
            throw new GatewayException(\sprintf('customer not found: %s', $customerId), 404);
        }

        $body = JsonBody::parse($request);

        $digits = CardValidator::normalize((string) ($body['number'] ?? ''));
        if (strlen($digits) < 13) {
            throw new GatewayException('number is required (13-19 digits)', 400);
        }
        if (!CardValidator::luhn($digits)) {
            throw new GatewayException('number is invalid (Luhn check failed)', 400);
        }

        $expMonth = $body['exp_month'] ?? null;
        $expYear = $body['exp_year'] ?? null;
        if (!is_int($expMonth) || !is_int($expYear) || $expMonth < 1 || $expMonth > 12) {
            throw new GatewayException('exp_month and exp_year are required (exp_month 1-12)', 400);
        }
        if (CardValidator::isExpired($expMonth, $expYear)) {
            throw new GatewayException('card expired', 400);
        }

        if (isset($body['cvv']) && !preg_match('/^\d{3,4}$/', (string) $body['cvv'])) {
            throw new GatewayException('cvv must be 3 or 4 digits', 400);
        }

        [$month, $year] = array_values(CardValidator::expiry($expMonth, $expYear));
        $card = new Card(IdGenerator::cardId());
        $card->setCustomer($customer);
        $holderName = $body['holder_name'] ?? $customer->getName();
        if (!is_string($holderName) || trim($holderName) === '') {
            throw new GatewayException('holder_name is required', 400);
        }
        $card->setHolderName($holderName);
        $card->setFirstSixDigits(substr($digits, 0, 6));
        $card->setLastFourDigits(substr($digits, -4));
        $card->setBrand((string) ($body['brand'] ?? BrandDetector::detect($digits) ?? 'visa'));
        $card->setExpMonth($month);
        $card->setExpYear($year);
        if (isset($body['holder_document']) && is_scalar($body['holder_document'])) {
            $card->setHolderDocument((string) $body['holder_document']);
        }
        if (isset($body['label']) && is_string($body['label'])) {
            $card->setLabel($body['label']);
        }
        if (is_array($body['billing_address'] ?? null)) {
            $card->setBillingAddress($body['billing_address']);
        }

        $this->em->persist($card);
        $customer->addCard($card);
        $this->em->flush();

        return new JsonResponse(PayloadBuilder::card($card), 200);
    }

    #[Route('/core/v5/customers/{customerId}/cards', name: 'api_cards_list', methods: ['GET'])]
    public function list(string $customerId, Request $request): JsonResponse
    {
        $customer = $this->customers->find($customerId);
        if ($customer === null) {
            throw new GatewayException(\sprintf('customer not found: %s', $customerId), 404);
        }

        $qb = $this->em->createQueryBuilder()
            ->select('k')
            ->from(Card::class, 'k')
            ->where('k.customer = :customer')
            ->setParameter('customer', $customer->getId())
            ->orderBy('k.createdAt', 'DESC');

        return new JsonResponse(
            Paginator::paginate($qb, $request, 'k.id', static fn (Card $c) => PayloadBuilder::card($c)),
        );
    }

    #[Route('/core/v5/cards/{cardId}', name: 'api_cards_get', methods: ['GET'])]
    public function get(string $cardId): JsonResponse
    {
        $card = $this->em->find(Card::class, $cardId);
        if ($card === null) {
            throw new GatewayException(\sprintf('card not found: %s', $cardId), 404);
        }

        return new JsonResponse(PayloadBuilder::card($card));
    }
}
