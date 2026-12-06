<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\WebhookDelivery;
use App\Repository\ApiRequestLogRepository;
use App\Repository\WebhookDeliveryRepository;
use App\Webhooks\ChargeCancellation;
use App\Webhooks\ChargeSettlement;
use App\Webhooks\DeliverySender;
use App\Webhooks\Signature;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Functional simulation matrix over the real HTTP surface — the same
 * contract user projects rely on.
 */
class ApiSuiteTest extends WebTestCase
{
    private const KEY = 'sk_local_ci-matrix';
    private const APPROVED_CARD = '4000000000000002';
    private const DECLINED_CARD = '4000000000009995';
    private const ANTIFRAUD_CARD = '4000000000000010';

    private \Symfony\Bundle\FrameworkBundle\KernelBrowser $client;
    private array $lastBody = [];
    private string $suffix;

    protected function setUp(): void
    {
        parent::setUp();
        $this->client = self::createClient();
        $this->suffix = substr(uniqid(), -6);

        // self-seed bootstrap: a fresh install creates the first sk_ key from
        // the first authenticated request; make it deterministic for the suite
        $repo = self::getContainer()->get(\App\Repository\ApiKeyRepository::class);
        if ($repo->count([]) === 0) {
            $this->api('GET', '/core/v5/orders');
        }
    }

    public function testPingIsPublic(): void
    {
        [$status, $body] = $this->api('GET', '/core/v5/ping', key: null);

        self::assertSame(200, $status);
        self::assertSame('ok', $body['status']);
        self::assertSame('pagarme-core-v5', $body['compatible_with']);
    }

    public function testAuthIsRequired(): void
    {
        [$status] = $this->api('GET', '/core/v5/orders', key: null);
        self::assertSame(401, $status);

        [$status] = $this->api('GET', '/core/v5/orders', key: 'sk_local_errada');
        self::assertSame(401, $status);
        self::assertArrayHasKey('message', $this->lastBody);
    }

    public function testApprovedCreditCardOrder(): void
    {
        [$status, $o] = $this->createOrder(1500, self::APPROVED_CARD);

        self::assertSame(200, $status, json_encode($o));
        self::assertSame('paid', $o['status']);
        self::assertSame(1500, $o['amount']);
        self::assertSame(1500, $o['paid_amount']);
        self::assertNotNull($o['paid_at']);
        self::assertSame('BRL', $o['currency']);

        $charge = $o['charges'][0] ?? null;
        self::assertNotNull($charge);
        self::assertSame('paid', $charge['status']);
        self::assertSame('credit_card', $charge['payment_method']);

        $tx = $charge['last_transaction'];
        self::assertSame('captured', $tx['status']);
        self::assertTrue($tx['success']);
        self::assertSame('0000', $tx['acquirer_return_code']);
        self::assertNotNull($tx['acquirer_tid']);
        self::assertNotNull($tx['card']);
        self::assertSame('0002', $tx['card']['last_four_digits']);
        self::assertSame('visa', $tx['card']['brand']);
    }

    public function testDeclinedInsufficientFunds(): void
    {
        [, $o] = $this->createOrder(2000, self::DECLINED_CARD);

        self::assertSame('failed', $o['status']);
        self::assertSame(0, $o['paid_amount']);
        $tx = $o['charges'][0]['last_transaction'];
        self::assertSame('failed', $tx['status']);
        self::assertFalse($tx['success']);
        self::assertSame('1010', $tx['acquirer_return_code']);
        self::assertSame('Insufficient funds', $tx['acquirer_message']);
        self::assertNotNull($tx['card']); // declined keeps the snapshot, as the real gateway renders card data
    }

    public function testAntifraudVariants(): void
    {
        [, $o1] = $this->createOrder(3000, self::ANTIFRAUD_CARD);
        self::assertSame('failed', $o1['status']);
        self::assertSame('antifraud_reproved', $o1['charges'][0]['last_transaction']['gateway_response']['code']);

        [$status, $o2] = $this->createOrder(3100, self::APPROVED_CARD, cvvOverride: '100');
        self::assertSame(200, $status, json_encode($o2));
        self::assertSame('antifraud_failed', $o2['charges'][0]['last_transaction']['gateway_response']['code']);
    }

