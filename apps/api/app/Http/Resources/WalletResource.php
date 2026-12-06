<?php

namespace App\Http\Resources;

use App\Models\Wallet;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Wallet */
class WalletResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $selectedWalletId = optional($request->user())->selected_wallet_id
            ?? $request->attributes->get('selected_wallet_id');

        return [
            'id' => $this->id,
            'currency_id' => $this->currency_id,
            'type' => $this->type ?: Wallet::TYPE_FUNDS,
            'balance_minor' => (int) ($this->balance_minor ?? 0),
            'is_selected' => $selectedWalletId ? (int) $selectedWalletId === (int) $this->id : false,
            'currency' => new CurrencyResource($this->whenLoaded('currency')),
        ];
    }
}
