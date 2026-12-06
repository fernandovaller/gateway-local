<?php

declare(strict_types=1);

namespace App\Api;

/**
 * Deterministic card decision engine, Stripe test-cards style:
 *
 * - ...0002 -> approved
 * - ...9995 -> declined (insufficient funds)
 * - ...0010 -> antifraud reproved
 * - cvv 100 -> antifraud failed
 * - anything else valid -> approved
 */
final class CardSimulator
{
    public const TEST_CARD_APPROVED = '0002';
    public const TEST_CARD_INSUFFICIENT_FUNDS = '9995';
    public const TEST_CARD_ANTIFRAUD_REPROVED = '0010';
    public const TEST_CVV_ANTIFRAUD = '100';

    public function evaluate(string $digits, ?string $cvv): CardSimulation
    {
        $lastFour = substr($digits, -4);

        if ($cvv === self::TEST_CVV_ANTIFRAUD) {
            return new CardSimulation(
                CardSimulation::ANTIFRAUD_FAILED,
                'antifraud_failed',
                'Antifraud check failed',
            );
        }

        return match ($lastFour) {
            self::TEST_CARD_APPROVED => new CardSimulation(
                CardSimulation::APPROVED,
                '0000',
                'Approved',
            ),
            self::TEST_CARD_INSUFFICIENT_FUNDS => new CardSimulation(
                CardSimulation::DECLINED,
                '1010',
                'Insufficient funds',
            ),
            self::TEST_CARD_ANTIFRAUD_REPROVED => new CardSimulation(
                CardSimulation::ANTIFRAUD_REPROVED,
                'antifraud_reproved',
                'Antifraud reproved this transaction',
            ),
            default => new CardSimulation(
                CardSimulation::APPROVED,
                '0000',
                'Approved',
            ),
        };
    }
}