    public function testStructuralCardValidation(): void
    {
        [$status, $b] = $this->createOrder(100, '1234567890123456');
        self::assertSame(400, $status, json_encode($b));
        self::assertStringContainsStringIgnoringCase('luhn', $b['message']);

        [$status, $b] = $this->createOrder(100, self::APPROVED_CARD, expYear: 2019);
        self::assertSame(400, $status, json_encode($b));
        self::assertSame('card expired', $b['message']);

        [$status] = $this->createOrder(100, self::APPROVED_CARD, cvvOverride: '12');
        self::assertSame(400, $status);
    }

    public function testOrderValidationErrors(): void
    {
        [$status] = $this->api('POST', '/core/v5/orders', null, self::KEY, ['items' => [], 'payments' => [], 'customer' => ['name' => 'X']]);
        self::assertSame(400, $status);

        [$status] = $this->api('POST', '/core/v5/orders', null, self::KEY, ['items' => [['code' => 'x', 'amount' => 100]], 'payments' => []]);
        self::assertSame(400, $status);

        [$status, $b] = $this->api('POST', '/core/v5/orders', null, self::KEY, ['items' => [['code' => 'x', 'amount' => 100]], 'payments' => [['payment_method' => 'boleto', 'boleto' => []]]]);
        self::assertSame(400, $status, json_encode($b)); // customer missing
        self::assertStringContainsString('customer', $b['message']);

        [$status] = $this->api('POST', '/core/v5/orders', null, self::KEY, ['items' => [['code' => 'x', 'amount' => 100]], 'payments' => [['payment_method' => 'google_pay']], 'customer' => ['name' => 'X']]);
        self::assertSame(400, $status);
    }

    public function testPixFlow(): void
    {
        [$status, $o] = $this->createOrder(4500, pix: true);

        self::assertSame(200, $status, json_encode($o));
        self::assertSame('pending', $o['status']);
        $charge = $o['charges'][0];
        self::assertSame('pending', $charge['status']);
        $tx = $charge['last_transaction'];
        self::assertSame('pending_payment', $tx['status']);
        self::assertStringStartsWith('00020126', $tx['qr_code']);
        self::assertMatchesRegularExpression('/6304[A-F0-9]{4}$/', $tx['qr_code']);
        self::assertSame(600, $tx['expires_in']);
        self::assertNotNull($tx['qr_code_url']);

        // QR PNG is served publicly (no auth)
        $path = parse_url((string) $tx['qr_code_url'], PHP_URL_PATH);
        $this->client->request('GET', (string) $path);
        $resp = $this->client->getResponse();
        self::assertSame(200, $resp->getStatusCode());
        self::assertSame('image/png', $resp->headers->get('Content-Type'));
    }

    public function testBoletoFlow(): void
    {
        [$status, $o] = $this->api('POST', '/core/v5/orders', null, self::KEY, [
            'items' => [['code' => 'b', 'amount' => 8000]],
            'customer' => ['name' => 'Boleto Tester'],
            'payments' => [[
                'payment_method' => 'boleto',
                'boleto' => ['bank' => '033', 'due_at' => '2030-01-31', 'instructions' => 'Nao receber apos vencimento'],
            ]],
        ]);

        self::assertSame(200, $status, json_encode($o ?? null));
        self::assertSame('pending', $o['status']);
        $tx = $o['charges'][0]['last_transaction'];
        self::assertSame('pending_payment', $tx['status']);
        self::assertStringStartsWith('033', str_replace(['.', ' '], '', $tx['line']));
        self::assertSame('2030-01-31T00:00:00.000Z', $tx['due_at']);
        self::assertSame('Nao receber apos vencimento', $tx['instructions']);
        self::assertNotNull($tx['url']);

        // fake document page is public
        $path = parse_url((string) $tx['url'], PHP_URL_PATH);
        $this->client->request('GET', (string) $path);
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
    }

