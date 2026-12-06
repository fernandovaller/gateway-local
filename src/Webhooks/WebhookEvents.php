<?php

declare(strict_types=1);

namespace App\Webhooks;

/**
 * Webhook event names supported by the gateway, matching Pagar.me v5.
 */
final class WebhookEvents
{
    public const ORDER_CREATED = 'order.created';
    public const ORDER_PAID = 'order.paid';
    public const ORDER_PAYMENT_FAILED = 'order.payment_failed';
    public const ORDER_CANCELED = 'order.canceled';
    public const ORDER_CLOSED = 'order.closed';

    public const CHARGE_CREATED = 'charge.created';
    public const CHARGE_PENDING = 'charge.pending';
    public const CHARGE_PAID = 'charge.paid';
    public const CHARGE_PAYMENT_FAILED = 'charge.payment_failed';
    public const CHARGE_UPDATED = 'charge.updated';
    public const CHARGE_CANCELED = 'charge.canceled';
    public const CHARGE_REFUNDED = 'charge.refunded';
    public const CHARGE_PROCESSING = 'charge.processing';
    public const CHARGEBACK_RECEIVED = 'chargeback.received';

    public const ALL = [
        self::ORDER_CREATED,
        self::ORDER_PAID,
        self::ORDER_PAYMENT_FAILED,
        self::ORDER_CANCELED,
        self::ORDER_CLOSED,
        self::CHARGE_CREATED,
        self::CHARGE_PENDING,
        self::CHARGE_PAID,
        self::CHARGE_PAYMENT_FAILED,
        self::CHARGE_UPDATED,
        self::CHARGE_CANCELED,
        self::CHARGE_REFUNDED,
        self::CHARGE_PROCESSING,
        self::CHARGEBACK_RECEIVED,
    ];
}
