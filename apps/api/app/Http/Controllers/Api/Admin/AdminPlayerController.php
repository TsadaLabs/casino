<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\LedgerEntryResource;
use App\Http\Resources\PlayerResource;
use App\Http\Resources\UserBonusResource;
use App\Http\Resources\UserTagResource;
use App\Http\Resources\WalletResource;
use App\Models\Bonus;
use App\Models\LedgerEntry;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserBonus;
use App\Models\UserTag;
use App\Models\Wallet;
use App\Services\UserBonusService;
use App\Support\Rules\RuleTypes;
use App\Support\Tags\UserTagService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use RuntimeException;

class AdminPlayerController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'tag_id' => ['nullable', 'integer', 'exists:tags,id'],
            'tag_code' => ['nullable', 'string', 'max:191'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $playersQuery = User::query()
            ->where('role', 'player')
            ->with(['tags:id,code,name', 'country:id,code,name'])
            ->orderBy('id');

        if (isset($validated['tag_id'])) {
            $tagId = (int) $validated['tag_id'];
            $playersQuery->whereHas('tags', function ($query) use ($tagId): void {
                $query->where('tags.id', $tagId);
            });
        }

        if (isset($validated['tag_code']) && trim($validated['tag_code']) !== '') {
            $tagCode = trim($validated['tag_code']);
            $playersQuery->whereHas('tags', function ($query) use ($tagCode): void {
                $query->where('tags.code', $tagCode);
            });
        }

        $players = $playersQuery
            ->cursorPaginate(
                perPage: $perPage,
                columns: ['*'],
                cursorName: 'cursor',
                cursor: $validated['cursor'] ?? null,
            );

        return PlayerResource::collection($players);
    }

    public function show(User $player): PlayerResource
    {
        abort_unless($player->role === 'player', 404);

        $player->loadMissing(['tags:id,code,name', 'country:id,code,name']);

        return new PlayerResource($player);
    }

    public function wallets(User $player): AnonymousResourceCollection
    {
        abort_unless($player->role === 'player', 404);

        $wallets = $player->wallets()
            ->with('currency')
            ->orderBy('id')
            ->get();

        return WalletResource::collection($wallets);
    }

    public function ledgerEntries(Request $request, User $player, Wallet $wallet): AnonymousResourceCollection
    {
        abort_unless($player->role === 'player', 404);
        abort_unless((int) $wallet->user_id === (int) $player->id, 404);

        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'direction' => ['nullable', 'string', Rule::in([LedgerEntry::DIRECTION_CREDIT, LedgerEntry::DIRECTION_DEBIT])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = LedgerEntry::query()
            ->where('wallet_id', $wallet->id)
            ->with('currency:id,code,name,symbol,precision')
            ->orderByDesc('id');

        if (isset($validated['direction']) && trim((string) $validated['direction']) !== '') {
            $query->where('direction', trim((string) $validated['direction']));
        }

        if (isset($validated['from'])) {
            $query->where('created_at', '>=', (string) $validated['from'].' 00:00:00');
        }

        if (isset($validated['to'])) {
            $query->where('created_at', '<=', (string) $validated['to'].' 23:59:59');
        }

        $entries = $query->cursorPaginate(
            perPage: (int) ($validated['per_page'] ?? 20),
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        );

        return LedgerEntryResource::collection($entries);
    }

    public function bonuses(User $player): AnonymousResourceCollection
    {
        abort_unless($player->role === 'player', 404);

        $bonuses = UserBonus::query()
            ->where('user_id', $player->id)
            ->with([
                'bonus:id,code,name,type',
                'currency:id,code,name,symbol',
            ])
            ->orderByDesc('id')
            ->get();

        return UserBonusResource::collection($bonuses);
    }

    public function issueBonus(Request $request, User $player, UserBonusService $userBonusService): JsonResponse
    {
        abort_unless($player->role === 'player', 404);

        $validated = $request->validate([
            'bonus_id' => ['required', 'integer', 'exists:bonuses,id'],
            'source_type' => ['nullable', 'string', 'max:32'],
            'source_id' => ['nullable', 'integer'],
            'deposit_amount_minor' => ['nullable', 'integer', 'min:1'],
            'meta' => ['nullable', 'array'],
        ]);

        $bonus = Bonus::query()->findOrFail((int) $validated['bonus_id']);

        try {
            $userBonus = $userBonusService->issueBonusToUser(
                bonus: $bonus,
                user: $player,
                context: [
                    'source_type' => $validated['source_type'] ?? 'manual',
                    'source_id' => $validated['source_id'] ?? $request->user()?->id,
                    'deposit_amount_minor' => isset($validated['deposit_amount_minor']) ? (int) $validated['deposit_amount_minor'] : null,
                    'meta' => $validated['meta'] ?? null,
                ],
            );
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'error_code' => 'user_bonus.issue_failed',
            ], 422);
        }

        $userBonus->load([
            'bonus:id,code,name,type',
            'currency:id,code,name,symbol',
        ]);

        return response()->json([
            'message' => 'Bonus issued.',
            'data' => (new UserBonusResource($userBonus))->resolve(),
        ], 201);
    }

    public function tags(User $player): AnonymousResourceCollection
    {
        abort_unless($player->role === 'player', 404);

        $tags = UserTag::query()
            ->where('user_id', $player->id)
            ->whereNull('removed_at')
            ->with([
                'tag:id,code,name,is_active',
                'assignedRuleExecution:id,rule_id,status,matched_at',
            ])
            ->orderByDesc('assigned_at')
            ->orderByDesc('id')
            ->get();

        return UserTagResource::collection($tags);
    }

    public function assignTag(Request $request, User $player, UserTagService $userTagService): JsonResponse
    {
        abort_unless($player->role === 'player', 404);

        $validated = $request->validate([
            'tag_id' => ['required', 'integer', 'exists:tags,id'],
        ]);

        $tag = Tag::query()
            ->where('id', (int) $validated['tag_id'])
            ->where('is_active', true)
            ->first();

        if ($tag === null) {
            return response()->json([
                'message' => 'Tag is not active or does not exist.',
                'error_code' => 'tags.assign.invalid_tag',
            ], 422);
        }

        $result = $userTagService->assignTag(
            userId: (int) $player->id,
            tagId: (int) $tag->id,
            context: [
                'source_type' => RuleTypes::TAG_SOURCE_MANUAL,
                'source_id' => $request->user()?->id,
                'rule_execution_id' => null,
            ],
        );

        $resource = null;
        if ($result['user_tag'] !== null) {
            $result['user_tag']->loadMissing([
                'tag:id,code,name,is_active',
                'assignedRuleExecution:id,rule_id,status,matched_at',
            ]);
            $resource = new UserTagResource($result['user_tag']);
        }

        return response()->json([
            'message' => ($result['applied'] ?? false) ? 'Tag assigned.' : 'Tag already assigned.',
            'meta' => [
                'applied' => (bool) ($result['applied'] ?? false),
                'reason' => $result['reason'] ?? null,
            ],
            'data' => $resource?->resolve(),
        ]);
    }

    public function removeTag(Request $request, User $player, Tag $tag, UserTagService $userTagService): JsonResponse
    {
        abort_unless($player->role === 'player', 404);

        $result = $userTagService->removeTag(
            userId: (int) $player->id,
            tagId: (int) $tag->id,
            context: [
                'source_type' => RuleTypes::TAG_SOURCE_MANUAL,
                'source_id' => $request->user()?->id,
                'rule_execution_id' => null,
            ],
        );

        $resource = null;
        if ($result['user_tag'] !== null) {
            $result['user_tag']->loadMissing([
                'tag:id,code,name,is_active',
                'removedRuleExecution:id,rule_id,status,matched_at',
            ]);
            $resource = new UserTagResource($result['user_tag']);
        }

        return response()->json([
            'message' => ($result['applied'] ?? false) ? 'Tag removed.' : 'Tag is not assigned.',
            'meta' => [
                'applied' => (bool) ($result['applied'] ?? false),
                'reason' => $result['reason'] ?? null,
            ],
            'data' => $resource?->resolve(),
        ]);
    }
}
