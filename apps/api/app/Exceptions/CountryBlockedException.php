<?php

namespace App\Exceptions;

use RuntimeException;

class CountryBlockedException extends RuntimeException
{
    public function __construct(
        private readonly string $incidentId,
        private readonly string $countryCode,
        string $message = 'Service is unavailable in your country.',
    ) {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return 'country_blocked';
    }

    public function httpStatus(): int
    {
        return 451;
    }

    public function userMessage(): string
    {
        return $this->getMessage();
    }

    public function incidentId(): string
    {
        return $this->incidentId;
    }

    public function countryCode(): string
    {
        return $this->countryCode;
    }
}