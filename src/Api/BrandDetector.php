<?php

declare(strict_types=1);

namespace App\Api;

/**
 * BIN-based brand detection, simplified for a local simulator.
 */
final class BrandDetector
{
    public static function detect(string $digits): ?string
    {
        $firstDigit = substr($digits, 0, 1);
        $firstTwo = (int) substr($digits, 0, 2);
        $firstFour = (int) substr($digits, 0, 4);

        if (str_starts_with($digits, '4')) {
            return 'visa';
        }

        if (($firstTwo >= 51 && $firstTwo <= 55) || ($firstFour >= 2221 && $firstFour <= 2720)) {
            return 'master';
        }

        if ($firstTwo === 34 || $firstTwo === 37) {
            return 'amex';
        }

        if ($firstDigit === '3') {
            if (in_array($firstTwo, [30, 36, 38], true)) {
                return 'diners';
            }

            return 'jcb';
        }

        if (str_starts_with($digits, '65')) {
            return 'discover';
        }

        if ($firstDigit === '6') {
            return 'elo';
        }

        return null;
    }
}
