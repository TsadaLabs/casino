<?php

namespace App\Http\Controllers\Api\Player;

use App\Exceptions\LedgerOperationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Player\CreateWithdrawalRequestRequest;
use App\Http\Resources\WithdrawalRequestResource;
use App\Models\WithdrawalRequest;
use App\Services\Withdrawals\WithdrawalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class PlayerWithdrawalRequestController extends Controller
{
    public function __construct(
        private readonly WithdrawalService $withdrawalService,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'status' => ['nullable', 'string', Rule::in([
                WithdrawalRequest::STATUS_PENDING_APPROVAL,
                WithdrawalRequest::STATUS_APPROVED_AUTO,
                WithdrawalRequest::STATUS_APPROVED_MANUAL,
                WithdrawalRequest::STATUS_REJECTED,
                WithdrawalRequest::STATUS_PROCESSING,
                WithdrawalRequest::STATUS_CONFIRMED,
                WithdrawalRequest::STATUS_FAILED,
            ])],
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'requires_manual_approval' => ['nullable', 'boolean'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $query = WithdrawalRequest::query()
            ->where('user_id', (int) $request->user()->id)
            ->with([
                'provider:id,display_name,display_icon',
                'currency:id,code,name,symbol',
                'payment:id,status,provider_payment_id',
                'transaction:id,status,type',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (isset($validated['status']) && trim((string) $validated['status']) !== '') {
            $query->where('status', trim((string) $validated['status']));
        }

        if (isset($validated['provider_id'])) {
            $query->where('provider_id', (int) $validated['provider_id']);
        }

        if (array_key_exists('requires_manual_approval', $validated)) {
            $query->where('requires_manual_approval', (bool) $validated['requires_manual_approval']);
        }

        if (isset($validated['from'])) {
            $query->where('created_at', '>=', (string) $validated['from'].' 00:00:00');
        }

        if (isset($validated['to'])) {
            $query->where('created_at', '<=', (string) $validated['to'].' 23:59:59');
        }

        $requests = $query->cursorPaginate(
            perPage: (int) ($validated['per_page'] ?? 20),
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        );

        return WithdrawalRequestResource::collection($requests);
    }

    public function show(Request $request, int $withdrawalRequest): WithdrawalRequestResource
    {
        $entity = WithdrawalRequest::query()
            ->whereKey($withdrawalRequest)
            ->where('user_id', (int) $request->user()->id)
            ->with([
                'provider:id,display_name,display_icon',
                'currency:id,code,name,symbol',
                'payment:id,status,provider_payment_id',
                'transaction:id,status,type',
            ])
            ->firstOrFail();

        return new WithdrawalRequestResource($entity);
    }

    public function create(CreateWithdrawalRequestRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $meta = is_array($validated['meta'] ?? null) ? $validated['meta'] : [];
        $meta = array_merge($meta, [
            'ip' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        try {
            $result = $this->withdrawalService->create(
                userId: (int) $request->user()->id,
                walletId: (int) $validated['wallet_id'],
                rawAmount: $request->input('amount'),
                idempotencyKey: (string) $validated['idempotency_key'],
                meta: $meta,
            );
        } catch (LedgerOperationException $exception) {
            $status = $exception->errorCode() === LedgerOperationException::WALLET_NOT_FOUND ? 404 : 422;

            return response()->json([
                'message' => $exception->getMessage(),
                'code' => $exception->errorCode(),
            ], $status);
        }

        $transaction = $result['transaction'];
        $entry = $result['entry'];
        $statusCode = $result['idempotent_replay'] ? 200 : 201;
        $withdrawalRequest = $result['withdrawal_request'] ?? null;

        return response()->json([
            'data' => [
                'transaction_id' => $transaction->id,
                'ledger_entry_id' => $entry->id,
                'user_id' => $transaction->user_id,
                'wallet_id' => $transaction->wallet_id,
                'currency_id' => $transaction->currency_id,
                'transaction_scope' => $transaction->transaction_scope,
                'type' => $transaction->type,
                'amount' => round((int) $transaction->amount / (10 ** (int) ($result['currency_precision'] ?? 0)), (int) ($result['currency_precision'] ?? 0)),
                'wallet_type' => $result['wallet_type'],
                'balance_after_minor' => $result['balance_after_minor'],
                'idempotent_replay' => $result['idempotent_replay'],
                'withdrawal_request_id' => $withdrawalRequest?->id,
                'approval_required' => (bool) ($result['approval_required'] ?? false),
                'withdrawal_status' => $withdrawalRequest?->status,
                'created_at' => $transaction->created_at,
            ],
        ], $statusCode);
    }
}
