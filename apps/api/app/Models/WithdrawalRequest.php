<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WithdrawalRequest extends Model
{
    use HasFactory;

    public const STATUS_PENDING_APPROVAL = 'pending_approval';

    public const STATUS_APPROVED_AUTO = 'approved_auto';

    public const STATUS_APPROVED_MANUAL = 'approved_manual';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'user_id',
        'wallet_id',
        'currency_id',
        'provider_id',
        'provider_currency_route_id',
        'transaction_id',
        'payment_id',
        'status',
        'amount_minor',
        'idempotency_key',
        'requires_manual_approval',
        'requested_to',
        'requested_comment',
        'approved_by',
        'approved_at',
        'rejected_by',
        'rejected_at',
        'rejection_reason',
        'processed_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'int',
            'wallet_id' => 'int',
            'currency_id' => 'int',
            'provider_id' => 'int',
            'provider_currency_route_id' => 'int',
            'transaction_id' => 'int',
            'payment_id' => 'int',
            'amount_minor' => 'int',
            'requires_manual_approval' => 'bool',
            'approved_by' => 'int',
            'approved_at' => 'datetime',
            'rejected_by' => 'int',
            'rejected_at' => 'datetime',
            'processed_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function providerCurrencyRoute(): BelongsTo
    {
        return $this->belongsTo(ProviderCurrencyRoute::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function approvedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function rejectedByAdmin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }
}
