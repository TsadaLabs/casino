<?php

namespace App\Models;

use App\Notifications\VerifyEmailWithMailer;
use App\Services\EmailProviderService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'email',
        'email_verified_at',
        'phone',
        'username',
        'password',
        'role',
        'selected_wallet_id',
        'country_id',
        'phone_verified_at',
        'terms_accepted_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'terms_accepted_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function hasVerifiedPhone(): bool
    {
        return $this->phone_verified_at !== null;
    }

    public function markPhoneAsVerified(): bool
    {
        return $this->forceFill([
            'phone_verified_at' => $this->freshTimestamp(),
        ])->save();
    }

    public function wallets(): HasMany
    {
        return $this->hasMany(Wallet::class);
    }

    public function selectedWallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class, 'selected_wallet_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function withdrawalRequests(): HasMany
    {
        return $this->hasMany(WithdrawalRequest::class);
    }

    public function depositRequests(): HasMany
    {
        return $this->hasMany(DepositRequest::class);
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function userTags(): HasMany
    {
        return $this->hasMany(UserTag::class);
    }

    public function userBonuses(): HasMany
    {
        return $this->hasMany(UserBonus::class);
    }

    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function rankProgress(): HasOne
    {
        return $this->hasOne(UserRankProgress::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'user_tags')
            ->withPivot([
                'source_type',
                'source_id',
                'rule_execution_id',
                'assigned_at',
                'removed_at',
                'removed_source_type',
                'removed_source_id',
                'removed_rule_execution_id',
            ])
            ->wherePivotNull('removed_at')
            ->withTimestamps();
    }

    public function sendEmailVerificationNotification(): void
    {
        $delivery = app(EmailProviderService::class)->resolveVerificationMailer();
        $mailer = $delivery['mailer'];
        $resendApiKey = $delivery['resend_api_key'];

        if ($mailer === 'resend' && is_string($resendApiKey) && $resendApiKey !== '') {
            config(['services.resend.key' => $resendApiKey]);
        }

        $this->notify(new VerifyEmailWithMailer($mailer));
    }
}
