<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Controller;
use App\Http\Resources\WalletResource;
use App\Models\Wallet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class PlayerWalletController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $wallets = $request->user()
            ->wallets()
            ->with('currency')
            ->orderBy('id')
            ->get();

        return WalletResource::collection($wallets);
    }

    public function select(Request $request, Wallet $wallet): JsonResponse
    {
        if ((int) $wallet->user_id !== (int) $request->user()->id) {
            abort(403);
        }

        if ($wallet->type !== Wallet::TYPE_FUNDS) {
            throw ValidationException::withMessages([
                'wallet' => ['Only funds wallets can be selected.'],
            ]);
        }

        $request->user()->update([
            'selected_wallet_id' => $wallet->id,
        ]);

        return response()->json([
            'data' => new WalletResource($wallet->load('currency')),
        ]);
    }
}
