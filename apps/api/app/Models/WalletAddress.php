<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WalletAddress extends Model
{
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_DISABLED = 'disabled';

    protected $fillable = [
        'wallet_id',
        'provider_id',
        'provider_currency_route_id',
        'address',
        'tag',
        'memo',
        'reference',
        'status',
        'is_default',
        'expires_at',
        'last_used_at',
        'meta',
    ];

    protected function casts(): array
    {
        return [
            'wallet_id' => 'int',
            'provider_id' => 'int',
            'provider_currency_route_id' => 'int',
            'is_default' => 'bool',
            'expires_at' => 'datetime',
            'last_used_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public static function statuses(): array
    {
        return [
            self::STATUS_ACTIVE,
            self::STATUS_EXPIRED,
            self::STATUS_DISABLED,
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    public function providerCurrencyRoute(): BelongsTo
    {
        return $this->belongsTo(ProviderCurrencyRoute::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