    public function testCardTokenization(): void
    {
        // public-key only auth (no Basic header allowed here)
        [$status] = $this->api('POST', '/core/v5/tokens', null, null, $this->tokenBody(self::DECLINED_CARD));
        self::assertSame(401, $status);

        [$status, $b] = $this->api('POST', '/core/v5/tokens?appId=pk_local_test', null, null, $this->tokenBody('4000000000000011'));
        self::assertSame(400, $status, json_encode($b ?? null));
        self::assertStringContainsStringIgnoringCase('luhn', $b['message']);

        // token from declined card -> order fails through the same engine
        $token = $this->createToken(self::DECLINED_CARD);
        self::assertStringStartsWith('token_', $token['id']);
        self::assertSame('9995', $token['card']['last_four_digits']);
        self::assertArrayHasKey('expires_at', $token);

        [$status, $o] = $this->api('POST', '/core/v5/orders', null, self::KEY, [
            'items' => [['code' => 't1', 'amount' => 5000]],
            'customer' => ['name' => 'Token Tester'],
            'payments' => [['payment_method' => 'credit_card', 'credit_card' => [
                'card_token' => $token['id'],
                'billing_address' => ['country' => 'BR', 'state' => 'SP', 'city' => 'SP', 'zip_code' => '01310900', 'line_1' => 'Av, 1'],
            ]]],
        ]);
        self::assertSame(200, $status, json_encode($o ?? null));
        self::assertSame('failed', $o['status']);
        self::assertSame('1010', $o['charges'][0]['last_transaction']['acquirer_return_code']);

        // token from approved card -> paid and card lands in vault
        $token2 = $this->createToken(self::APPROVED_CARD);
        [, $o2] = $this->createOrder(6000, useTokenId: $token2['id']);
        self::assertSame('paid', $o2['status']);
        $card = $o2['charges'][0]['last_transaction']['card'];
        self::assertNotNull($card['id']);
        self::assertSame('0002', $card['last_four_digits']);
    }

    public function testVaultCardIdReuse(): void
    {
        [, $o] = $this->createOrder(400, self::APPROVED_CARD);
        $cardId = $o['charges'][0]['last_transaction']['card']['id'];
        $customerId = $o['customer_id'];

        [$status, $o2] = $this->api('POST', '/core/v5/orders', null, self::KEY, [
            'items' => [['code' => 'r', 'amount' => 700]],
            'customer_id' => $customerId,
            'payments' => [['payment_method' => 'credit_card', 'credit_card' => ['card_id' => $cardId]]],
        ]);
        self::assertSame(200, $status, json_encode($o2 ?? null));
        self::assertSame('paid', $o2['status']); // suffix rule preserved (0002)
    }

    public function testCustomersCrudAndUpsert(): void
    {
        [$status, $c] = $this->createCustomer('Up Tester', 'up-code-'.$this->suffix);
        self::assertSame(200, $status, json_encode($c ?? null));
        $id = $c['id'];

        [, $c2] = $this->createCustomer('Up Tester', 'up-code-'.$this->suffix);
        self::assertSame($id, $c2['id']); // idempotent by store code

        [$status, $c3] = $this->api('PUT', '/core/v5/customers/'.$id, null, self::KEY, ['email' => 'up@tester.dev']);
        self::assertSame(200, $status);
        self::assertSame('up@tester.dev', $c3['email']);

        [$status] = $this->api('DELETE', '/core/v5/customers/'.$id);
        self::assertSame(204, $status);

        [$status, $b] = $this->api('GET', '/core/v5/customers/'.$id);
        self::assertSame(404, $status);
        self::assertArrayHasKey('message', $b);
    }

    public function testCancelPendingAndRefundPaid(): void
    {
        // pending pix -> cancel (void)
        [, $o1] = $this->createOrder(1100, pix: true);
        $ch1 = $o1['charges'][0]['id'];
        [$status, $c1] = $this->api('DELETE', '/core/v5/charges/'.$ch1, null, self::KEY, ['reason' => '4000']);
        self::assertSame(200, $status, json_encode($c1 ?? null));
        self::assertSame('canceled', $c1['status']);
        self::assertSame(1100, $c1['canceled_amount']);
        self::assertSame('canceled', $c1['last_transaction']['status']);
        [, $o1b] = $this->api('GET', '/core/v5/orders/'.$o1['id']);
        self::assertSame('canceled', $o1b['status']);

        // paid card -> instant refund (new refunded transaction, op cancel)
        [, $o2] = $this->createOrder(1200, self::APPROVED_CARD);
        $ch2 = $o2['charges'][0]['id'];
        [$status, $c2] = $this->api('DELETE', '/core/v5/charges/'.$ch2, null, self::KEY, ['reason' => '4000']);
        self::assertSame(200, $status, json_encode($c2 ?? null));
        self::assertSame('canceled', $c2['status']);
        $tx = $c2['last_transaction'];
        self::assertSame('refunded', $tx['status']);
        self::assertSame('cancel', $tx['operation_type']);
        self::assertTrue($tx['success']);
        [, $o2b] = $this->api('GET', '/core/v5/orders/'.$o2['id']);
        self::assertSame('canceled', $o2b['status']);

        // terminal charge cannot be refunded again
        [$status] = $this->api('DELETE', '/core/v5/charges/'.$ch2);
        self::assertSame(400, $status);
    }

