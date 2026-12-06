<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wallet extends Model
{
    use HasFactory;

    public const TYPE_REAL_AVAILABLE = 'real_available';

    public const TYPE_REAL_LOCKED = 'real_locked';

    public const TYPE_BONUS_AVAILABLE = 'bonus_available';

    public const TYPE_BONUS_LOCKED = 'bonus_locked';

    public const TYPE_FUNDS = 'funds';

    public const TYPE_BONUS = 'bonus';

    /** @return list<string> */
    public static function realAvailableAliases(): array
    {
        return [
            self::TYPE_REAL_AVAILABLE,
            self::TYPE_FUNDS,
        ];
    }

    /** @return list<string> */
    public static function bonusAvailableAliases(): array
    {
        return [
            self::TYPE_BONUS_AVAILABLE,
            self::TYPE_BONUS,
        ];
    }

    protected $fillable = [
        'user_id',
        'currency_id',
        'type',
        'balance_minor',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'int',
            'currency_id' => 'int',
            'balance_minor' => 'int',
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

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }

    public function walletAddresses(): HasMany
    {
        return $this->hasMany(WalletAddress::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
