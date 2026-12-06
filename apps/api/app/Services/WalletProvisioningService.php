<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class WalletProvisioningService
{
    public function provisionForUser(User $user): void
    {
        if ($user->role !== 'player') {
            return;
        }

        $currencyIds = Currency::query()
            ->where('is_enabled', true)
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('id')
            ->all();

        if ($currencyIds === []) {
            return;
        }

        $now = Carbon::now();

        $rows = array_map(static fn (int $currencyId): array => [
            'user_id' => $user->id,
            'currency_id' => $currencyId,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ], $currencyIds);

        DB::table('wallets')->insertOrIgnore($rows);

        $this->ensureSelectedWalletForUser($user, $currencyIds[0] ?? null);
    }

    public function provisionForCurrency(Currency $currency): void
    {
        if (!$currency->is_enabled) {
            return;
        }

        $playerIds = User::query()
            ->where('role', 'player')
            ->pluck('id')
            ->all();

        if ($playerIds === []) {
            return;
        }

        $now = Carbon::now();

        $rows = array_map(static fn (int $userId): array => [
            'user_id' => $userId,
            'currency_id' => $currency->id,
            'type' => Wallet::TYPE_FUNDS,
            'balance_minor' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ], $playerIds);

        DB::table('wallets')->insertOrIgnore($rows);

        User::query()
            ->whereIn('id', $playerIds)
            ->whereNull('selected_wallet_id')
            ->each(function (User $player) use ($currency): void {
                $this->ensureSelectedWalletForUser($player, $currency->id);
            });
    }

    private function ensureSelectedWalletForUser(User $user, ?int $preferredCurrencyId = null): void
    {
        if ($user->selected_wallet_id) {
            return;
        }

        $walletQuery = Wallet::query()
            ->where('user_id', $user->id)
            ->where('type', Wallet::TYPE_FUNDS)
            ->orderBy('id');

        if ($preferredCurrencyId) {
            $walletQuery->where('currency_id', $preferredCurrencyId);
        }

        $wallet = $walletQuery->first()
            ?? Wallet::query()
                ->where('user_id', $user->id)
                ->where('type', Wallet::TYPE_FUNDS)
                ->orderBy('id')
                ->first();

        if (!$wallet) {
            return;
        }

        $user->update([
            'selected_wallet_id' => $wallet->id,
        ]);
    }
}
