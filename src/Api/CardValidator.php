<?php

declare(strict_types=1);

namespace App\Api;

/**
 * Structural card validation (Luhn, expiry) that must pass before the
 * simulator decides — mirrors the real gateway 400 behavior.
 */
final class CardValidator
{
    public static function normalize(string $number): string
    {
        return preg_replace('/\D+/', '', $number) ?? '';
    }

    public static function luhn(string $digits): bool
    {
        $sum = 0;
        $len = strlen($digits);
        for ($i = 0; $i < $len; $i++) {
            $digit = (int) $digits[$len - 1 - $i];
            if ($i % 2 === 1) {
                $digit *= 2;
                if ($digit > 9) {
                    $digit -= 9;
                }
            }
            $sum += $digit;
        }

        return $sum % 10 === 0;
    }

    /**
     * @return array{month: int, year: int}
     */
    public static function expiry(int $month, int $year): array
    {
        if ($year < 100) {
            $year += 2000;
        }

        return ['month' => $month, 'year' => $year];
    }

    public static function isExpired(int $month, int $year): bool
    {
        ['month' => $m, 'year' => $y] = self::expiry($month, $year);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

        return $y < (int) $now->format('Y')
            || ($y === (int) $now->format('Y') && $m < (int) $now->format('n'));
    }
}
