<?php

namespace App\Exceptions;

use RuntimeException;

class BinanceApiException extends RuntimeException
{
    public function __construct(
        string $message,
        private readonly string $errorCode,
        private readonly string $incidentId,
    ) {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function incidentId(): string
    {
        return $this->incidentId;
    }
}
