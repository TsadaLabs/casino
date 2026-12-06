<?php

namespace App\Http\Controllers\Api\Player;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlayerPaymentResource;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class PlayerPaymentController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'type' => ['nullable', 'string', Rule::in(Payment::types())],
            'status' => ['nullable', 'string'],
            'provider_id' => ['nullable', 'integer', 'exists:providers,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $query = Payment::query()
            ->where('user_id', (int) $request->user()->id)
            ->with([
                'currency:id,code,symbol,precision',
                'provider:id,display_name,display_icon',
                'withdrawalRequest:id,payment_id,status,requires_manual_approval,requested_to,requested_comment,processed_at',
                'depositRequest:id,payment_id,status,requested_from,requested_comment,processed_at',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if (isset($validated['type']) && trim((string) $validated['type']) !== '') {
            $query->where('type', trim((string) $validated['type']));
        }

        if (isset($validated['provider_id'])) {
            $query->where('provider_id', (int) $validated['provider_id']);
        }

        if (isset($validated['from'])) {
            $query->where('created_at', '>=', (string) $validated['from'].' 00:00:00');
        }

        if (isset($validated['to'])) {
            $query->where('created_at', '<=', (string) $validated['to'].' 23:59:59');
        }

        if (isset($validated['status']) && trim((string) $validated['status']) !== '') {
            $status = trim((string) $validated['status']);
            $query->where(function ($builder) use ($status): void {
                $builder->where('status', $status)
                    ->orWhereHas('withdrawalRequest', fn ($requestQuery) => $requestQuery->where('status', $status))
                    ->orWhereHas('depositRequest', fn ($requestQuery) => $requestQuery->where('status', $status));
            });
        }

        $payments = $query->cursorPaginate(
            perPage: (int) ($validated['per_page'] ?? 20),
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        );

        return PlayerPaymentResource::collection($payments)->additional([
            'meta' => [
                'next_cursor' => $payments->nextCursor()?->encode(),
            ],
        ]);
    }
}
