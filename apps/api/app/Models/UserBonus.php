<?php

namespace App\Models;

use App\Support\Bonus\UserBonusStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UserBonus extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'bonus_id',
        'currency_id',
        'status',
        'is_claimable',
        'source_type',
        'source_id',
        'bonus_amount_minor',
        'bonus_balance_minor',
        'locked_winnings_minor',
        'wagering_multiplier',
        'wagering_required_minor',
        'wagering_completed_minor',
        'activated_at',
        'expires_at',
        'completed_at',
        'cancelled_at',
        'cancel_reason',
        'snapshot_json',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'int',
            'bonus_id' => 'int',
            'currency_id' => 'int',
            'is_claimable' => 'bool',
            'source_id' => 'int',
            'bonus_amount_minor' => 'int',
            'bonus_balance_minor' => 'int',
            'locked_winnings_minor' => 'int',
            'wagering_multiplier' => 'decimal:2',
            'wagering_required_minor' => 'int',
            'wagering_completed_minor' => 'int',
            'activated_at' => 'datetime',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'snapshot_json' => 'array',
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function bonus(): BelongsTo
    {
        return $this->belongsTo(Bonus::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    public function isActive(): bool
    {
        return $this->status === UserBonusStatus::ACTIVE;
    }

    public function isTerminal(): bool
    {
        return UserBonusStatus::isTerminal($this->status);
    }
}
