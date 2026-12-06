<?php

namespace App\Exceptions;

use RuntimeException;

class LedgerOperationException extends RuntimeException
{
    public const INSUFFICIENT_FUNDS = 'INSUFFICIENT_FUNDS';

    public const CURRENCY_MISMATCH = 'CURRENCY_MISMATCH';

    public const WALLET_NOT_FOUND = 'WALLET_NOT_FOUND';

    public const INVALID_DIRECTION = 'INVALID_DIRECTION';

    private function __construct(
        private readonly string $errorCode,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function insufficientFunds(): self
    {
        return new self(self::INSUFFICIENT_FUNDS, 'Insufficient funds.');
    }

    public static function currencyMismatch(): self
    {
        return new self(self::CURRENCY_MISMATCH, 'Currency mismatch.');
    }

    public static function walletNotFound(): self
    {
        return new self(self::WALLET_NOT_FOUND, 'Wallet not found.');
    }

    public static function invalidDirection(): self
    {
        return new self(self::INVALID_DIRECTION, 'Invalid ledger direction.');
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
