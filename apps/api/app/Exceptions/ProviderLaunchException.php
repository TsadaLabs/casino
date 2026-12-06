<?php

namespace App\Exceptions;

use RuntimeException;

class ProviderLaunchException extends RuntimeException
{
    public function __construct(
        private readonly string $errorCode,
        private readonly int $httpStatus,
        private readonly string $userMessage,
        private readonly string $logLevel = 'error',
        string $message = 'Provider launch failed.',
        int $code = 0,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function httpStatus(): int
    {
        return $this->httpStatus;
    }

    public function userMessage(): string
    {
        return $this->userMessage;
    }

    public function logLevel(): string
    {
        return $this->logLevel;
    }
}
