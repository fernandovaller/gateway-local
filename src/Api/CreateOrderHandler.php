<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\Card;
use App\Entity\Charge;
use App\Entity\Customer;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Transaction;
use App\Repository\CardRepository;
use App\Repository\CardTokenRepository;
use App\Repository\CustomerRepository;
use App\Webhooks\WebhookDispatcher;
use App\Webhooks\WebhookEvents;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Validates a POST /orders body, runs the credit card simulator and
 * persists the resulting order/charge/transaction cluster.
 */
class CreateOrderHandler
{
    private const SIMULATED_ACQUIRER = 'local_simulator';

    public function __construct(
        private EntityManagerInterface $em,
        private CustomerRepository $customers,
        private CardRepository $cards,
        private CardTokenRepository $tokens,
        private CardSimulator $simulator,
        private WebhookDispatcher $webhooks,
        private RequestStack $requests,
    ) {
    }

    public function handle(array $body): Order
    {
        $order = $this->buildOrder($body);

        $payments = self::bodyArray($body, 'payments');
        if ($payments === []) {
            throw new GatewayException('payments: at least one payment is required', 400);
        }

        foreach ($payments as $index => $payment) {
            if (!is_array($payment)) {
                throw new GatewayException("payments[$index] must be an object", 400);
            }

            $method = (string) ($payment['payment_method'] ?? '');
            match ($method) {
                'credit_card' => $this->processCreditCard($order, $payment, $index),
                Transaction::TYPE_PIX => $this->processPix($order, $payment, $index),
                Transaction::TYPE_BOLETO => $this->processBoleto($order, $payment, $index),
                default => throw new GatewayException(
                    \sprintf("payments[$index].payment_method is invalid: \"%s\"", $method),
                    400,
                ),
            };
        }

        OrderStatusSync::sync($order);

        $this->em->persist($order);
        $this->em->flush();

        $this->emitCreationEvents($order);

        return $order;
    }

    private function emitCreationEvents(Order $order): void
    {
        $this->webhooks->dispatch(WebhookEvents::ORDER_CREATED, $order);

        foreach ($order->getCharges() as $charge) {
            $this->webhooks->dispatch(WebhookEvents::CHARGE_CREATED, $charge);

            match ($charge->getStatus()) {
                Charge::STATUS_PAID => $this->webhooks->dispatch(WebhookEvents::CHARGE_PAID, $charge),
                Charge::STATUS_FAILED => $this->webhooks->dispatch(WebhookEvents::CHARGE_PAYMENT_FAILED, $charge),
                default => $this->webhooks->dispatch(WebhookEvents::CHARGE_PENDING, $charge),
            };
        }

        match ($order->getStatus()) {
            Order::STATUS_PAID => $this->webhooks->dispatch(WebhookEvents::ORDER_PAID, $order),
            Order::STATUS_FAILED => $this->webhooks->dispatch(WebhookEvents::ORDER_PAYMENT_FAILED, $order),
            default => null,
        };
    }

    private function buildOrder(array $body): Order
    {
        $itemsPayload = self::bodyArray($body, 'items');
        if ($itemsPayload === []) {
            throw new GatewayException('items: at least one item is required', 400);
        }

        $order = new Order(IdGenerator::orderId());
        $order->setCustomer($this->resolveCustomer($body));

        $order->setClosed((bool) ($body['closed'] ?? false));
        if (isset($body['code'])) {
            $order->setCode(self::validateString($body, 'code', 52));
        }
        if (isset($body['name'])) {
            $order->setName(self::validateString($body, 'name', 120));
        }
        if (isset($body['metadata'])) {
            $order->setMetadata($this->validateMetadata($body['metadata']));
        }

        foreach ($itemsPayload as $index => $item) {
            if (!is_array($item)) {
                throw new GatewayException("items[$index] must be an object", 400);
            }

            if (!isset($item['amount']) || !is_int($item['amount']) || $item['amount'] <= 0) {
                throw new GatewayException("items[$index].amount must be an integer greater than zero", 400);
            }

            $quantity = $item['quantity'] ?? 1;
            if (!is_int($quantity) || $quantity <= 0) {
                throw new GatewayException("items[$index].quantity must be an integer greater than zero", 400);
            }

            $orderItem = new OrderItem(IdGenerator::orderItemId());
            $orderItem->setCode(isset($item['code']) ? (string) $item['code'] : null);
            $orderItem->setDescription(isset($item['description']) ? (string) $item['description'] : null);
            $orderItem->setAmount($item['amount']);
            $orderItem->setQuantity($quantity);
            $order->addItem($orderItem);
        }

        if ($order->getAmount() <= 0) {
            throw new GatewayException('order amount must be greater than zero', 400);
        }

        return $order;
    }

