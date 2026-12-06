<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Payment extends Model
{
    use HasFactory;

    public const TYPE_DEPOSIT = 'deposit';

    public const TYPE_WITHDRAWAL = 'withdrawal';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'provider_id',
        'wallet_id',
        'user_id',
        'currency_id',
        'wallet_address_id',
        'provider_currency_route_id',
        'type',
        'status',
        'amount',
        'amount_minor',
        'provider_payment_id',
        'provider_transaction_id',
        'idempotency_key',
        'requested_network_code',
        'tx_hash',
        'from_address',
        'to_address',
        'confirmed_at',
        'failed_at',
        'request_payload',
        'response_payload',
        'callback_payload',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'provider_id' => 'int',
            'wallet_id' => 'int',
            'user_id' => 'int',
            'currency_id' => 'int',
            'wallet_address_id' => 'int',
            'provider_currency_route_id' => 'int',
            'amount_minor' => 'int',
            'confirmed_at' => 'datetime',
            'failed_at' => 'datetime',
            'request_payload' => 'array',
            'response_payload' => 'array',
            'callback_payload' => 'array',
            'meta' => 'array',
        ];
    }

    public static function types(): array
    {
        return [
            self::TYPE_DEPOSIT,
            self::TYPE_WITHDRAWAL,
        ];
    }

    public static function statuses(): array
    {
        return [
            self::STATUS_PENDING,
            self::STATUS_PROCESSING,
            self::STATUS_CONFIRMED,
            self::STATUS_FAILED,
            self::STATUS_CANCELLED,
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function walletAddress(): BelongsTo
    {
        return $this->belongsTo(WalletAddress::class);
    }

    public function providerCurrencyRoute(): BelongsTo
    {
        return $this->belongsTo(ProviderCurrencyRoute::class);
    }

    public function withdrawalRequest(): HasOne
    {
        return $this->hasOne(WithdrawalRequest::class);
    }

    public function depositRequest(): HasOne
    {
        return $this->hasOne(DepositRequest::class);
    }
}
