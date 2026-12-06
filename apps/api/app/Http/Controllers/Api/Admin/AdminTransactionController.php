<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\TransactionResource;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class AdminTransactionController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $scopeOptions = self::scopeOptions();
        $typeOptions = self::typeOptions();
        $statusOptions = self::statusOptions();

        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:255'],
            'transaction_scope' => ['nullable', 'string', Rule::in($scopeOptions)],
            'type' => ['nullable', 'string', Rule::in($typeOptions)],
            'status' => ['nullable', 'string', Rule::in($statusOptions)],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'wallet_id' => ['nullable', 'integer', 'exists:wallets,id'],
            'currency_id' => ['nullable', 'integer', 'exists:currencies,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $query = Transaction::query()
            ->with([
                'user:id,email',
                'wallet:id,user_id,currency_id,type,balance_minor',
                'currency:id,code,name,symbol',
                'ledgerEntry:id,wallet_id,transaction_id,direction,amount_minor,balance_before_minor,balance_after_minor,currency_id,meta,created_at,updated_at',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (isset($validated['type']) && trim((string) $validated['type']) !== '') {
            $query->where('type', trim((string) $validated['type']));
        }

        if (isset($validated['status']) && trim((string) $validated['status']) !== '') {
            $query->where('status', trim((string) $validated['status']));
        }

        if (isset($validated['transaction_scope']) && trim((string) $validated['transaction_scope']) !== '') {
            $query->where('transaction_scope', trim((string) $validated['transaction_scope']));
        }

        if (isset($validated['user_id'])) {
            $query->where('user_id', (int) $validated['user_id']);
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

        if (isset($validated['search'])) {
            $search = trim((string) $validated['search']);

            if ($search !== '') {
                $query->where(function ($subQuery) use ($search): void {
                    if (ctype_digit($search)) {
                        $subQuery->orWhere('id', (int) $search)
                            ->orWhere('user_id', (int) $search)
                            ->orWhere('wallet_id', (int) $search);
                    }

                    $subQuery->orWhere('idempotency_key', 'ilike', '%'.$search.'%');
                });
            }
        }

        $transactions = $query->cursorPaginate(
            perPage: $perPage,
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        );

        return TransactionResource::collection($transactions)->additional([
            'meta' => [
                'next_cursor' => $transactions->nextCursor()?->encode(),
                'prev_cursor' => $transactions->previousCursor()?->encode(),
                'filters' => [
                    'transaction_scope_options' => $scopeOptions,
                    'type_options' => $typeOptions,
                    'status_options' => $statusOptions,
                ],
            ],
        ]);
    }

    public function show(Transaction $transaction): TransactionResource
    {
        return new TransactionResource($transaction->load([
            'user:id,email',
            'wallet:id,user_id,currency_id,type,balance_minor',
            'currency:id,code,name,symbol',
            'ledgerEntry:id,wallet_id,transaction_id,direction,amount_minor,balance_before_minor,balance_after_minor,currency_id,meta,created_at,updated_at',
        ]));
    }

    /**
     * @return list<string>
     */
    private static function scopeOptions(): array
    {
        return [
            Transaction::SCOPE_CASH,
            Transaction::SCOPE_GAME,
            Transaction::SCOPE_BONUS,
            Transaction::SCOPE_ADJUSTMENT,
        ];
    }

    /**
     * @return list<string>
     */
    private static function typeOptions(): array
    {
        return [
            Transaction::TYPE_DEPOSIT,
            Transaction::TYPE_WITHDRAWAL,
            Transaction::TYPE_BONUS_ISSUE,
            Transaction::TYPE_BONUS_RELEASE,
            Transaction::TYPE_BONUS_FORFEIT,
            Transaction::TYPE_BONUS_EXPIRE,
        ];
    }

    /**
     * @return list<string>
     */
    private static function statusOptions(): array
    {
        return [
            Transaction::STATUS_PENDING,
            Transaction::STATUS_CONFIRMED,
            Transaction::STATUS_FAILED,
        ];
    }
}
