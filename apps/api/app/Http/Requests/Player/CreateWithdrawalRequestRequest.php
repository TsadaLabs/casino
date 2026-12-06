<?php

namespace App\Http\Requests\Player;

use App\Models\ProviderCurrencyRoute;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreateWithdrawalRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->role === 'player';
    }

    public function rules(): array
    {
        $userId = (int) ($this->user()?->id ?? 0);

        return [
            'amount' => ['required'],
            'wallet_id' => [
                'required',
                'integer',
                Rule::exists('wallets', 'id')->where(
                    fn (Builder $query): Builder => $query
                        ->where('user_id', $userId)
                        ->where('type', Wallet::TYPE_FUNDS)
                ),
            ],
            'currency_id' => ['prohibited'],
            'wallet_type' => ['prohibited'],
            'idempotency_key' => ['required', 'string', 'max:128'],
            'meta' => ['required', 'array'],
            'meta.provider' => ['sometimes', 'string', 'max:64'],
            'meta.provider_currency_route_id' => [
                'required',
                'integer',
                Rule::exists('provider_currency_routes', 'id')->where(
                    fn (Builder $query): Builder => $query
                        ->where('is_active', true)
                        ->whereIn('direction', [
                            ProviderCurrencyRoute::DIRECTION_WITHDRAW,
                            ProviderCurrencyRoute::DIRECTION_BOTH,
                        ])
                ),
            ],
            'meta.to' => ['nullable', 'string', 'max:255'],
            'meta.comment' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