    public function testTwoPhasePixRefund(): void
    {
        [, $o] = $this->createOrder(1300, pix: true);
        /** @var \App\Entity\Charge $charge */
        $charge = self::getContainer()->get(\App\Repository\ChargeRepository::class)
            ->find($o['charges'][0]['id']);

        self::getContainer()->get(ChargeSettlement::class)
            ->settle($charge, ChargeSettlement::OUTCOME_PAID, 'ci test');

        [$status, $c] = $this->api('DELETE', '/core/v5/charges/'.$charge->getId());
        self::assertSame(200, $status, json_encode($c ?? null));
        self::assertSame('processing', $c['status']);
        self::assertSame('pending_refund', $c['last_transaction']['status']);

        // the test client resets services between requests: re-fetch the
        // charge so the entity instance matches the flushed state
        /** @var \App\Entity\Charge $charge */
        $charge = self::getContainer()->get(\App\Repository\ChargeRepository::class)
            ->find($charge->getId());
        self::getContainer()->get(ChargeCancellation::class)->completeRefund($charge);
        [$status, $c2] = $this->api('GET', '/core/v5/charges/'.$charge->getId());
        self::assertSame(200, $status, json_encode($c2 ?? null));
        self::assertSame('canceled', $c2['status']);
        self::assertSame('refunded', $c2['last_transaction']['status']);
    }

    public function testWebhookRegistrationAndDeliveryRows(): void
    {
        [$status] = $this->api('POST', '/core/v5/webhooks', null, self::KEY, [
            'url' => 'http://127.0.0.1:9/unreachable',
            'events' => ['payment_order'],
        ]);
        self::assertSame(400, $status); // unknown event rejected

        [$status, $hook] = $this->api('POST', '/core/v5/webhooks', null, self::KEY, [
            'url' => 'http://127.0.0.1:9/unreachable',
        ]);
        self::assertSame(200, $status, json_encode($hook ?? null));
        self::assertStringStartsWith('hook_', $hook['id']);
        self::assertArrayHasKey('events', $hook);

        $ordersBefore = count($this->deliveries()->findBy(['event' => 'order.created']));
        $this->createOrder(1700, pix: true);
        $queued = array_slice($this->deliveries()->findBy(['event' => 'order.created']), $ordersBefore);
        self::assertNotEmpty($queued);
        $payload = $queued[0]->getPayload();
        self::assertSame('order.created', $payload['type']);
        self::assertArrayHasKey('id', $payload);
        self::assertArrayHasKey('data', $payload);

        // unreachable endpoint -> attempt recorded, still pending with backoff
        $delivered = self::getContainer()->get(DeliverySender::class)->send($queued[0]);
        self::assertFalse($delivered);
        self::assertSame(1, $queued[0]->getAttempts());
        self::assertSame(WebhookDelivery::STATUS_PENDING, $queued[0]->getStatus());
        self::assertSame(0, $queued[0]->getLastResponseStatus());
        self::assertNotNull($queued[0]->getNextAttemptAt());
    }

    public function testWebhookSignature(): void
    {
        $secret = 'local';
        $body = '{"x":1}';
        $header = Signature::sign($body, $secret);

        self::assertTrue(Signature::verify($header, $body, $secret));

        // tampered hmac
        [$t] = sscanf($header, 't=%d,%s');
        $forged = 't='.$t.',hmac='.str_repeat('a', 64);
        self::assertFalse(Signature::verify($forged, $body, $secret));

        // stale timestamp beyond tolerance
        $stale = Signature::sign($body, $secret, new \DateTimeImmutable('-1 hour', new \DateTimeZone('UTC')));
        self::assertFalse(Signature::verify($stale, $body, $secret, 300));
    }

    public function testTrafficLogPrivacy(): void
    {
        $this->createOrder(1900, self::APPROVED_CARD);
        /** @var ApiRequestLogRepository $repo */
        $repo = self::getContainer()->get(ApiRequestLogRepository::class);
        $last = $repo->createQueryBuilder('l')->orderBy('l.id', 'DESC')->setMaxResults(1)->getQuery()->getSingleResult();

        self::assertSame('POST', $last->getMethod());
        self::assertSame('/core/v5/orders', $last->getPath());
        self::assertStringContainsString('0002', (string) $last->getRequestBody());
        self::assertStringNotContainsString(self::KEY, (string) $last->getKeyLabel());
        self::assertStringNotContainsString(self::KEY, (string) $last->getResponseBody());
        self::assertStringContainsString('ativa:', (string) $last->getKeyLabel());
    }

