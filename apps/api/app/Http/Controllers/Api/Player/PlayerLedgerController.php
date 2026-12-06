<?php

namespace App\Http\Controllers\Api\Player;

use App\Exceptions\LedgerOperationException;
use App\Http\Controllers\Controller;
use App\Models\Wallet;
use App\Services\LedgerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlayerLedgerController extends Controller
{
    public function __construct(
        private readonly LedgerService $ledgerService,
    ) {}

    public function balance(Request $request, Wallet $wallet): JsonResponse
    {
        try {
            $balanceMinor = $this->ledgerService->getBalance(
                userId: $request->user()->id,
                walletId: $wallet->id,
            );
        } catch (LedgerOperationException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code' => $exception->errorCode(),
            ], 404);
        }

        return response()->json([
            'data' => [
                'wallet_id' => $wallet->id,
                'balance_minor' => $balanceMinor,
            ],
        ]);
    }

    public function statement(Request $request, Wallet $wallet): JsonResponse
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'integer', 'min:1'],
        ]);

        try {
            $statement = $this->ledgerService->getStatement(
                userId: $request->user()->id,
                walletId: $wallet->id,
                from: $validated['from'] ?? null,
                to: $validated['to'] ?? null,
                limit: (int) ($validated['limit'] ?? 20),
                cursor: isset($validated['cursor']) ? (int) $validated['cursor'] : null,
            );
        } catch (LedgerOperationException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'code' => $exception->errorCode(),
            ], 404);
        }

        return response()->json([
            'data' => $statement['entries']->map(fn ($entry): array => [
                'id' => $entry->id,
                'wallet_id' => $entry->wallet_id,
                'transaction_id' => $entry->transaction_id,
                'direction' => $entry->direction,
                'amount_minor' => $entry->amount_minor,
                'balance_before_minor' => $entry->balance_before_minor,
                'balance_after_minor' => $entry->balance_after_minor,
                'currency_id' => $entry->currency_id,
                'meta' => $entry->meta,
                'created_at' => $entry->created_at,
            ])->values(),
            'meta' => [
                'next_cursor' => $statement['next_cursor'],
            ],
        ]);
    }
}
