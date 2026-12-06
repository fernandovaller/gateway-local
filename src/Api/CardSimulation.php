<?php

declare(strict_types=1);

namespace App\Api;

/**
 * Deterministic card decision engine, Stripe test-cards style.
 *
 * The number must already be validated (digits, length, Luhn, expiry).
 */
final class CardSimulation
{
    public const APPROVED = 'approved';
    public const DECLINED = 'declined';
    public const ANTIFRAUD_REPROVED = 'antifraud_reproved';
    public const ANTIFRAUD_FAILED = 'antifraud_failed';

    public readonly bool $approved;

    public function __construct(
        public readonly string $status,
        public readonly string $acquirerReturnCode,
        public readonly string $message,
    ) {
        $this->approved = $status === self::APPROVED;
    }

    public function gatewayCode(): string
    {
        return $this->approved ? '0000' : $this->status;
    }
}
