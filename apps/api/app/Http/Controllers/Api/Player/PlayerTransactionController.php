<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlayerTransactionResource;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class PlayerTransactionController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'transaction_scope' => ['nullable', 'string', Rule::in([
                Transaction::SCOPE_CASH,
                Transaction::SCOPE_GAME,
                Transaction::SCOPE_BONUS,
                Transaction::SCOPE_ADJUSTMENT,
            ])],
            'type' => ['nullable', 'string', Rule::in([Transaction::TYPE_DEPOSIT, Transaction::TYPE_WITHDRAWAL])],
            'status' => ['nullable', 'string', Rule::in([
                Transaction::STATUS_PENDING,
                Transaction::STATUS_CONFIRMED,
                Transaction::STATUS_FAILED,
            ])],
            'wallet_id' => ['nullable', 'integer', 'exists:wallets,id'],
            'currency_id' => ['nullable', 'integer', 'exists:currencies,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $query = Transaction::query()
            ->where('user_id', (int) $request->user()->id)
            ->with([
                'currency:id,code,precision',
                'withdrawalRequest:id,transaction_id,status,requires_manual_approval',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (isset($validated['transaction_scope']) && trim((string) $validated['transaction_scope']) !== '') {
            $query->where('transaction_scope', trim((string) $validated['transaction_scope']));
        } else {
            $query->where('transaction_scope', '!=', Transaction::SCOPE_GAME);
        }

        if (isset($validated['type']) && trim((string) $validated['type']) !== '') {
            $query->where('type', trim((string) $validated['type']));
        }

        if (isset($validated['status']) && trim((string) $validated['status']) !== '') {
            $query->where('status', trim((string) $validated['status']));
        }

        if (isset($validated['wallet_id'])) {
            $query->where('wallet_id', (int) $validated['wallet_id']);
        }

        if (isset($validated['currency_id'])) {
            $query->where('currency_id', (int) $validated['currency_id']);
        }

        if (isset($validated['from'])) {
            $query->where('created_at', '>=', (string) $validated['from'].' 00:00:00');
        }

        if (isset($validated['to'])) {
            $query->where('created_at', '<=', (string) $validated['to'].' 23:59:59');
        }

        $transactions = $query->cursorPaginate(
            perPage: (int) ($validated['per_page'] ?? 20),
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        );

        return PlayerTransactionResource::collection($transactions);
    }
}
