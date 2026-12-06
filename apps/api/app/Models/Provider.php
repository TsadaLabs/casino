<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Provider extends Model
{
    use HasFactory;

    public const TYPE_GAME = 'game';

    public const TYPE_PAYMENT = 'payment';

    public const TYPE_KYC = 'kyc';

    public const TYPE_EMAIL = 'email';

    public const TYPE_TRACKING = 'tracking';

    public const TYPE_AUTH = 'auth';

    public const TYPE_CATALOG = 'catalog';

    protected $fillable = [
        'name',
        'display_name',
        'deposit_description',
        'withdrawal_description',
        'display_icon',
        'sort_order',
        'slug',
        'type',
        'is_active',
        'config',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'bool',
            'sort_order' => 'integer',
            'config' => 'array',
        ];
    }

    public static function types(): array
    {
        return [
            self::TYPE_GAME,
            self::TYPE_PAYMENT,
            self::TYPE_KYC,
            self::TYPE_EMAIL,
            self::TYPE_TRACKING,
            self::TYPE_AUTH,
            self::TYPE_CATALOG,
        ];
    }

    public function games(): HasMany
    {
        return $this->hasMany(Game::class);
    }

    public function providerCurrencyRoutes(): HasMany
    {
        return $this->hasMany(ProviderCurrencyRoute::class);
    }

    public function walletAddresses(): HasMany
    {
        return $this->hasMany(WalletAddress::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function credentials(): HasMany
    {
        return $this->hasMany(ProviderCredential::class);
    }

    public function catalogSyncRuns(): HasMany
    {
        return $this->hasMany(CatalogSyncRun::class);
    }
}
