<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\BannerPlacementItemResource;
use App\Http\Resources\BannerPlacementResource;
use App\Models\BannerPlacement;
use App\Models\BannerPlacementItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminBannerPlacementController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
        ]);

        $placements = BannerPlacement::query()
            ->orderBy('key')
            ->cursorPaginate(
                perPage: (int) ($validated['per_page'] ?? 50),
                columns: ['*'],
                cursorName: 'cursor',
                cursor: $validated['cursor'] ?? null,
            );

        return BannerPlacementResource::collection($placements);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'key' => ['required', 'string', 'max:191', 'regex:/^[a-z0-9_\\-]+$/', Rule::unique('banner_placements', 'key')],
            'label' => ['required', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'include_in_bootstrap' => ['sometimes', 'boolean'],
            'max_items' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $placement = BannerPlacement::query()->create([
            'key' => $validated['key'],
            'label' => $validated['label'],
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'include_in_bootstrap' => (bool) ($validated['include_in_bootstrap'] ?? false),
            'max_items' => $validated['max_items'] ?? null,
        ]);

        return response()->json([
            'message' => 'Banner placement created.',
            'data' => (new BannerPlacementResource($placement))->resolve(),
        ], 201);
    }

    public function show(BannerPlacement $placement): BannerPlacementResource
    {
        return new BannerPlacementResource($placement);
    }

    public function update(Request $request, BannerPlacement $placement): JsonResponse
    {
        $validated = $request->validate([
            'key' => ['sometimes', 'string', 'max:191', 'regex:/^[a-z0-9_\\-]+$/', Rule::unique('banner_placements', 'key')->ignore($placement->id)],
            'label' => ['sometimes', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'include_in_bootstrap' => ['sometimes', 'boolean'],
            'max_items' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $placement->forceFill($validated)->save();

        return response()->json([
            'message' => 'Banner placement updated.',
            'data' => (new BannerPlacementResource($placement->refresh()))->resolve(),
        ]);
    }

    public function destroy(BannerPlacement $placement): JsonResponse
    {
        $placement->delete();

        return response()->json([], 204);
    }

    public function banners(BannerPlacement $placement): AnonymousResourceCollection
    {
        $items = $placement->items()
            ->with(['banner.bonus:id,code,name,status', 'placement'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return BannerPlacementItemResource::collection($items);
    }

    public function attachBanner(Request $request, BannerPlacement $placement): JsonResponse
    {
        $validated = $this->validatePlacementItemPayload($request, isUpdate: false);

        if ($placement->items()->where('banner_id', (int) $validated['banner_id'])->exists()) {
            throw ValidationException::withMessages([
                'banner_id' => ['This banner is already attached to the placement.'],
            ]);
        }

        $item = BannerPlacementItem::query()->create([
            'placement_id' => $placement->id,
            'banner_id' => (int) $validated['banner_id'],
            'sort_order' => (int) ($validated['sort_order'] ?? (((int) $placement->items()->max('sort_order')) + 1)),
            'is_active' => (bool) ($validated['is_active'] ?? true),
            'starts_at' => $validated['starts_at'] ?? null,
            'ends_at' => $validated['ends_at'] ?? null,
        ]);

        return response()->json([
            'message' => 'Banner attached to placement.',
            'data' => (new BannerPlacementItemResource($item->load(['banner.bonus:id,code,name,status', 'placement'])))->resolve(),
        ], 201);
    }

    public function updateBanner(Request $request, BannerPlacement $placement, int $bannerId): JsonResponse
    {
        $item = $this->findPlacementItem($placement, $bannerId);
        $validated = $this->validatePlacementItemPayload($request, isUpdate: true);

        unset($validated['banner_id']);

        $item->forceFill($validated)->save();

        return response()->json([
            'message' => 'Placement banner updated.',
            'data' => (new BannerPlacementItemResource($item->load(['banner.bonus:id,code,name,status', 'placement'])))->resolve(),
        ]);
    }

    public function detachBanner(BannerPlacement $placement, int $bannerId): JsonResponse
    {
        $item = $this->findPlacementItem($placement, $bannerId);
        $item->delete();

        return response()->json([], 204);
    }

    public function reorderBanners(Request $request, BannerPlacement $placement): JsonResponse
    {
        $validated = $request->validate([
            'banner_ids' => ['required', 'array', 'min:1'],
            'banner_ids.*' => ['required', 'integer', 'distinct', 'exists:banners,id'],
        ]);

        $existingBannerIds = $placement->items()->pluck('banner_id')->map(fn ($id): int => (int) $id)->sort()->values()->all();
        $receivedBannerIds = collect($validated['banner_ids'])->map(fn ($id): int => (int) $id)->sort()->values()->all();

        if ($existingBannerIds !== $receivedBannerIds) {
            throw ValidationException::withMessages([
                'banner_ids' => ['banner_ids must contain all banners attached to the placement exactly once.'],
            ]);
        }

        DB::transaction(function () use ($validated, $placement): void {
            foreach ($validated['banner_ids'] as $index => $bannerId) {
                BannerPlacementItem::query()
                    ->where('placement_id', $placement->id)
                    ->where('banner_id', (int) $bannerId)
                    ->update(['sort_order' => $index + 1]);
            }
        });

        return response()->json([
            'message' => 'Placement banners reordered.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePlacementItemPayload(Request $request, bool $isUpdate): array
    {
        return $request->validate([
            'banner_id' => [$isUpdate ? 'sometimes' : 'required', 'integer', 'exists:banners,id'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['sometimes', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ]);
    }

    private function findPlacementItem(BannerPlacement $placement, int $bannerId): BannerPlacementItem
    {
        return BannerPlacementItem::query()
            ->where('placement_id', $placement->id)
            ->where('banner_id', $bannerId)
            ->firstOrFail();
    }
}
