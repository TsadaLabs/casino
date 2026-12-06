<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProviderCurrencyRoute extends Model
{
    use HasFactory;

    public const DIRECTION_DEPOSIT = 'deposit';

    public const DIRECTION_WITHDRAW = 'withdraw';

    public const DIRECTION_BOTH = 'both';

    protected $fillable = [
        'provider_id',
        'currency_id',
        'provider_currency_code',
        'cpay_currency_id',
        'network_code',
        'network_label',
        'direction',
        'is_active',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'provider_id' => 'int',
            'currency_id' => 'int',
            'is_active' => 'bool',
            'meta' => 'array',
        ];
    }

    public static function directions(): array
    {
        return [
            self::DIRECTION_DEPOSIT,
            self::DIRECTION_WITHDRAW,
            self::DIRECTION_BOTH,
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class);
    }

    public function cpayCurrency(): BelongsTo
    {
        return $this->belongsTo(CpayCurrency::class, 'cpay_currency_id', 'cpay_currency_id');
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
