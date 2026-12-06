<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserBonusResource;
use App\Models\UserBonus;
use App\Services\UserBonusService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use RuntimeException;

class PlayerBonusController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $bonuses = UserBonus::query()
            ->where('user_id', $request->user()->id)
            ->with([
                'bonus:id,code,name,type',
                'currency:id,code,name,symbol',
            ])
            ->orderByDesc('id')
            ->get();

        return UserBonusResource::collection($bonuses);
    }

    public function cancel(Request $request, UserBonus $userBonus, UserBonusService $userBonusService): JsonResponse
    {
        if ((int) $userBonus->user_id !== (int) $request->user()->id) {
            abort(404);
        }

        try {
            $userBonusService->cancelBonus($userBonus, 'player_cancelled', [
                'meta' => [
                    'source' => 'player_bonus_controller',
                ],
            ]);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'error_code' => 'user_bonus.cancel_failed',
            ], 422);
        }

        $userBonus->refresh()->load([
            'bonus:id,code,name,type',
            'currency:id,code,name,symbol',
        ]);

        return response()->json([
            'message' => 'Bonus cancelled.',
            'data' => (new UserBonusResource($userBonus))->resolve(),
        ]);
    }
}
