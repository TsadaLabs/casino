<?php

namespace App\Models;

use App\Support\Bonus\BonusStatus;
use App\Support\Bonus\BonusPolicy;
use App\Support\Bonus\BonusType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Bonus extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'description',
        'type',
        'status',
        'currency_id',
        'amount_minor',
        'percentage',
        'max_bonus_amount_minor',
        'min_deposit_amount_minor',
        'wagering_multiplier',
        'validity_hours',
        'wallet_mode',
        'bonus_mode',
        'win_mode',
        'completion_mode',
        'is_claimable',
        'bonus_config_json',
    ];

    protected function casts(): array
    {
        return [
            'currency_id' => 'int',
            'amount_minor' => 'int',
            'percentage' => 'decimal:2',
            'max_bonus_amount_minor' => 'int',
            'min_deposit_amount_minor' => 'int',
            'wagering_multiplier' => 'decimal:2',
            'validity_hours' => 'int',
            'is_claimable' => 'bool',
            'bonus_config_json' => 'array',
        ];
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function userBonuses(): HasMany
    {
        return $this->hasMany(UserBonus::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', BonusStatus::ACTIVE);
    }

    public function isActive(): bool
    {
        return $this->status === BonusStatus::ACTIVE;
    }

    public function isDepositBased(): bool
    {
        return $this->type === BonusType::DEPOSIT;
    }

    public function isFreeSpins(): bool
    {
        return $this->type === BonusType::FREE_SPINS;
    }

    public function hasWagering(): bool
    {
        return $this->wagering_multiplier !== null && (float) $this->wagering_multiplier > 0;
    }

    public function usesBonusFirstWalletMode(): bool
    {
        return $this->wallet_mode === BonusPolicy::WALLET_MODE_BONUS_FIRST;
    }

    public function locksWinsToBonus(): bool
    {
        return $this->win_mode === BonusPolicy::WIN_MODE_LOCK_TO_BONUS;
    }
}
