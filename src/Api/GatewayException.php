<?php

declare(strict_types=1);

namespace App\Api;

/**
 * API-level error carrying a Pagar.me style JSON payload
 * ({message, errors}) rendered by GatewayExceptionSubscriber.
 */
class GatewayException extends \RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $status = 400,
        private readonly array $errors = [],
    ) {
        parent::__construct($message);
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getErrors(): array
    {
        return $this->errors;
    }
}
