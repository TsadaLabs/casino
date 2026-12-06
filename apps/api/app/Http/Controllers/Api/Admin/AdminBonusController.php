<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\BonusResource;
use App\Models\Bonus;
use App\Support\Bonus\BonusPolicy;
use App\Support\Bonus\BonusStatus;
use App\Support\Bonus\BonusType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule as ValidationRule;
use Illuminate\Validation\Validator;

class AdminBonusController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', ValidationRule::in(BonusStatus::all())],
            'type' => ['nullable', 'string', ValidationRule::in(BonusType::all())],
            'currency_id' => ['nullable', 'integer', 'exists:currencies,id'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $query = Bonus::query()
            ->with('currency:id,code,name,symbol')
            ->orderBy('code')
            ->orderBy('id');

        if (isset($validated['status']) && trim($validated['status']) !== '') {
            $query->where('status', trim($validated['status']));
        }

        if (isset($validated['type']) && trim($validated['type']) !== '') {
            $query->where('type', trim($validated['type']));
        }

        if (isset($validated['currency_id'])) {
            $query->where('currency_id', (int) $validated['currency_id']);
        }

        if (isset($validated['search'])) {
            $search = trim($validated['search']);

            if ($search !== '') {
                $query->where(function ($subQuery) use ($search): void {
                    if (ctype_digit($search)) {
                        $subQuery->orWhere('id', (int) $search);
                    }

                    $subQuery->orWhere('code', 'ilike', '%'.$search.'%')
                        ->orWhere('name', 'ilike', '%'.$search.'%')
                        ->orWhere('description', 'ilike', '%'.$search.'%');
                });
            }
        }

        $bonuses = $query->cursorPaginate(
            perPage: $perPage,
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        );

        return BonusResource::collection($bonuses)->additional([
            'meta' => [
                'filters' => [
                    'type_options' => BonusType::all(),
                    'status_options' => BonusStatus::all(),
                    'wallet_mode_options' => BonusPolicy::walletModes(),
                    'bonus_mode_options' => BonusPolicy::bonusModes(),
                    'win_mode_options' => BonusPolicy::winModes(),
                    'completion_mode_options' => BonusPolicy::completionModes(),
                ],
            ],
        ]);
    }

    public function show(Bonus $bonus): BonusResource
    {
        return new BonusResource($bonus->load('currency:id,code,name,symbol'));
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePayload($request);

        $bonus = Bonus::query()->create($this->payloadToAttributes($validated));

        return response()->json([
            'message' => 'Bonus created.',
            'data' => (new BonusResource($bonus->load('currency:id,code,name,symbol')))->resolve(),
        ], 201);
    }

    public function update(Request $request, Bonus $bonus): JsonResponse
    {
        $validated = $this->validatePayload($request, $bonus);

        $bonus->forceFill($this->payloadToAttributes($validated, $bonus))->save();

        return response()->json([
            'message' => 'Bonus updated.',
            'data' => (new BonusResource($bonus->load('currency:id,code,name,symbol')))->resolve(),
        ]);
    }

    public function deactivate(Bonus $bonus): JsonResponse
    {
        $bonus->forceFill([
            'status' => BonusStatus::INACTIVE,
        ])->save();

        return response()->json([
            'message' => 'Bonus deactivated.',
            'data' => (new BonusResource($bonus->load('currency:id,code,name,symbol')))->resolve(),
        ]);
    }

    public function destroy(Bonus $bonus): JsonResponse
    {
        $bonus->delete();

        return response()->json([
            'message' => 'Bonus deleted.',
            'meta' => [
                'deleted' => true,
                'bonus_id' => $bonus->id,
            ],
        ]);
    }

    public function restore(int $bonusId): JsonResponse
    {
        $bonus = Bonus::withTrashed()->where('id', $bonusId)->firstOrFail();

        if (! $bonus->trashed()) {
            return response()->json([
                'message' => 'Bonus is already active.',
                'data' => (new BonusResource($bonus->load('currency:id,code,name,symbol')))->resolve(),
            ]);
        }

        $bonus->restore();

        return response()->json([
            'message' => 'Bonus restored.',
            'data' => (new BonusResource($bonus->load('currency:id,code,name,symbol')))->resolve(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, ?Bonus $bonus = null): array
    {
        $isUpdate = $bonus !== null;

        $validator = validator($request->all(), [
            'code' => [
                $isUpdate ? 'sometimes' : 'required',
                'string',
                'max:191',
                'regex:/^[a-zA-Z0-9_.-]+$/',
                ValidationRule::unique('bonuses', 'code')->ignore($bonus?->id),
            ],
            'name' => [$isUpdate ? 'sometimes' : 'required', 'string', 'max:191'],
            'description' => ['nullable', 'string'],
            'type' => [$isUpdate ? 'sometimes' : 'required', 'string', ValidationRule::in(BonusType::all())],
            'status' => [$isUpdate ? 'sometimes' : 'required', 'string', ValidationRule::in(BonusStatus::all())],
            'currency_id' => ['nullable', 'integer', 'exists:currencies,id'],
            'amount_minor' => ['nullable', 'integer', 'min:0'],
            'percentage' => ['nullable', 'numeric', 'min:0'],
            'max_bonus_amount_minor' => ['nullable', 'integer', 'min:0'],
            'min_deposit_amount_minor' => ['nullable', 'integer', 'min:0'],
            'wagering_multiplier' => ['nullable', 'numeric', 'min:0'],
            'validity_hours' => ['nullable', 'integer', 'min:1'],
            'wallet_mode' => ['nullable', 'string', ValidationRule::in(BonusPolicy::walletModes())],
            'bonus_mode' => ['nullable', 'string', ValidationRule::in(BonusPolicy::bonusModes())],
            'win_mode' => ['nullable', 'string', ValidationRule::in(BonusPolicy::winModes())],
            'completion_mode' => ['nullable', 'string', ValidationRule::in(BonusPolicy::completionModes())],
            'is_claimable' => ['nullable', 'boolean'],
            'bonus_config_json' => ['nullable', 'array'],
        ]);

        $validator->after(function (Validator $validator) use ($request, $bonus): void {
            $input = $request->all();

            $type = array_key_exists('type', $input)
                ? (string) $input['type']
                : (string) ($bonus?->type ?? '');

            $amountMinor = array_key_exists('amount_minor', $input)
                ? $input['amount_minor']
                : $bonus?->amount_minor;

            $percentage = array_key_exists('percentage', $input)
                ? $input['percentage']
                : $bonus?->percentage;
            $walletMode = array_key_exists('wallet_mode', $input)
                ? $input['wallet_mode']
                : $bonus?->wallet_mode;
            $bonusMode = array_key_exists('bonus_mode', $input)
                ? $input['bonus_mode']
                : $bonus?->bonus_mode;
            $winMode = array_key_exists('win_mode', $input)
                ? $input['win_mode']
                : $bonus?->win_mode;
            $completionMode = array_key_exists('completion_mode', $input)
                ? $input['completion_mode']
                : $bonus?->completion_mode;

            if (in_array($type, BonusType::amountOrPercentageRequiredTypes(), true)) {
                if ($amountMinor === null && $percentage === null) {
                    $validator->errors()->add('amount_minor', 'Either amount_minor or percentage is required for this bonus type.');
                }
            }

            if ($type === BonusType::NO_DEPOSIT && $amountMinor === null) {
                $validator->errors()->add('amount_minor', 'amount_minor is required for no_deposit bonus type.');
            }

            if ($type === BonusType::FREE_SPINS) {
                $config = array_key_exists('bonus_config_json', $input)
                    ? $input['bonus_config_json']
                    : $bonus?->bonus_config_json;

                if (! is_array($config) || ! Arr::exists($config, 'spins_count') || ! is_numeric($config['spins_count']) || (int) $config['spins_count'] < 1) {
                    $validator->errors()->add('bonus_config_json', 'free_spins bonus requires bonus_config_json.spins_count >= 1.');
                }
            }

            if ($type === BonusType::NO_DEPOSIT) {
                $defaultPolicy = BonusPolicy::defaultsForType(BonusType::NO_DEPOSIT);

                if (($walletMode ?? $defaultPolicy['wallet_mode'] ?? null) === null) {
                    $validator->errors()->add('wallet_mode', 'wallet_mode is required for no_deposit bonus type.');
                }

                if (($bonusMode ?? $defaultPolicy['bonus_mode'] ?? null) === null) {
                    $validator->errors()->add('bonus_mode', 'bonus_mode is required for no_deposit bonus type.');
                }

                if (($winMode ?? $defaultPolicy['win_mode'] ?? null) === null) {
                    $validator->errors()->add('win_mode', 'win_mode is required for no_deposit bonus type.');
                }

                if (($completionMode ?? $defaultPolicy['completion_mode'] ?? null) === null) {
                    $validator->errors()->add('completion_mode', 'completion_mode is required for no_deposit bonus type.');
                }
            }
        });

        return $validator->validate();
    }

    /**
     * @param array<string, mixed> $validated
     * @return array<string, mixed>
     */
    private function payloadToAttributes(array $validated, ?Bonus $bonus = null): array
    {
        $type = isset($validated['type'])
            ? trim((string) $validated['type'])
            : $bonus?->type;

        $defaultPolicy = $type !== null
            ? BonusPolicy::defaultsForType($type)
            : [];

        return [
            'code' => isset($validated['code'])
                ? trim((string) $validated['code'])
                : $bonus?->code,
            'name' => isset($validated['name'])
                ? trim((string) $validated['name'])
                : $bonus?->name,
            'description' => array_key_exists('description', $validated)
                ? (isset($validated['description']) ? trim((string) $validated['description']) : null)
                : $bonus?->description,
            'type' => $type,
            'status' => isset($validated['status'])
                ? trim((string) $validated['status'])
                : $bonus?->status,
            'currency_id' => array_key_exists('currency_id', $validated)
                ? ($validated['currency_id'] !== null ? (int) $validated['currency_id'] : null)
                : $bonus?->currency_id,
            'amount_minor' => array_key_exists('amount_minor', $validated)
                ? ($validated['amount_minor'] !== null ? (int) $validated['amount_minor'] : null)
                : $bonus?->amount_minor,
            'percentage' => array_key_exists('percentage', $validated)
                ? ($validated['percentage'] !== null ? (float) $validated['percentage'] : null)
                : $bonus?->percentage,
            'max_bonus_amount_minor' => array_key_exists('max_bonus_amount_minor', $validated)
                ? ($validated['max_bonus_amount_minor'] !== null ? (int) $validated['max_bonus_amount_minor'] : null)
                : $bonus?->max_bonus_amount_minor,
            'min_deposit_amount_minor' => array_key_exists('min_deposit_amount_minor', $validated)
                ? ($validated['min_deposit_amount_minor'] !== null ? (int) $validated['min_deposit_amount_minor'] : null)
                : $bonus?->min_deposit_amount_minor,
            'wagering_multiplier' => array_key_exists('wagering_multiplier', $validated)
                ? ($validated['wagering_multiplier'] !== null ? (float) $validated['wagering_multiplier'] : null)
                : $bonus?->wagering_multiplier,
            'validity_hours' => array_key_exists('validity_hours', $validated)
                ? ($validated['validity_hours'] !== null ? (int) $validated['validity_hours'] : null)
                : $bonus?->validity_hours,
            'wallet_mode' => array_key_exists('wallet_mode', $validated)
                ? ($validated['wallet_mode'] !== null ? trim((string) $validated['wallet_mode']) : null)
                : ($bonus?->wallet_mode ?? ($defaultPolicy['wallet_mode'] ?? null)),
            'bonus_mode' => array_key_exists('bonus_mode', $validated)
                ? ($validated['bonus_mode'] !== null ? trim((string) $validated['bonus_mode']) : null)
                : ($bonus?->bonus_mode ?? ($defaultPolicy['bonus_mode'] ?? null)),
            'win_mode' => array_key_exists('win_mode', $validated)
                ? ($validated['win_mode'] !== null ? trim((string) $validated['win_mode']) : null)
                : ($bonus?->win_mode ?? ($defaultPolicy['win_mode'] ?? null)),
            'completion_mode' => array_key_exists('completion_mode', $validated)
                ? ($validated['completion_mode'] !== null ? trim((string) $validated['completion_mode']) : null)
                : ($bonus?->completion_mode ?? ($defaultPolicy['completion_mode'] ?? null)),
            'is_claimable' => array_key_exists('is_claimable', $validated)
                ? (bool) $validated['is_claimable']
                : ($bonus?->is_claimable ?? false),
            'bonus_config_json' => array_key_exists('bonus_config_json', $validated)
                ? $validated['bonus_config_json']
                : $bonus?->bonus_config_json,
        ];
    }
}