    private function resolveCustomer(array $body): Customer
    {
        if (isset($body['customer_id'])) {
            $customerId = (string) $body['customer_id'];
            $customer = $this->customers->find($customerId);
            if ($customer === null) {
                throw new GatewayException(\sprintf('customer not found: %s', $customerId), 404);
            }

            return $customer;
        }

        $customerData = $body['customer'] ?? null;
        if (!is_array($customerData) || !isset($customerData['name'])) {
            throw new GatewayException('order requires a customer object or customer_id', 400);
        }

        // Idempotent by store-side code: reuse the customer when it matches.
        if (isset($customerData['code']) && $customerData['code'] !== '') {
            $existing = $this->customers->findOneBy(['code' => (string) $customerData['code']]);
            if ($existing !== null) {
                return $existing;
            }
        }

        [$name, $ok1] = self::validatedString($customerData, 'name', 64);
        if (!$ok1) {
            throw new GatewayException('customer.name is required (max 64 chars)', 400);
        }

        $customer = new Customer(IdGenerator::customerId());
        $customer->setName($name);

        if (isset($customerData['email'])) {
            $email = (string) $customerData['email'];
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new GatewayException('customer.email is invalid', 400);
            }
            $customer->setEmail($email);
        }

        if (isset($customerData['type'])) {
            if (!in_array($customerData['type'], Customer::STATUS_TYPES, true)) {
                throw new GatewayException('customer.type must be individual or company', 400);
            }
            $customer->setType($customerData['type']);
        }

        if (isset($customerData['code'])) {
            $customer->setCode(self::validateString($customerData, 'code', 52));
        }

        foreach (['document', 'document_type'] as $field) {
            if (isset($customerData[$field]) && is_scalar($customerData[$field])) {
                $setter = 'set'.str_replace('_', '', ucwords($field, '_'));
                $customer->$setter((string) $customerData[$field]);
            }
        }

        if (isset($customerData['address']) && is_array($customerData['address'])) {
            $customer->setAddress($customerData['address']);
        }
        if (isset($customerData['phones']) && is_array($customerData['phones'])) {
            $customer->setPhones($customerData['phones']);
        }
        if (isset($customerData['metadata'])) {
            $customer->setMetadata($this->validateMetadata($customerData['metadata']));
        }

        $this->em->persist($customer);

