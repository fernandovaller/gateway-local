<?php

declare(strict_types=1);

namespace App\Webhooks;

/**
 * Pagar.me style webhook signing: HMAC-SHA256 over "<timestamp>.<payload>".
 *
 * Header: Pagar.me-Signature: t=<unix_ts>,hmac=<hex>
 */
final class Signature
{
    public const HEADER = 'Pagar.me-Signature';

    public static function sign(string $payload, string $secret, ?\DateTimeImmutable $now = null): string
    {
        $timestamp = ($now ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->getTimestamp();

        return \sprintf('t=%d,hmac=%s', $timestamp, self::hmac($timestamp, $payload, $secret));
    }

    /**
     * Verification helper — copy to the project that receives these hooks.
     */
    public static function verify(string $header, string $payload, string $secret, int $toleranceSeconds = 300): bool
    {
        if (!preg_match('/t=(\d+)\s*,\s*hmac=([a-f0-9]{64})/i', $header, $m)) {
            return false;
        }

        $timestamp = (int) $m[1];
        $expected = self::hmac($timestamp, $payload, $secret);
        if (!hash_equals($expected, strtolower($m[2]))) {
            return false;
        }

        return abs(time() - $timestamp) <= $toleranceSeconds;
    }

    private static function hmac(int $timestamp, string $payload, string $secret): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
    }
}
