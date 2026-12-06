<?php

namespace App\Exceptions;

use RuntimeException;

class CpayWebhookException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $statusCode,
    ) {
        parent::__construct($message);
    }

    public static function unauthorized(string $message): self
    {
        return new self($message, 401);
    }

    public static function invalidPayload(string $message): self
    {
        return new self($message, 422);
    }

    public function statusCode(): int
    {
        return $this->statusCode;
    }
}
