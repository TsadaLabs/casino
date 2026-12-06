<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AdminWithdrawalRequestResource;
use App\Http\Resources\WithdrawalRequestResource;
use App\Jobs\ProcessWithdrawalRequestJob;
use App\Models\Payment;
use App\Models\Transaction;
use App\Models\WithdrawalRequest;
use App\Services\LedgerService;
use App\Support\Events\EventRecorder;
use App\Support\Events\EventType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminWithdrawalRequestController extends Controller
{
    public function __construct(
        private readonly LedgerService $ledgerService,
        private readonly EventRecorder $eventRecorder,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'status' => ['nullable', 'string', Rule::in($this->statusOptions())],
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'requires_manual_approval' => ['nullable', 'boolean'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $query = WithdrawalRequest::query()
            ->with([
                'user:id,email',
                'wallet:id,type,balance_minor',
                'currency:id,code,name,symbol,precision',
                'provider:id,name,slug',
                'payment:id,status,provider_payment_id,provider_transaction_id',
                'transaction:id,status,type,amount',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (isset($validated['status']) && trim((string) $validated['status']) !== '') {
            $query->where('status', trim((string) $validated['status']));
        }

        if (isset($validated['provider_id'])) {
            $query->where('provider_id', (int) $validated['provider_id']);
        }

        if (isset($validated['user_id'])) {
            $query->where('user_id', (int) $validated['user_id']);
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

        return AdminWithdrawalRequestResource::collection($requests)->additional([
            'meta' => [
                'next_cursor' => $requests->nextCursor()?->encode(),
                'prev_cursor' => $requests->previousCursor()?->encode(),
                'filters' => [
                    'status_options' => $this->statusOptions(),
                ],
            ],
        ]);
    }

    public function show(WithdrawalRequest $withdrawalRequest): AdminWithdrawalRequestResource
    {
        return new AdminWithdrawalRequestResource($withdrawalRequest->load([
            'user:id,email',
            'wallet:id,type,balance_minor',
            'currency:id,code,name,symbol,precision',
            'provider:id,name,slug',
            'payment:id,status,provider_payment_id,provider_transaction_id',
            'transaction:id,status,type,amount',
            'approvedByAdmin:id,email',
            'rejectedByAdmin:id,email',
        ]));
    }

    public function approve(Request $request, WithdrawalRequest $withdrawalRequest): JsonResponse
    {
        $adminId = (int) $request->user()->id;

        $updated = DB::transaction(function () use ($withdrawalRequest, $adminId): WithdrawalRequest {
            /** @var WithdrawalRequest $locked */
            $locked = WithdrawalRequest::query()
                ->whereKey($withdrawalRequest->id)
                ->with(['payment', 'transaction'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== WithdrawalRequest::STATUS_PENDING_APPROVAL) {
                abort(422, 'Withdrawal request is not pending approval.');
            }

            $locked->forceFill([
                'status' => WithdrawalRequest::STATUS_APPROVED_MANUAL,
                'approved_by' => $adminId,
                'approved_at' => now(),
            ])->save();

            if ($locked->payment !== null) {
                $locked->payment->forceFill([
                    'status' => Payment::STATUS_PROCESSING,
                ])->save();
            }

            if ($locked->transaction !== null) {
                $locked->transaction->forceFill([
                    'status' => Transaction::STATUS_PENDING,
                ])->save();
            }

            return $locked->fresh(['payment', 'transaction', 'user', 'wallet', 'currency', 'provider']);
        });

        ProcessWithdrawalRequestJob::dispatch($updated->id);

        $this->eventRecorder->record(EventType::WITHDRAWAL_REQUEST_APPROVED_MANUAL, [
            'user_id' => (int) $updated->user_id,
            'provider_name' => (string) ($updated->provider?->slug ?? ''),
            'source' => 'admin.withdrawal',
            'event_details' => [
                'withdrawal_request_id' => (int) $updated->id,
                'payment_id' => (int) ($updated->payment_id ?? 0),
                'transaction_id' => (int) ($updated->transaction_id ?? 0),
                'approved_by' => $adminId,
                'status' => (string) $updated->status,
            ],
        ]);

        return response()->json([
            'message' => 'Withdrawal request approved.',
            'data' => (new WithdrawalRequestResource($updated))->resolve(),
        ]);
    }

    public function reject(Request $request, WithdrawalRequest $withdrawalRequest): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $adminId = (int) $request->user()->id;

        $updated = DB::transaction(function () use ($withdrawalRequest, $validated, $adminId): WithdrawalRequest {
            /** @var WithdrawalRequest $locked */
            $locked = WithdrawalRequest::query()
                ->whereKey($withdrawalRequest->id)
                ->with(['payment', 'transaction', 'wallet'])
                ->lockForUpdate()
                ->firstOrFail();

            if (!in_array($locked->status, [WithdrawalRequest::STATUS_PENDING_APPROVAL, WithdrawalRequest::STATUS_APPROVED_MANUAL], true)) {
                abort(422, 'Withdrawal request cannot be rejected in current state.');
            }

            $wallet = $locked->wallet;
            $transaction = $locked->transaction;

            if ($wallet === null || $transaction === null) {
                abort(422, 'Withdrawal request is missing wallet or transaction context.');
            }

            $this->ledgerService->deposit(
                userId: (int) $locked->user_id,
                currencyId: (int) $locked->currency_id,
                walletType: (string) $wallet->type,
                amountMinor: (int) $locked->amount_minor,
                idempotencyKey: 'wr:reject:'.$locked->id,
                meta: [
                    'provider' => $locked->provider?->slug,
                    'reason' => 'admin_reject',
                    'withdrawal_request_id' => $locked->id,
                ],
                transactionScope: Transaction::SCOPE_CASH,
            );

            $locked->forceFill([
                'status' => WithdrawalRequest::STATUS_REJECTED,
                'rejected_by' => $adminId,
                'rejected_at' => now(),
                'rejection_reason' => trim((string) $validated['reason']),
                'processed_at' => now(),
            ])->save();

            if ($locked->payment !== null) {
                $locked->payment->forceFill([
                    'status' => Payment::STATUS_CANCELLED,
                    'failed_at' => now(),
                ])->save();
            }

            $transaction->forceFill([
                'status' => Transaction::STATUS_FAILED,
            ])->save();

            return $locked->fresh(['payment', 'transaction', 'user', 'wallet', 'currency', 'provider']);
        });

        $this->eventRecorder->record(EventType::WITHDRAWAL_REQUEST_REJECTED, [
            'user_id' => (int) $updated->user_id,
            'provider_name' => (string) ($updated->provider?->slug ?? ''),
            'source' => 'admin.withdrawal',
            'event_details' => [
                'withdrawal_request_id' => (int) $updated->id,
                'payment_id' => (int) ($updated->payment_id ?? 0),
                'transaction_id' => (int) ($updated->transaction_id ?? 0),
                'rejected_by' => $adminId,
                'reason' => trim((string) $validated['reason']),
                'status' => (string) $updated->status,
            ],
        ]);

        return response()->json([
            'message' => 'Withdrawal request rejected.',
            'data' => (new WithdrawalRequestResource($updated))->resolve(),
        ]);
    }

    /**
     * @return list<string>
     */
    private function statusOptions(): array
    {
        return [
            WithdrawalRequest::STATUS_PENDING_APPROVAL,
            WithdrawalRequest::STATUS_APPROVED_AUTO,
            WithdrawalRequest::STATUS_APPROVED_MANUAL,
            WithdrawalRequest::STATUS_REJECTED,
            WithdrawalRequest::STATUS_PROCESSING,
            WithdrawalRequest::STATUS_CONFIRMED,
            WithdrawalRequest::STATUS_FAILED,
        ];
    }
}
