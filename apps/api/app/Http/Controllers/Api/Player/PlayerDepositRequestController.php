<?php

namespace App\Http\Controllers\Api\Player;

use App\Exceptions\LedgerOperationException;
use App\Http\Controllers\Controller;
use App\Http\Resources\DepositRequestResource;
use App\Models\DepositRequest;
use App\Models\Wallet;
use App\Services\Deposits\DepositService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class PlayerDepositRequestController extends Controller
{
    public function __construct(
        private readonly DepositService $depositService,
    ) {}

    public function create(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'amount' => ['required'],
            'currency_id' => ['required', 'integer', 'exists:currencies,id'],
            'wallet_type' => ['prohibited'],
            'idempotency_key' => ['required', 'string', 'max:128'],
            'meta' => ['required', 'array'],
            'meta.provider' => ['sometimes', 'string', 'max:64'],
            'meta.provider_currency_route_id' => ['required', 'integer', 'exists:provider_currency_routes,id'],
            'meta.from' => ['nullable', 'string', 'max:255'],
            'meta.comment' => ['nullable', 'string', 'max:255'],
        ]);

        $walletType = Wallet::TYPE_FUNDS;
        $meta = is_array($validated['meta'] ?? null) ? $validated['meta'] : [];
        $meta = array_merge($meta, [
            'ip' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        try {
            $result = $this->depositService->create(
                userId: (int) $request->user()->id,
                currencyId: (int) $validated['currency_id'],
                walletType: $walletType,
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
        $depositRequest = $result['deposit_request'] ?? null;
        $statusCode = $result['idempotent_replay'] ? 200 : 201;

        return response()->json([
            'data' => [
                'deposit_request_id' => $depositRequest?->id,
                'transaction_id' => $transaction->id,
                'payment_id' => $result['payment']?->id ?? null,
                'user_id' => $transaction->user_id,
                'wallet_id' => $transaction->wallet_id,
                'currency_id' => $transaction->currency_id,
                'deposit_status' => $depositRequest?->status,
                'balance_after_minor' => $result['balance_after_minor'],
                'idempotent_replay' => $result['idempotent_replay'],
                'created_at' => $depositRequest?->created_at ?? $transaction->created_at,
            ],
        ], $statusCode);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'status' => ['nullable', 'string', Rule::in([
                DepositRequest::STATUS_PENDING,
                DepositRequest::STATUS_PROCESSING,
                DepositRequest::STATUS_CONFIRMED,
                DepositRequest::STATUS_FAILED,
                DepositRequest::STATUS_CANCELLED,
            ])],
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
        ]);

        $query = DepositRequest::query()
            ->where('user_id', (int) $request->user()->id)
            ->with([
                'provider:id,display_name,display_icon',
                'currency:id,code,name,symbol,precision',
                'payment:id,status,provider_payment_id,provider_transaction_id',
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

        $requests = $query->cursorPaginate(
            perPage: (int) ($validated['per_page'] ?? 20),
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        );

        return DepositRequestResource::collection($requests);
    }

    public function show(Request $request, int $depositRequest): DepositRequestResource
    {
        $entity = DepositRequest::query()
            ->whereKey($depositRequest)
            ->where('user_id', (int) $request->user()->id)
            ->with([
                'provider:id,display_name,display_icon',
                'currency:id,code,name,symbol,precision',
                'payment:id,status,provider_payment_id,provider_transaction_id',
                'transaction:id,status,type',
            ])
            ->firstOrFail();

        return new DepositRequestResource($entity);
    }
}
