<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminBetResource;
use App\Http\Resources\SlotegratorBetTransactionResource;
use App\Models\Bet;
use App\Models\SlotegratorTransaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class AdminBetController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'player_id' => ['nullable', 'integer', 'exists:users,id'],
            'currency_id' => ['nullable', 'integer', 'exists:currencies,id'],
            'game_id' => ['nullable', 'integer', 'exists:games,id'],
            'session_id' => ['nullable', 'integer', 'exists:game_sessions,id'],
            'status' => ['nullable', 'string', Rule::in([
                Bet::STATUS_OPEN,
                Bet::STATUS_PENDING_RESOLUTION,
                Bet::STATUS_CLOSED,
                Bet::STATUS_INCONSISTENT,
            ])],
            'is_closed' => ['nullable', 'boolean'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'min_bet_minor' => ['nullable', 'integer'],
            'max_bet_minor' => ['nullable', 'integer'],
            'min_payout_minor' => ['nullable', 'integer'],
            'max_payout_minor' => ['nullable', 'integer'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $query = Bet::query()
            ->orderByDesc('last_transaction_at')
            ->orderByDesc('id');

        foreach (['provider_id', 'player_id', 'currency_id', 'game_id', 'session_id', 'status'] as $field) {
            if (isset($validated[$field])) {
                $query->where($field, $validated[$field]);
            }
        }

        if (isset($validated['is_closed'])) {
            $query->where('is_closed', (bool) $validated['is_closed']);
        }

        if (isset($validated['from'])) {
            $query->where('last_transaction_at', '>=', (string) $validated['from'].' 00:00:00');
        }

        if (isset($validated['to'])) {
            $query->where('last_transaction_at', '<=', (string) $validated['to'].' 23:59:59');
        }

        if (isset($validated['min_bet_minor'])) {
            $query->where('bet_minor', '>=', (int) $validated['min_bet_minor']);
        }

        if (isset($validated['max_bet_minor'])) {
            $query->where('bet_minor', '<=', (int) $validated['max_bet_minor']);
        }

        if (isset($validated['min_payout_minor'])) {
            $query->where('payout_minor', '>=', (int) $validated['min_payout_minor']);
        }

        if (isset($validated['max_payout_minor'])) {
            $query->where('payout_minor', '<=', (int) $validated['max_payout_minor']);
        }

        $bets = $query->cursorPaginate(
            perPage: $perPage,
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        );

        return AdminBetResource::collection($bets);
    }

    public function show(Request $request, Bet $bet): JsonResponse
    {
        $validated = $request->validate([
            'transactions_per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
            'transactions_cursor' => ['nullable', 'string'],
        ]);

        $transactions = SlotegratorTransaction::query()
            ->where('bet_id', $bet->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate(
                perPage: (int) ($validated['transactions_per_page'] ?? 50),
                columns: ['*'],
                cursorName: 'transactions_cursor',
                cursor: $validated['transactions_cursor'] ?? null,
            );

        return response()->json([
            'bet' => new AdminBetResource($bet),
            'transactions' => SlotegratorBetTransactionResource::collection($transactions),
        ]);
    }
}
