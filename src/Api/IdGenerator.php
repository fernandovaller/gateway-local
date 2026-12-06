<?php

declare(strict_types=1);

namespace App\Api;

/**
 * Generates Pagar.me-shaped public ids: <prefix>_<16 base62 chars>.
 * e.g. order_NW0ABG5HQikn3Lv4
 */
final class IdGenerator
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';

    public static function id(string $prefix, int $length = 16): string
    {
        $max = strlen(self::ALPHABET) - 1;
        $chars = '';
        for ($i = 0; $i < $length; $i++) {
            $chars .= self::ALPHABET[random_int(0, $max)];
        }

        return $prefix.'_'.$chars;
    }

    public static function orderId(): string
    {
        return self::id('order');
    }

    public static function chargeId(): string
    {
        return self::id('ch');
    }

    public static function customerId(): string
    {
        return self::id('cus');
    }

    public static function cardId(): string
    {
        return self::id('card');
    }

    public static function transactionId(): string
    {
        return self::id('tran');
    }

    public static function orderItemId(): string
    {
        return self::id('oi');
    }
}
