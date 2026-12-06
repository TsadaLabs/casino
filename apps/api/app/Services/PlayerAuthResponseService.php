<?php

namespace App\Services;

use App\Http\Resources\WalletResource;
use App\Models\User;
use Illuminate\Http\Request;

class PlayerAuthResponseService
{
    public function __construct(
        private readonly RankService $rankService,
    ) {}

    /**
     * @return array{token:string,user:array<string,mixed>}
     */
    public function issueTokenPayload(User $user, Request $request, string $deviceName = 'player'): array
    {
        $token = $user->createToken($deviceName)->plainTextToken;

        $request->attributes->set('selected_wallet_id', $user->selected_wallet_id);
        $wallets = WalletResource::collection(
            $user->wallets()->with('currency')->orderBy('id')->get(),
        )->resolve($request);

        return [
            'token' => $token,
            'user' => $this->userPayload($user, $wallets),
        ];
    }

    /**
     * @param  array<int, mixed>  $wallets
     * @return array<string, mixed>
     */
    public function userPayload(User $user, array $wallets = []): array
    {
        $rankProgress = $this->rankService->ensureProgress($user);

        $payload = [
            'id' => $user->id,
            'email' => $user->email,
            'phone' => $user->phone,
            'phone_verified_at' => $user->phone_verified_at?->toISOString(),
            'terms_accepted_at' => $user->terms_accepted_at?->toISOString(),
            'username' => $user->username,
            'email_verified_at' => $user->email_verified_at?->toISOString(),
            'role' => $user->role,
            'selected_wallet_id' => $user->selected_wallet_id,
            'rank' => [
                'lifetime_xp' => (int) $rankProgress->lifetime_xp,
                'current_rank' => $rankProgress->rank ? [
                    'id' => $rankProgress->rank->id,
                    'code' => $rankProgress->rank->code,
                    'name' => $rankProgress->rank->name,
                    'threshold_xp' => (int) $rankProgress->rank->threshold_xp,
                    'avatar_path' => $rankProgress->rank->avatar_path,
                ] : null,
                'rank_assigned_at' => $rankProgress->rank_assigned_at?->toISOString(),
            ],
        ];

        if ($wallets !== []) {
            $payload['wallets'] = $wallets;
        }

        return $payload;
    }
}