        return $customer;
    }

    /**
     * Charge amount: payments.amount override or full order amount.
     */
    private function chargeAmount(Order $order, array $payment, int $index): int
    {
        if (!isset($payment['amount'])) {
            return $order->getAmount();
        }

        if (!is_int($payment['amount']) || $payment['amount'] <= 0) {
            throw new GatewayException(\sprintf("payments[$index].amount must be a positive integer"), 400);
        }

        return $payment['amount'];
    }

    private function processPix(Order $order, array $payment, int $index): void
    {
        $amount = $this->chargeAmount($order, $payment, $index);

        $pix = $payment['pix'] ?? [];
        if (!is_array($pix)) {
            throw new GatewayException(\sprintf("payments[$index].pix must be an object"), 400);
        }

        $expiresIn = 300;
        if (isset($pix['expires_in']) && isset($pix['expires_at'])) {
            throw new GatewayException('pix.expires_at and pix.expires_in are mutually exclusive', 400);
        }

        if (isset($pix['expires_in'])) {
            if (!is_int($pix['expires_in']) || $pix['expires_in'] <= 0) {
                throw new GatewayException('pix.expires_in must be a positive integer (seconds)', 400);
            }
            $expiresIn = $pix['expires_in'];
        } elseif (isset($pix['expires_at'])) {
            try {
                $expiresAt = new \DateTimeImmutable($pix['expires_at']);
            } catch (\Exception) {
                throw new GatewayException('pix.expires_at must be an ISO 8601 date', 400);
            }
            $expiresIn = max(30, $expiresAt->getTimestamp() - time());
        }

        $additionalInformation = null;
        if (isset($pix['additional_information']) && is_array($pix['additional_information'])) {
            $additionalInformation = array_values(array_map(
                static fn ($item) => is_array($item)
                    ? ['name' => (string) ($item['name'] ?? ''), 'value' => (string) ($item['value'] ?? '')]
                    : ['name' => '', 'value' => (string) $item],
                $pix['additional_information'],
            ));
        }

        $charge = new Charge(IdGenerator::chargeId());
        $charge->setPaymentMethod(Transaction::TYPE_PIX);
        $charge->setAmount($amount);
        $charge->setStatus(Charge::STATUS_PENDING);

        $transaction = new Transaction(IdGenerator::transactionId());
        $transaction->setTransactionType(Transaction::TYPE_PIX);
        $transaction->setAmount($amount);
        $transaction->setStatus(Transaction::STATUS_PENDING_PAYMENT);
        $transaction->setSuccess(false);
        $transaction->setQrCode(PixQrCode::payload($charge->getId(), $amount));
        $transaction->setQrCodeUrl($this->requestHost().'/core/v5/pix/qr-codes/'.$transaction->getId().'.png');
        $transaction->setExpiresIn($expiresIn);
        $transaction->setAdditionalInformation($additionalInformation);

        $charge->addTransaction($transaction);
        $order->addCharge($charge);
    }

    private function processBoleto(Order $order, array $payment, int $index): void
    {
        $amount = $this->chargeAmount($order, $payment, $index);

        $boleto = $payment['boleto'] ?? [];
        if (!is_array($boleto)) {
            throw new GatewayException(\sprintf("payments[$index].boleto must be an object"), 400);
        }

        $bank = BoletoLine::validBank(isset($boleto['bank']) ? (string) $boleto['bank'] : null);
        if ($bank === null) {
            throw new GatewayException(
                'boleto.bank must be one of: '.implode(', ', ['001', '033', '237', '341', '745', '104']),
                400,
            );
        }

        $dueAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'))->modify('+7 days');
        if (isset($boleto['due_at'])) {
            try {
                $dueAt = new \DateTimeImmutable($boleto['due_at']);
            } catch (\Exception) {
                throw new GatewayException('boleto.due_at must be an ISO 8601 date', 400);
            }
        }

        $charge = new Charge(IdGenerator::chargeId());
        $charge->setPaymentMethod(Transaction::TYPE_BOLETO);
        $charge->setAmount($amount);
        $charge->setStatus(Charge::STATUS_PENDING);

        $transaction = new Transaction(IdGenerator::transactionId());
        $transaction->setTransactionType(Transaction::TYPE_BOLETO);
        $transaction->setAmount($amount);
        $transaction->setStatus(Transaction::STATUS_PENDING_PAYMENT);
        $transaction->setSuccess(false);
        $transaction->setLine(BoletoLine::digitableLine($bank));
        $transaction->setUrl($this->requestHost().'/core/v5/boleto/charges/'.$charge->getId());
        $transaction->setDueAt($dueAt);
        if (isset($boleto['instructions']) && is_scalar($boleto['instructions'])) {
            $transaction->setInstructions((string) $boleto['instructions']);
        }

        $charge->addTransaction($transaction);
        $order->addCharge($charge);
    }

    private function requestHost(): string
    {
        $request = $this->requests->getCurrentRequest();

        return $request?->getSchemeAndHttpHost() ?? 'http://127.0.0.1:8087';
    }

    private function processCreditCard(Order $order, array $payment, int $index): void
    {
        $creditCard = $payment['credit_card'] ?? null;
        if (!is_array($creditCard)) {
            throw new GatewayException(\sprintf("payments[$index].credit_card is required"), 400);
        }

        $operationType = (string) ($creditCard['operation_type'] ?? 'auth_and_capture');
        if (!in_array($operationType, ['auth_and_capture', 'auth_only'], true)) {
            throw new GatewayException('operation_type must be auth_and_capture or auth_only', 400);
        }

        $installments = $creditCard['installments'] ?? 1;
        if (!is_int($installments) || $installments < 1 || $installments > 12) {
            throw new GatewayException('credit_card.installments must be an integer between 1 and 12', 400);
        }

        $statementDescriptor = null;
        if (isset($creditCard['statement_descriptor'])) {
            if (!is_string($creditCard['statement_descriptor']) || $creditCard['statement_descriptor'] === '') {
                throw new GatewayException('credit_card.statement_descriptor must be a non-empty string', 400);
            }
            $statementDescriptor = mb_substr($creditCard['statement_descriptor'], 0, 22);
        }

        $amount = $this->chargeAmount($order, $payment, $index);

        $cardData = $this->resolveCardData($creditCard, $index);

        $charge = $this->runCardSimulation($order, $amount, $installments, $statementDescriptor, $operationType, $cardData);

        $order->addCharge($charge);
    }

    /**
     * Returns card data (saved entity or fresh payload fields) or throws.
     */
    private function resolveCardData(array $creditCard, int $index): ?array
    {
        if (isset($creditCard['card_id'])) {
            $card = $this->cards->find((string) $creditCard['card_id']);
            if ($card === null) {
                throw new GatewayException(\sprintf('card not found: %s', $creditCard['card_id']), 404);
            }

            return [
                'entity' => $card,
                'number_digits' => $card->getFirstSixDigits().str_repeat('0', 6).$card->getLastFourDigits(),
                'cvv' => null,
            ];
        }

        if (isset($creditCard['card_token'])) {
            $token = $this->tokens->find((string) $creditCard['card_token']);
            if ($token === null) {
                throw new GatewayException(\sprintf('card token not found: %s', $creditCard['card_token']), 404);
            }

            return [
                'entity' => null,
                'number_digits' => $token->getNumber(),
                'cvv' => $token->getCvv(),
                'holder_name' => $token->getHolderName(),
                'exp_month' => ['month' => $token->getExpMonth(), 'year' => $token->getExpYear()],
                'brand' => $token->getBrand(),
                'holder_document' => $token->getHolderDocument(),
                'label' => $token->getLabel(),
                'billing_address' => is_array($creditCard['billing_address'] ?? null) ? $creditCard['billing_address'] : null,
            ];
        }

        $cardPayload = $creditCard['card'] ?? null;
        if (!is_array($cardPayload) || !isset($cardPayload['number'])) {
            throw new GatewayException(
                \sprintf("payments[$index].credit_card.card is required (number, card_id or card_token)"),
                400,
            );
        }

        $digits = CardValidator::normalize((string) $cardPayload['number']);
        if (strlen($digits) < 13 || strlen($digits) > 19) {
            throw new GatewayException('card.number must contain 13 to 19 digits', 400);
        }

        if (!CardValidator::luhn($digits)) {
            throw new GatewayException('card.number is invalid (Luhn check failed)', 400);
        }

        $expMonth = $cardPayload['exp_month'] ?? null;
        $expYear = $cardPayload['exp_year'] ?? null;
        if ($expMonth === null || $expYear === null || !is_int($expMonth) || !is_int($expYear)
            || $expMonth < 1 || $expMonth > 12) {
            throw new GatewayException('card.exp_month and card.exp_year are required (exp_month 1-12)', 400);
        }

        if (CardValidator::isExpired($expMonth, $expYear)) {
            throw new GatewayException('card expired', 400);
        }

        $cvv = isset($cardPayload['cvv']) ? (string) $cardPayload['cvv'] : null;
        if ($cvv !== null && !preg_match('/^\d{3,4}$/', $cvv)) {
            throw new GatewayException('card.cvv must be 3 or 4 digits', 400);
        }

        return [
            'entity' => null,
            'number_digits' => $digits,
            'cvv' => $cvv,
            'holder_name' => (string) ($cardPayload['holder_name'] ?? ''),
            'exp_month' => CardValidator::expiry($expMonth, $expYear),
            'brand' => $cardPayload['brand'] ?? BrandDetector::detect($digits),
            'holder_document' => isset($cardPayload['holder_document']) ? (string) $cardPayload['holder_document'] : null,
            'label' => isset($cardPayload['label']) ? (string) $cardPayload['label'] : null,
            'billing_address' => is_array($cardPayload['billing_address'] ?? null) ? $cardPayload['billing_address'] : null,
        ];
    }

    /**
     * @param array|null $cardData
     */
    private function runCardSimulation(
        Order $order,
        int $amount,
        int $installments,
        ?string $statementDescriptor,
        string $operationType,
        ?array $cardData,
    ): Charge {
        $charge = new Charge(IdGenerator::chargeId());
        $charge->setPaymentMethod(Transaction::TYPE_CREDIT_CARD);
        $charge->setAmount($amount);

        $transaction = new Transaction(IdGenerator::transactionId());
        $transaction->setTransactionType(Transaction::TYPE_CREDIT_CARD);
        $transaction->setAmount($amount);
        $transaction->setInstallments($installments);
        $transaction->setStatementDescriptor($statementDescriptor);
        $transaction->setOperationType($operationType);
        $transaction->setAcquirerName(self::SIMULATED_ACQUIRER);
        $transaction->setAcquirerTid((string) random_int(10_000_000_000, 99_999_999_999));
        $transaction->setAcquirerNsu((string) random_int(10_000_000, 99_999_999));

        $simulation = $this->simulate($cardData['number_digits'] ?? '', $cardData['cvv'] ?? null);

        // Per-key policy: decline every card payment for this simulator key.
        $apiKey = $this->requests->getCurrentRequest()?->attributes->get('api_key');
        if ($apiKey instanceof \App\Entity\ApiKey && $apiKey->declinesAllCards() && $simulation->approved) {
            $simulation = new CardSimulation(CardSimulation::DECLINED, 'declined_by_policy', 'Card declined by simulator key policy');
        }

        $card = null;
        if ($cardData !== null) {
            $card = $cardData['entity'];
            if ($card === null) {
                $card = $this->createCard($order->getCustomer(), $cardData);
                $this->em->persist($card);
            }
            $transaction->setCard($card);
        }

        if ($simulation->approved) {
            $transaction->setAcquirerAuthCode(bin2hex(random_bytes(3)));
            $transaction->setAcquirerReturnCode('0000');
            $transaction->setAcquirerMessage($simulation->message);

            if ($operationType === 'auth_only') {
                // authorization flows capture later (POST /charges/{id}/capture)
                $transaction->setStatus(Transaction::STATUS_AUTHORIZED_PENDING_CAPTURE);
                $transaction->setSuccess(true);
                $transaction->setGatewayResponse([
                    'code' => '0000',
                    'message' => 'Authorized (pending capture)',
                ]);
                $charge->setStatus(Charge::STATUS_AUTHORIZED_PENDING_CAPTURE);
            } else {
                $transaction->setStatus(Transaction::STATUS_CAPTURED);
                $transaction->setSuccess(true);
                $transaction->setGatewayResponse([
                    'code' => '0000',
                    'message' => $simulation->message,
                ]);
                $charge->setStatus(Charge::STATUS_PAID);
                $charge->setPaidAmount($amount);
            }
        } else {
            $transaction->setStatus(Transaction::STATUS_FAILED);
            $transaction->setSuccess(false);
            $transaction->setAcquirerReturnCode($simulation->acquirerReturnCode);
            $transaction->setAcquirerMessage($simulation->message);
            $transaction->setGatewayResponse([
                'code' => $simulation->gatewayCode(),
                'message' => $simulation->message,
            ]);

            $charge->setStatus(Charge::STATUS_FAILED);
        }

        $charge->addTransaction($transaction);

        return $charge;
    }

    private function simulate(string $digits, ?string $cvv): CardSimulation
    {
        if ($digits === '') {
            return new CardSimulation(CardSimulation::APPROVED, '0000', 'Approved');
        }

        return $this->simulator->evaluate($digits, $cvv);
    }

    /**
     * @param array $cardData
     */
    private function createCard(?Customer $customer, array $cardData): Card
    {
        $card = new Card(IdGenerator::cardId());
        if ($customer !== null) {
            $card->setCustomer($customer);
        }
        $card->setHolderName($cardData['holder_name'] !== '' ? $cardData['holder_name'] : 'holder');
        $digits = $cardData['number_digits'];
        $card->setFirstSixDigits(substr($digits, 0, 6));
        $card->setLastFourDigits(substr($digits, -4));
        $card->setBrand($cardData['brand'] ?? 'visa');
        $card->setExpMonth($cardData['exp_month']['month']);
        $card->setExpYear($cardData['exp_month']['year']);
        $card->setHolderDocument($cardData['holder_document']);
        $card->setLabel($cardData['label']);
        $card->setBillingAddress($cardData['billing_address']);

        return $card;
    }

    private static function bodyArray(array $body, string $field): array
    {
        $value = $body[$field] ?? null;
        if (!is_array($value)) {
            throw new GatewayException(\sprintf('%s must be an array', $field), 400);
        }

        return array_values($value);
    }

    private static function validateString(array $data, string $field, int $maxLength): string
    {
        $value = $data[$field] ?? null;
        if (!is_string($value) || $value === '' || mb_strlen($value) > $maxLength) {
            throw new GatewayException(\sprintf('%s must be a non-empty string (max %d chars)', $field, $maxLength), 400);
        }

        return $value;
    }

    /**
     * @return array{0: string, 1: bool}
     */
    private static function validatedString(array $data, string $field, int $maxLength): array
    {
        $value = $data[$field] ?? null;
        if (!is_string($value) || mb_strlen($value) > $maxLength) {
            return ['', false];
        }

        return [$value, true];
    }

    private function validateMetadata(mixed $metadata): array
    {
        if (!is_array($metadata) || array_is_list($metadata)) {
            throw new GatewayException('metadata must be an object of scalar values', 400);
        }

        foreach ($metadata as $value) {
            if (!is_scalar($value) && $value !== null) {
                throw new GatewayException('metadata values must be scalar', 400);
            }
        }

        return $metadata;
    }
}
