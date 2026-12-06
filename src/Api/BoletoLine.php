<?php

declare(strict_types=1);

namespace App\Api;

/**
 * Generates a plausible (fake) 47-digit boleto digitable line in the
 * canonical grouping: AAAAA.BBBBB CCCCC.DDDDDD EEEEE.FFFFFF G HHHHHHHHHHHHHH.
 */
final class BoletoLine
{
    private const BANKS = ['001', '033', '237', '341', '745', '104'];

    public static function validBank(?string $bank): ?string
    {
        if ($bank === null || $bank === '') {
            return self::BANKS[0];
        }

        return in_array($bank, self::BANKS, true) ? $bank : null;
    }

    public static function digitableLine(string $bank): string
    {
        $digits = $bank.'1'.self::randomDigits(43);

        return sprintf(
            '%s.%s %s.%s %s.%s %s %s',
            substr($digits, 0, 5),
            substr($digits, 5, 5),
            substr($digits, 10, 5),
            substr($digits, 15, 6),
            substr($digits, 21, 5),
            substr($digits, 26, 6),
            substr($digits, 32, 1),
            substr($digits, 33, 14),
        );
    }

    private static function randomDigits(int $length): string
    {
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= (string) random_int(0, 9);
        }

        return $out;
    }
}
