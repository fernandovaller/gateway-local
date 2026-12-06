<?php

declare(strict_types=1);

namespace App\Api;

/**
 * Builds a structurally realistic (but non-payable) Pix EMV BR Code payload.
 * CRC16-CCITT is computed for real, so QR readers parse it without errors —
 * the merchant data is just a local placeholder.
 */
final class PixQrCode
{
    public const MERCHANT_NAME = 'GATEWAY LOCAL';
    public const MERCHANT_CITY = 'LOCALHOST';
    private const PIX_KEY = 'gateway.local.simulator';

    public static function txid(string $rawId): string
    {
        $cleaned = preg_replace('/[^A-Za-z0-9]/', '', $rawId) ?? '';
        $txid = substr($cleaned, 0, 25);

        return $txid !== '' ? $txid : 'GATEWAYLOCAL';
    }

    public static function payload(string $txid, int $amountCents): string
    {
        $key = self::PIX_KEY;
        $merchantAccount = '0014BR.GOV.BCB.PIX'.self::field('01', $key);

        $body = self::field('00', '01')
            .self::field('26', $merchantAccount)
            .self::field('52', '0000')
            .self::field('53', '986')
            .self::field('54', number_format($amountCents / 100, 2, '.', ''))
            .self::field('58', 'BR')
            .self::field('59', self::MERCHANT_NAME)
            .self::field('60', self::MERCHANT_CITY)
            .self::field('62', self::field('05', self::txid($txid)));

        $withCrcTag = $body.'6304';

        return $withCrcTag.self::crc16($withCrcTag);
    }

    private static function field(string $id, string $value): string
    {
        return $id.sprintf('%02d', strlen($value)).$value;
    }

    /**
     * CRC16/CCITT-FALSE (poly 0x1021, init 0xFFFF), as required by BR Codes.
     */
    public static function crc16(string $payload): string
    {
        $crc = 0xFFFF;
        foreach (str_split($payload) as $letter) {
            $crc ^= ord($letter) << 8;
            for ($i = 0; $i < 8; $i++) {
                $crc = ($crc & 0x8000) ? (($crc << 1) ^ 0x1021) : ($crc << 1);
                $crc &= 0xFFFF;
            }
        }

        return sprintf('%04X', $crc);
    }
}
