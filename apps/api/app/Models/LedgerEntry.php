<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LedgerEntry extends Model
{
    use HasFactory;

    public const DIRECTION_CREDIT = 'credit';

    public const DIRECTION_DEBIT = 'debit';

    protected $fillable = [
        'wallet_id',
        'transaction_id',
        'user_bonus_id',
        'direction',
        'entry_type',
        'reference_type',
        'reference_id',
        'amount_minor',
        'balance_before_minor',
        'balance_after_minor',
        'currency_id',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'wallet_id' => 'int',
            'transaction_id' => 'int',
            'user_bonus_id' => 'int',
            'reference_id' => 'int',
            'amount_minor' => 'int',
            'balance_before_minor' => 'int',
            'balance_after_minor' => 'int',
            'currency_id' => 'int',
            'meta' => 'array',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function userBonus(): BelongsTo
    {
        return $this->belongsTo(UserBonus::class);
    }
}