    public function testChargeGetListAndNotFound(): void
    {
        [$status, $b] = $this->api('GET', '/core/v5/charges/ch_inexistente0000');
        self::assertSame(404, $status);
        self::assertArrayHasKey('message', $b);

        [$status, $list] = $this->api('GET', '/core/v5/charges?size=2');
        self::assertSame(200, $status, json_encode($list ?? null));
        self::assertSame(2, $list['paging']['limit']);
        self::assertLessThanOrEqual(2, count($list['data']));
    }

    public function testAuthOnlyRequiresCapture(): void
    {
        // auth_only order authorizes without capturing
        [$status, $o] = $this->api('POST', '/core/v5/orders', null, self::KEY, [
            'items' => [['code' => 'cap', 'amount' => 2200]],
            'customer' => ['name' => 'Capture Tester'],
            'payments' => [['payment_method' => 'credit_card', 'credit_card' => [
                'operation_type' => 'auth_only',
                'card' => ['number' => self::APPROVED_CARD, 'holder_name' => 'CI MATRIX', 'exp_month' => 12, 'exp_year' => 2030],
            ]]],
        ]);
        self::assertSame(200, $status, json_encode($o ?? null));

        self::assertSame('authorized_pending_capture', $o['charges'][0]['status']);
        self::assertSame('authorized_pending_capture', $o['charges'][0]['last_transaction']['status']);
        self::assertTrue($o['charges'][0]['last_transaction']['success']);
        self::assertNotSame('paid', $o['status']);
        self::assertSame(0, $o['paid_amount']);

        $chargeId = $o['charges'][0]['id'];
        $orderId = $o['id'];

        // refund from authorized state is not allowed
        [$status, $b] = $this->api('DELETE', '/core/v5/charges/'.$chargeId, null, self::KEY, ['reason' => '4000']);
        self::assertSame(200, $status, json_encode($b ?? null)); // cancel (void) is allowed
        [, $o2] = $this->api('GET', '/core/v5/orders/'.$orderId);
        self::assertSame('canceled', $o2['status']);

        // new auth_only order -> capture -> paid/captured
        [, $o3] = $this->api('POST', '/core/v5/orders', null, self::KEY, [
            'items' => [['code' => 'cap2', 'amount' => 3300]],
            'customer' => ['name' => 'Capture Tester'],
            'payments' => [['payment_method' => 'credit_card', 'credit_card' => [
                'operation_type' => 'auth_only',
                'card' => ['number' => self::APPROVED_CARD, 'holder_name' => 'CI MATRIX', 'exp_month' => 12, 'exp_year' => 2030],
            ]]],
        ]);
        $chId = $o3['charges'][0]['id'];

        // capture requires valid amount
        [$status] = $this->api('POST', '/core/v5/charges/'.$chId.'/capture', null, self::KEY, ['amount' => 1]);
        self::assertSame(400, $status);

        [$status, $c] = $this->api('POST', '/core/v5/charges/'.$chId.'/capture');
        self::assertSame(200, $status, json_encode($c ?? null));
        self::assertSame('paid', $c['status']);
        self::assertSame('captured', $c['last_transaction']['status']);
        self::assertSame('0000', $c['last_transaction']['acquirer_return_code']);
        self::assertSame(3300, $c['paid_amount']);

        [, $o4] = $this->api('GET', '/core/v5/orders/'.$o3['id']);
        self::assertSame('paid', $o4['status']);

        // double capture is rejected
        [$status] = $this->api('POST', '/core/v5/charges/'.$chId.'/capture');
        self::assertSame(400, $status);
    }

    public function testKeyBehaviourDeclinesCards(): void
    {
        $em = self::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);
        $apiKey = new \App\Entity\ApiKey();
        $apiKey->setKey('sk_local_decline-me');
        $apiKey->setLabel('ci decline key');
        $apiKey->setBehaviors(['cards' => 'decline']);
        $em->persist($apiKey);
        $em->flush();
        $em->clear();

        [$status, $o] = $this->createOrder(2100, self::APPROVED_CARD, key: 'sk_local_decline-me');
        self::assertSame(200, $status, json_encode($o ?? null));
        self::assertSame('failed', $o['status']);
        self::assertSame('declined_by_policy', $o['charges'][0]['last_transaction']['acquirer_return_code']);
        self::assertSame('Card declined by simulator key policy', $o['charges'][0]['last_transaction']['acquirer_message']);

