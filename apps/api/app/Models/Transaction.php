<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Transaction extends Model
{
    use HasFactory;

    public const SCOPE_CASH = 'cash';

    public const SCOPE_GAME = 'game';

    public const SCOPE_BONUS = 'bonus';

    public const SCOPE_ADJUSTMENT = 'adjustment';

    public const TYPE_DEPOSIT = 'deposit';

    public const TYPE_WITHDRAWAL = 'withdrawal';

    public const TYPE_BONUS_ISSUE = 'bonus_issue';

    public const TYPE_BONUS_RELEASE = 'bonus_release';

    public const TYPE_BONUS_FORFEIT = 'bonus_forfeit';

    public const TYPE_BONUS_EXPIRE = 'bonus_expire';

    public const STATUS_PENDING = 'pending';

    public const STATUS_CONFIRMED = 'confirmed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'user_id',
        'wallet_id',
        'currency_id',
        'transaction_scope',
        'type',
        'status',
        'amount',
        'idempotency_key',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'int',
            'wallet_id' => 'int',
            'currency_id' => 'int',
            'amount' => 'int',
            'transaction_scope' => 'string',
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function ledgerEntry(): HasOne
    {
        return $this->hasOne(LedgerEntry::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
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
