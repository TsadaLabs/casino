<?php

namespace App\Exceptions;

use RuntimeException;

class SlotegratorWebhookException extends RuntimeException
{
    public const INTERNAL_ERROR = 'INTERNAL_ERROR';

    public const INSUFFICIENT_FUNDS = 'INSUFFICIENT_FUNDS';

    private function __construct(
        private readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function internal(string $message = ''): self
    {
        return new self(self::INTERNAL_ERROR, $message);
    }

    public static function insufficientFunds(string $message = 'Not enough money to continue playing'): self
    {
        return new self(self::INSUFFICIENT_FUNDS, $message);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