        // normal keys keep approving
        [$status, $o2] = $this->createOrder(2200, self::APPROVED_CARD);
        self::assertSame('paid', $o2['status']);
    }

    public function testPaymentLinkCheckoutFlow(): void
    {
        // real contract: paymentlinks body with payment_settings/cart_settings
        [$status, $b] = $this->api('POST', '/core/v5/paymentlinks', null, self::KEY, [
            'type' => 'subscription',
            'cart_settings' => ['items' => [['amount' => 1000]]],
        ]);
        self::assertSame(400, $status, json_encode($b ?? null)); // subscriptions not simulated

        [$status, $b] = $this->api('POST', '/core/v5/paymentlinks', null, self::KEY, [
            'type' => 'order',
            'name' => 'Checkout CI',
            'payment_settings' => ['accepted_payment_methods' => ['credit_card', 'pix']],
            'cart_settings' => ['items' => [['name' => 'Item A', 'amount' => 2500]]],
            'max_paid_sessions' => 2,
        ]);
        self::assertSame(200, $status, json_encode($b ?? null));
        $linkId = $b['id'];
        self::assertStringStartsWith('pl_', $linkId);
        self::assertSame('active', $b['status']);
        self::assertSame(2500, $b['total_cost']);
        self::assertStringEndsWith('/payment-links/'.$linkId, $b['url']);

        // hosted checkout renders without auth
        $this->client->request('GET', '/payment-links/'.$linkId);
        $html = $this->client->getResponse()->getContent();
        self::assertSame(200, $this->client->getResponse()->getStatusCode());
        self::assertStringContainsString('Checkout CI', $html);
        self::assertStringContainsString('data-link', $html);

        // declining card via link -> order created failed (same engine)
        [$status, $pay] = $this->api('POST', '/payment-links/'.$linkId.'/pay', null, null, [
            'payment_method' => 'credit_card',
            'card' => ['number' => self::DECLINED_CARD, 'holder_name' => 'L T', 'exp_month' => 12, 'exp_year' => 2030, 'cvv' => '123'],
        ]);
        self::assertSame(200, $status, json_encode($pay ?? null));
        self::assertSame('failed', $pay['order_status']);
        self::assertNull($pay['success_url'] ?? null);

        // approved card -> order paid, paid session counter increments
        [$status, $pay2] = $this->api('POST', '/payment-links/'.$linkId.'/pay', null, null, [
            'payment_method' => 'credit_card',
            'card' => ['number' => self::APPROVED_CARD, 'holder_name' => 'L T', 'exp_month' => 12, 'exp_year' => 2030, 'cvv' => '123'],
        ]);
        self::assertSame(200, $status, json_encode($pay2 ?? null));
        self::assertSame('paid', $pay2['order_status']);

        // unpaid method not accepted by this link
        [$status] = $this->api('POST', '/payment-links/'.$linkId.'/pay', null, null, ['payment_method' => 'boleto']);
        self::assertSame(400, $status);

        // pix flow via link -> pending -> settle -> paid (2 paid sessions)
        [$status, $pix] = $this->api('POST', '/payment-links/'.$linkId.'/pay', null, null, ['payment_method' => 'pix']);
        self::assertSame(200, $status, json_encode($pix ?? null));
        self::assertSame('pending', $pix['order_status']);
        self::assertNotNull($pix['charge']['last_transaction']['qr_code']);

        [$status, $st] = $this->api('POST', '/payment-links/'.$linkId.'/settle', null, null, ['order_id' => $pix['order_id']]);
        self::assertSame(200, $status, json_encode($st ?? null));
        self::assertSame('paid', $st['order_status']);

        [$status, $link] = $this->api('GET', '/core/v5/paymentlinks/'.$linkId);
        self::assertSame(200, $status);
        self::assertSame(2, $link['total_paid_sessions']);
        self::assertGreaterThanOrEqual(1, $link['total_sessions']); // checkout opens counted

        // max_paid_sessions reached
        [$status, $pay3] = $this->api('POST', '/payment-links/'.$linkId.'/pay', null, null, [
            'payment_method' => 'credit_card',
            'card' => ['number' => self::APPROVED_CARD, 'holder_name' => 'L T', 'exp_month' => 12, 'exp_year' => 2030],
        ]);
        self::assertSame(400, $status, json_encode($pay3 ?? null));
        self::assertStringContainsString('max_paid_sessions', $pay3['message']);

        // cancel link
        [$status] = $this->api('DELETE', '/core/v5/paymentlinks/'.$linkId);
        self::assertSame(200, $status);
    }

    public function testPartialRefundAccumulation(): void
    {
        [, $o] = $this->createOrder(2500, self::APPROVED_CARD);
        $chargeId = $o['charges'][0]['id'];

        // first partial: charge partial_refunded, order remains paid
        [$status, $c1] = $this->api('DELETE', '/core/v5/charges/'.$chargeId, null, self::KEY, ['amount' => 1000]);
        self::assertSame(200, $status, json_encode($c1 ?? null));
        self::assertSame('partial_refunded', $c1['status']);
        self::assertSame(1000, $c1['canceled_amount']);
        self::assertSame(2500, $c1['paid_amount']);
        self::assertSame('partial_refunded', $c1['last_transaction']['status']);
        self::assertSame(1000, $c1['last_transaction']['amount']);
        self::assertSame('cancel', $c1['last_transaction']['operation_type']);

        [, $o1] = $this->api('GET', '/core/v5/orders/'.$o['id']);
        self::assertSame('paid', $o1['status']);

        // balance guard
        [$status, $b] = $this->api('DELETE', '/core/v5/charges/'.$chargeId, null, self::KEY, ['amount' => 2000]);
        self::assertSame(400, $status, json_encode($b ?? null));

        // second partial reaching the total: charge fully canceled
        [$status, $c2] = $this->api('DELETE', '/core/v5/charges/'.$chargeId, null, self::KEY, ['amount' => 1500]);
        self::assertSame(200, $status, json_encode($c2 ?? null));
        self::assertSame('canceled', $c2['status']);
        self::assertSame(2500, $c2['canceled_amount']);
        self::assertSame('refunded', $c2['last_transaction']['status']);
        self::assertSame(1500, $c2['last_transaction']['amount']);

        [, $o2] = $this->api('GET', '/core/v5/orders/'.$o['id']);
        self::assertSame('canceled', $o2['status']);

        // pending charge: partial cancel is not a thing in the real flow (full void)
        [, $o3] = $this->createOrder(800, pix: true);
        [$status, $b] = $this->api('DELETE', '/core/v5/charges/'.$o3['charges'][0]['id'], null, self::KEY, ['amount' => 300]);
        self::assertSame(200, $status, json_encode($b ?? null));
        self::assertSame('canceled', $b['status']);
        self::assertSame(800, $b['canceled_amount']);

        // canceled charges cannot be refunded again
        [$status] = $this->api('DELETE', '/core/v5/charges/'.$o3['charges'][0]['id'], null, self::KEY, ['amount' => 300]);
        self::assertSame(400, $status);
    }

    public function testWebhookChaosModes(): void
    {
        // fail: synthetic 500 recorded, delivery stays pending (backoff)
        [$status, $hook] = $this->api('POST', '/core/v5/webhooks', null, self::KEY, [
            'url' => 'http://127.0.0.1:9/dead-anyway',
            'chaos_mode' => 'fail',
        ]);
        self::assertSame(200, $status, json_encode($hook ?? null));
        $this->createOrder(2400, self::APPROVED_CARD);
        $deliveries = array_values(array_filter(
            $this->deliveries()->findBy(['event' => 'charge.paid'], ['id' => 'DESC']),
            static fn (WebhookDelivery $d) => $d->getEndpoint()?->getId() === $hook['id'],
        ));
        self::assertNotFalse($deliveries[0] ?? false);
        $sender = self::getContainer()->get(DeliverySender::class);
        self::assertFalse($sender->send($deliveries[0]));
        self::assertSame(1, $deliveries[0]->getAttempts());
        self::assertSame(500, $deliveries[0]->getLastResponseStatus());
        self::assertStringContainsString('chaos: fail', (string) $deliveries[0]->getLastResponseBody());
        self::assertNotNull($deliveries[0]->getNextAttemptAt());

        // invalid chaos mode rejected
        [$status, $b] = $this->api('POST', '/core/v5/webhooks', null, self::KEY, ['url' => 'http://127.0.0.1:9/x', 'chaos_mode' => 'chaos']);
        self::assertSame(400, $status, json_encode($b ?? null));
    }

    public function testChargebackDispute(): void
    {
        [$status, $hook] = $this->api('POST', '/core/v5/webhooks', null, self::KEY, [
            'url' => 'http://127.0.0.1:9/nope', 'events' => ['chargeback.received'],
        ]);
        self::assertSame(200, $status, json_encode($hook ?? null));

        [, $o] = $this->createOrder(1400, self::APPROVED_CARD);
        $chargeId = $o['charges'][0]['id'];

        // chargeback only makes sense on paid charges
        [$status, $c] = $this->api('POST', '/core/v5/charges/'.$chargeId.'/chargeback', null, self::KEY, ['reason' => 'fraud']);
        self::assertSame(200, $status, json_encode($c ?? null));
        self::assertSame('chargedback', $c['status']);

        [, $ob] = $this->api('GET', '/core/v5/orders/'.$o['id']);
        self::assertSame($ob['status'] ?? null, 'paid');

        $rows = $this->deliveries()->findBy(['event' => 'chargeback.received']);
        self::assertGreaterThanOrEqual(1, count($rows));
        self::assertSame($chargeId, $rows[0]->getEntityId());

        // no double dispute
        [$status] = $this->api('POST', '/core/v5/charges/'.$chargeId.'/chargeback');
        self::assertSame(400, $status);
    }

    // ---- helpers ----

    /**
     * @return array{0: int, 1: ?array}
     */
    private function api(string $method, string $uri, ?array $expected = null, ?string $key = self::KEY, ?array $body = null): array
    {
        $headers = [];
        if ($body !== null) {
            $headers['CONTENT_TYPE'] = 'application/json';
        }
        if ($key !== null) {
            $headers['HTTP_AUTHORIZATION'] = 'Basic '.base64_encode($key.':');
        }

        $this->client->request(
            $method,
            $uri,
            [],
            [],
            $headers,
            $body !== null ? json_encode($body, JSON_THROW_ON_ERROR) : null,
        );

        $response = $this->client->getResponse();
        $content = $response->getContent();

        $decoded = null;
        if ($content !== '' && str_contains((string) $response->headers->get('Content-Type'), 'json')) {
            $decoded = json_decode($content, true);
        }
        $this->lastBody = is_array($decoded) ? $decoded : [];

        return [$response->getStatusCode(), $decoded];
    }

    /**
     * @return array{0: int, 1: ?array}
     */
    private function createOrder(int $amount, ?string $cardNumber = null, ?int $expYear = null, ?string $cvvOverride = null, bool $pix = false, ?string $useTokenId = null, ?string $key = self::KEY): array
    {
        $payment = $pix
            ? ['payment_method' => 'pix', 'pix' => ['expires_in' => 600]]
            : ['payment_method' => 'credit_card', 'credit_card' => $useTokenId !== null
                ? ['card_token' => $useTokenId]
                : ['card' => ['number' => $cardNumber, 'holder_name' => 'CI MATRIX', 'exp_month' => 12, 'exp_year' => $expYear ?? 2030]]
            ];
        if ($cvvOverride !== null) {
            $payment['credit_card']['card']['cvv'] = $cvvOverride;
        }

        return $this->api('POST', '/core/v5/orders', null, $key, [
            'items' => [['code' => 'ci', 'amount' => $amount, 'quantity' => 1]],
            'customer' => ['name' => 'CI Matrix'],
            'payments' => [$payment],
        ]);
    }

    private function orderBody(int $amount, string $card, ?string $cvv = null, ?int $expYear = null): array
    {
        $cardData = ['number' => $card, 'holder_name' => 'CI MATRIX', 'exp_month' => 12, 'exp_year' => $expYear ?? 2030];
        if ($cvv !== null) {
            $cardData['cvv'] = $cvv;
        }

        return [
            'items' => [['code' => 'ord', 'amount' => $amount]],
            'customer' => ['name' => 'CI Matrix'],
            'payments' => [['payment_method' => 'credit_card', 'credit_card' => ['card' => $cardData]]],
        ];
    }

    private function tokenBody(string $card): array
    {
        return ['type' => 'card', 'card' => ['number' => $card, 'holder_name' => 'CI MATRIX', 'exp_month' => 12, 'exp_year' => 2030]];
    }

    /**
     * @return array
     */
    private function createToken(string $card): array
    {
        [$status, $token] = $this->api('POST', '/core/v5/tokens?appId=pk_local_test', null, null, $this->tokenBody($card));
        self::assertSame(200, $status, json_encode($token ?? null));

        return $token;
    }

    /**
     * @return array{0: int, 1: ?array}
     */
    private function createCustomer(string $name, string $code): array
    {
        return $this->api('POST', '/core/v5/customers', null, self::KEY, [
            'name' => $name,
            'email' => str_replace([' ', '-'], '', strtolower($name)).'@tester.dev',
            'code' => $code,
        ]);
    }

    private function deliveries(): WebhookDeliveryRepository
    {
        return self::getContainer()->get(WebhookDeliveryRepository::class);
    }
}
