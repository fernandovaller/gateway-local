<?php

declare(strict_types=1);

namespace App\Api;

use App\Entity\Card;
use App\Entity\Charge;
use App\Entity\Customer;
use App\Entity\Order;
use App\Entity\OrderItem;
use App\Entity\Transaction;

/**
 * Renders gateway entities as Pagar.me v5 compatible API payloads.
 */
class PayloadBuilder
{
    public const GATEWAY_ID = 'local';

    /**
     * Pagar.me renders timestamps as 2026-12-06T17:23:45.000Z.
     */
    public static function datetime(?\DateTimeImmutable $date): ?string
    {
        if ($date === null) {
            return null;
        }

        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.000\Z');
    }

    public static function customer(Customer $customer): array
    {
        return [
            'id' => $customer->getId(),
            'code' => $customer->getCode(),
            'name' => $customer->getName(),
            'email' => $customer->getEmail(),
            'type' => $customer->getType(),
            'document' => $customer->getDocument(),
            'document_type' => $customer->getDocumentType(),
            'address' => $customer->getAddress(),
            'phones' => $customer->getPhones(),
            'metadata' => $customer->getMetadata(),
            'created_at' => self::datetime($customer->getCreatedAt()),
            'updated_at' => self::datetime($customer->getUpdatedAt()),
        ];
    }

    public static function card(Card $card): array
    {
        return [
            'id' => $card->getId(),
            'brand' => $card->getBrand(),
            'first_six_digits' => $card->getFirstSixDigits(),
            'last_four_digits' => $card->getLastFourDigits(),
            'holder_name' => $card->getHolderName(),
            'holder_document' => $card->getHolderDocument(),
            'exp_month' => $card->getExpMonth(),
            'exp_year' => $card->getExpYear(),
            'label' => $card->getLabel(),
            'status' => $card->getStatus(),
            'type' => 'credit',
            'customer_id' => $card->getCustomer()->getId(),
            'billing_address' => $card->getBillingAddress(),
            'created_at' => self::datetime($card->getCreatedAt()),
        ];
    }

    public static function transaction(Transaction $transaction): array
    {
        $payload = [
            'id' => $transaction->getId(),
            'transaction_type' => $transaction->getTransactionType(),
            'gateway_id' => self::GATEWAY_ID,
            'amount' => $transaction->getAmount(),
            'status' => $transaction->getStatus(),
            'success' => $transaction->isSuccess(),
            'installments' => $transaction->getInstallments(),
            'statement_descriptor' => $transaction->getStatementDescriptor(),
            'operation_type' => $transaction->getOperationType(),
            'acquirer_name' => $transaction->getAcquirerName(),
            'acquirer_tid' => $transaction->getAcquirerTid(),
            'acquirer_nsu' => $transaction->getAcquirerNsu(),
            'acquirer_auth_code' => $transaction->getAcquirerAuthCode(),
            'acquirer_return_code' => $transaction->getAcquirerReturnCode(),
            'acquirer_message' => $transaction->getAcquirerMessage(),
            'gateway_response' => $transaction->getGatewayResponse(),
            'created_at' => self::datetime($transaction->getCreatedAt()),
            'updated_at' => self::datetime($transaction->getUpdatedAt()),
        ];

        if ($transaction->getCard() !== null) {
            $card = $transaction->getCard();
            $payload['card'] = [
                'id' => $card->getId(),
                'first_six_digits' => $card->getFirstSixDigits(),
                'last_four_digits' => $card->getLastFourDigits(),
                'brand' => $card->getBrand(),
                'holder_name' => $card->getHolderName(),
                'exp_month' => $card->getExpMonth(),
                'exp_year' => $card->getExpYear(),
                'status' => $card->getStatus(),
                'type' => 'credit',
            ];
        } else {
            $payload['card'] = null;
        }

        if ($transaction->getTransactionType() === Transaction::TYPE_PIX) {
            $payload['qr_code'] = $transaction->getQrCode();
            $payload['qr_code_url'] = $transaction->getQrCodeUrl();
            $payload['expires_in'] = $transaction->getExpiresIn();
            $payload['additional_information'] = $transaction->getAdditionalInformation();
        }

        if ($transaction->getTransactionType() === Transaction::TYPE_BOLETO) {
            $payload['line'] = $transaction->getLine();
            $payload['url'] = $transaction->getUrl();
            $payload['due_at'] = self::datetime($transaction->getDueAt());
            $payload['instructions'] = $transaction->getInstructions();
        }

        return $payload;
    }

    public static function charge(Charge $charge): array
    {
        return [
            'id' => $charge->getId(),
            'order_id' => $charge->getOrder()->getId(),
            'status' => $charge->getStatus(),
            'amount' => $charge->getAmount(),
            'paid_amount' => $charge->getPaidAmount(),
            'canceled_amount' => $charge->getCanceledAmount(),
            'payment_method' => $charge->getPaymentMethod(),
            'metadata' => $charge->getMetadata(),
            'last_transaction' => $charge->getLastTransaction() !== null
                ? self::transaction($charge->getLastTransaction())
                : null,
            'created_at' => self::datetime($charge->getCreatedAt()),
            'updated_at' => self::datetime($charge->getUpdatedAt()),
        ];
    }

    public static function orderItem(OrderItem $item): array
    {
        return [
            'id' => $item->getId(),
            'code' => $item->getCode(),
            'description' => $item->getDescription(),
            'amount' => $item->getAmount(),
            'quantity' => $item->getQuantity(),
        ];
    }

    public static function order(Order $order): array
    {
        $firstCharge = $order->getCharges()->first();

        return [
            'id' => $order->getId(),
            'code' => $order->getCode(),
            'name' => $order->getName(),
            'gateway_id' => self::GATEWAY_ID,
            'amount' => $order->getAmount(),
            'paid_amount' => $order->getPaidAmount(),
            'status' => $order->getStatus(),
            'currency' => 'BRL',
            'payment_method' => $order->getCharges()->isEmpty()
                ? null
                : ($firstCharge instanceof Charge ? $firstCharge->getPaymentMethod() : null),
            'paid_at' => self::datetime($order->getPaidAt()),
            'closed' => $order->isClosed(),
            'customer_id' => $order->getCustomerId(),
            'customer' => $order->getCustomer() !== null ? self::customer($order->getCustomer()) : null,
            'items' => array_values(array_map(self::orderItem(...), $order->getItems()->toArray())),
            'charges' => array_values(array_map(self::charge(...), $order->getCharges()->toArray())),
            'metadata' => $order->getMetadata(),
            'created_at' => self::datetime($order->getCreatedAt()),
            'updated_at' => self::datetime($order->getUpdatedAt()),
        ];
    }
}
