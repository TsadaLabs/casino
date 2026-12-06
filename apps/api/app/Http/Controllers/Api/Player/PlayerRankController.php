<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Controller;
use App\Http\Resources\CasinoRankResource;
use App\Services\RankService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlayerRankController extends Controller
{
    public function show(Request $request, RankService $rankService): JsonResponse
    {
        $payload = $rankService->progressPayload($request->user());
        $progress = $payload['progress'];
        $nextRank = $payload['next_rank'];
        $currentThreshold = (int) ($progress->rank?->threshold_xp ?? 0);
        $nextThreshold = $nextRank !== null ? (int) $nextRank->threshold_xp : null;
        $xpIntoRank = max(0, (int) $progress->lifetime_xp - $currentThreshold);
        $xpToNext = $nextThreshold !== null
            ? max(0, $nextThreshold - (int) $progress->lifetime_xp)
            : null;

        return response()->json([
            'data' => [
                'lifetime_xp' => (int) $progress->lifetime_xp,
                'rank_assigned_at' => $progress->rank_assigned_at?->toISOString(),
                'current_rank' => $progress->rank ? (new CasinoRankResource($progress->rank))->resolve($request) : null,
                'next_rank' => $nextRank ? (new CasinoRankResource($nextRank))->resolve($request) : null,
                'xp_into_rank' => $xpIntoRank,
                'xp_to_next_rank' => $xpToNext,
                'rank_span_xp' => $nextThreshold !== null ? max(0, $nextThreshold - $currentThreshold) : null,
                'ranks' => CasinoRankResource::collection($payload['ranks'])->resolve($request),
            ],
        ]);
    }
}
