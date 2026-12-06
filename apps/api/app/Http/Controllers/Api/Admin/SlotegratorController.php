<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\SlotegratorGameResource;
use App\Http\Resources\SlotegratorTagResource;
use App\Http\Resources\SlotegratorSyncRunResource;
use App\Jobs\LinkSlotegratorCatalogJob;
use App\Jobs\RunSlotegratorValidationJob;
use App\Jobs\SyncSlotegratorGamesJob;
use App\Jobs\SyncSlotegratorTagsJob;
use App\Models\Provider;
use App\Models\Session;
use App\Models\SlotegratorGame;
use App\Models\SlotegratorTag;
use App\Models\SlotegratorSyncRun;
use App\Services\SlotegratorApiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

class SlotegratorController extends Controller
{
    public function __construct(private readonly SlotegratorApiClient $client)
    {
    }

    public function games(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:255'],
            'uuid' => ['nullable', 'string', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
            'provider' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 50);

        $latestRun = $this->latestRunForResource(SlotegratorSyncRun::RESOURCE_GAMES);

        if (! Schema::connection('slotegrator')->hasTable('slotegrator_games')) {
            return SlotegratorGameResource::collection(collect())
                ->additional([
                    'meta' => [
                        'sync' => $latestRun ? (new SlotegratorSyncRunResource($latestRun))->resolve() : null,
                    ],
                ]);
        }

        $gamesQuery = SlotegratorGame::query()
            ->with('game')
            ->orderBy('id');

        if (isset($validated['search'])) {
            $search = $validated['search'];
            $gamesQuery->where(function ($query) use ($search): void {
                $query->where('uuid', 'ilike', '%'.$search.'%')
                    ->orWhere('name', 'ilike', '%'.$search.'%')
                    ->orWhere('provider', 'ilike', '%'.$search.'%');
            });
        }

        if (isset($validated['uuid'])) {
            $gamesQuery->where('uuid', 'ilike', '%'.$validated['uuid'].'%');
        }

        if (isset($validated['name'])) {
            $gamesQuery->where('name', 'ilike', '%'.$validated['name'].'%');
        }

        if (isset($validated['provider'])) {
            $gamesQuery->where('provider', 'ilike', '%'.$validated['provider'].'%');
        }

        if (isset($validated['type'])) {
            $gamesQuery->where('type', $validated['type']);
        }

        if (array_key_exists('is_active', $validated)) {
            $gamesQuery->where('is_active', $validated['is_active']);
        }

        $games = $gamesQuery->cursorPaginate(
            perPage: $perPage,
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        );

        return SlotegratorGameResource::collection($games)
            ->additional([
                'meta' => [
                    'sync' => $latestRun ? (new SlotegratorSyncRunResource($latestRun))->resolve() : null,
                    'next_cursor' => $games->nextCursor()?->encode(),
                    'prev_cursor' => $games->previousCursor()?->encode(),
                    'per_page' => $games->perPage(),
                ],
            ]);
    }

    public function startSync(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['nullable', 'string', 'in:auto,full,incremental'],
        ]);

        $activeRun = SlotegratorSyncRun::query()
            ->where(function ($query): void {
                $query->where('resource', SlotegratorSyncRun::RESOURCE_GAMES)
                    ->orWhereNull('resource');
            })
            ->whereIn('status', SlotegratorSyncRun::activeStatuses())
            ->latest('id')
            ->first();

        if ($activeRun) {
            return response()->json([
                'message' => 'Sync run is already active.',
                'data' => (new SlotegratorSyncRunResource($activeRun))->resolve(),
            ], Response::HTTP_CONFLICT);
        }

        $run = SlotegratorSyncRun::query()->create([
            'status' => SlotegratorSyncRun::STATUS_QUEUED,
            'mode' => $validated['mode'] ?? 'auto',
            'resource' => SlotegratorSyncRun::RESOURCE_GAMES,
            'per_page' => 50,
            'current_page' => 1,
            'processed_items' => 0,
            'total_items' => 0,
            'failed_items' => 0,
            'heartbeat_at' => now(),
        ]);

        SyncSlotegratorGamesJob::dispatch($run->id);

        return (new SlotegratorSyncRunResource($run))
            ->response()
            ->setStatusCode(Response::HTTP_ACCEPTED);
    }

    public function syncRuns(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $runs = SlotegratorSyncRun::query()
            ->where(function ($query): void {
                $query->where('resource', SlotegratorSyncRun::RESOURCE_GAMES)
                    ->orWhereNull('resource');
            })
            ->orderByDesc('id')
            ->cursorPaginate(
                perPage: $perPage,
                columns: ['*'],
                cursorName: 'cursor',
                cursor: $validated['cursor'] ?? null,
            );

        return SlotegratorSyncRunResource::collection($runs);
    }

    public function showSyncRun(SlotegratorSyncRun $run): SlotegratorSyncRunResource
    {
        if ($run->resource !== null && $run->resource !== SlotegratorSyncRun::RESOURCE_GAMES) {
            abort(Response::HTTP_NOT_FOUND);
        }

        return new SlotegratorSyncRunResource($run);
    }

    public function cancelSyncRun(SlotegratorSyncRun $run): SlotegratorSyncRunResource
    {
        if ($run->resource !== null && $run->resource !== SlotegratorSyncRun::RESOURCE_GAMES) {
            abort(Response::HTTP_NOT_FOUND);
        }

        if ($run->status === SlotegratorSyncRun::STATUS_QUEUED || $run->status === SlotegratorSyncRun::STATUS_RUNNING) {
            $run->update([
                'status' => SlotegratorSyncRun::STATUS_CANCELLING,
                'cancelled_at' => $run->cancelled_at ?? now(),
                'heartbeat_at' => now(),
            ]);
        }

        return new SlotegratorSyncRunResource($run->refresh());
    }

    public function tags(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:255'],
            'label' => ['nullable', 'string', 'max:255'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 50);
        $latestRun = $this->latestRunForResource(SlotegratorSyncRun::RESOURCE_TAGS);

        if (! Schema::connection('slotegrator')->hasTable('slotegrator_tags')) {
            return SlotegratorTagResource::collection(collect())
                ->additional([
                    'meta' => [
                        'sync' => $latestRun ? (new SlotegratorSyncRunResource($latestRun))->resolve() : null,
                    ],
                ])
                ->response();
        }

        $tagsQuery = SlotegratorTag::query()->orderBy('id');

        if (isset($validated['search'])) {
            $search = $validated['search'];

            $tagsQuery->where(function ($query) use ($search): void {
                $query->where('code', 'ilike', '%'.$search.'%')
                    ->orWhere('label', 'ilike', '%'.$search.'%');
            });
        }

        if (isset($validated['code'])) {
            $tagsQuery->where('code', 'ilike', '%'.$validated['code'].'%');
        }

        if (isset($validated['label'])) {
            $tagsQuery->where('label', 'ilike', '%'.$validated['label'].'%');
        }

        $tags = $tagsQuery->cursorPaginate(
            perPage: $perPage,
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        );

        return SlotegratorTagResource::collection($tags)
            ->additional([
                'meta' => [
                    'sync' => $latestRun ? (new SlotegratorSyncRunResource($latestRun))->resolve() : null,
                    'next_cursor' => $tags->nextCursor()?->encode(),
                    'prev_cursor' => $tags->previousCursor()?->encode(),
                    'per_page' => $tags->perPage(),
                ],
            ])
            ->response();
    }

    public function startTagsSync(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['nullable', 'string', 'in:auto,full,incremental'],
        ]);

        $activeRun = SlotegratorSyncRun::query()
            ->where('resource', SlotegratorSyncRun::RESOURCE_TAGS)
            ->whereIn('status', SlotegratorSyncRun::activeStatuses())
            ->latest('id')
            ->first();

        if ($activeRun) {
            return response()->json([
                'message' => 'Tags sync run is already active.',
                'data' => (new SlotegratorSyncRunResource($activeRun))->resolve(),
            ], Response::HTTP_CONFLICT);
        }

        $run = SlotegratorSyncRun::query()->create([
            'status' => SlotegratorSyncRun::STATUS_QUEUED,
            'mode' => $validated['mode'] ?? 'auto',
            'resource' => SlotegratorSyncRun::RESOURCE_TAGS,
            'per_page' => 50,
            'current_page' => 1,
            'processed_items' => 0,
            'total_items' => 0,
            'failed_items' => 0,
            'heartbeat_at' => now(),
        ]);

        SyncSlotegratorTagsJob::dispatch($run->id);

        return (new SlotegratorSyncRunResource($run))
            ->response()
            ->setStatusCode(Response::HTTP_ACCEPTED);
    }

    public function tagsSyncRuns(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $runs = SlotegratorSyncRun::query()
            ->where('resource', SlotegratorSyncRun::RESOURCE_TAGS)
            ->orderByDesc('id')
            ->cursorPaginate(
                perPage: $perPage,
                columns: ['*'],
                cursorName: 'cursor',
                cursor: $validated['cursor'] ?? null,
            );

        return SlotegratorSyncRunResource::collection($runs);
    }

    public function showTagsSyncRun(SlotegratorSyncRun $run): SlotegratorSyncRunResource
    {
        if ($run->resource !== SlotegratorSyncRun::RESOURCE_TAGS) {
            abort(Response::HTTP_NOT_FOUND);
        }

        return new SlotegratorSyncRunResource($run);
    }

    public function cancelTagsSyncRun(SlotegratorSyncRun $run): SlotegratorSyncRunResource
    {
        if ($run->resource !== SlotegratorSyncRun::RESOURCE_TAGS) {
            abort(Response::HTTP_NOT_FOUND);
        }

        if ($run->status === SlotegratorSyncRun::STATUS_QUEUED || $run->status === SlotegratorSyncRun::STATUS_RUNNING) {
            $run->update([
                'status' => SlotegratorSyncRun::STATUS_CANCELLING,
                'cancelled_at' => $run->cancelled_at ?? now(),
                'heartbeat_at' => now(),
            ]);
        }

        return new SlotegratorSyncRunResource($run->refresh());
    }

    public function startCatalogLinkRun(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['nullable', 'string', 'in:manual'],
        ]);

        $activeRun = SlotegratorSyncRun::query()
            ->where('resource', SlotegratorSyncRun::RESOURCE_CATALOG_LINK)
            ->whereIn('status', SlotegratorSyncRun::activeStatuses())
            ->latest('id')
            ->first();

        if ($activeRun) {
            return response()->json([
                'message' => 'Catalog link run is already active.',
                'data' => (new SlotegratorSyncRunResource($activeRun))->resolve(),
            ], Response::HTTP_CONFLICT);
        }

        $run = SlotegratorSyncRun::query()->create([
            'status' => SlotegratorSyncRun::STATUS_QUEUED,
            'mode' => $validated['mode'] ?? 'manual',
            'resource' => SlotegratorSyncRun::RESOURCE_CATALOG_LINK,
            'per_page' => 100,
            'current_page' => 1,
            'processed_items' => 0,
            'total_items' => 0,
            'failed_items' => 0,
            'heartbeat_at' => now(),
        ]);

        LinkSlotegratorCatalogJob::dispatch($run->id);

        return (new SlotegratorSyncRunResource($run))
            ->response()
            ->setStatusCode(Response::HTTP_ACCEPTED);
    }

    public function catalogLinkRuns(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $runs = SlotegratorSyncRun::query()
            ->where('resource', SlotegratorSyncRun::RESOURCE_CATALOG_LINK)
            ->orderByDesc('id')
            ->cursorPaginate(
                perPage: $perPage,
                columns: ['*'],
                cursorName: 'cursor',
                cursor: $validated['cursor'] ?? null,
            );

        return SlotegratorSyncRunResource::collection($runs);
    }

    public function showCatalogLinkRun(SlotegratorSyncRun $run): SlotegratorSyncRunResource
    {
        if ($run->resource !== SlotegratorSyncRun::RESOURCE_CATALOG_LINK) {
            abort(Response::HTTP_NOT_FOUND);
        }

        return new SlotegratorSyncRunResource($run);
    }

    public function cancelCatalogLinkRun(SlotegratorSyncRun $run): SlotegratorSyncRunResource
    {
        if ($run->resource !== SlotegratorSyncRun::RESOURCE_CATALOG_LINK) {
            abort(Response::HTTP_NOT_FOUND);
        }

        if ($run->status === SlotegratorSyncRun::STATUS_QUEUED || $run->status === SlotegratorSyncRun::STATUS_RUNNING) {
            $run->update([
                'status' => SlotegratorSyncRun::STATUS_CANCELLING,
                'cancelled_at' => $run->cancelled_at ?? now(),
                'heartbeat_at' => now(),
            ]);
        }

        return new SlotegratorSyncRunResource($run->refresh());
    }

    public function limits(): JsonResponse
    {
        $providerConfig = $this->slotegratorProviderConfig();

        if (! $providerConfig) {
            return response()->json([
                'message' => 'Slotegrator provider config is not configured.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $payload = $this->client->fetchLimits($providerConfig);
        } catch (RuntimeException $exception) {
            Log::error('admin.slotegrator.limits_failed', [
                'message' => $exception->getMessage(),
            ]);

            return response()->json([
                'message' => 'Failed to load limits from Slotegrator.',
            ], Response::HTTP_BAD_GATEWAY);
        }

        $rawItems = is_array($payload) ? $payload : [];
        $items = [];

        foreach ($rawItems as $rawItem) {
            if (! is_array($rawItem)) {
                continue;
            }

            $providers = [];
            if (is_array($rawItem['providers'] ?? null)) {
                $providers = array_values(array_filter(array_map(
                    static fn (mixed $provider): ?string => is_string($provider) ? $provider : null,
                    $rawItem['providers'],
                )));
            }

            $items[] = [
                'amount' => (string) ($rawItem['amount'] ?? ''),
                'currency' => (string) ($rawItem['currency'] ?? ''),
                'providers' => $providers,
            ];
        }

        return response()->json([
            'data' => $items,
        ]);
    }

    public function jackpots(): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function freeSpins(): JsonResponse
    {
        $providerConfig = $this->slotegratorProviderConfig();

        if (! $providerConfig) {
            return response()->json([
                'message' => 'Slotegrator provider config is not configured.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $payload = $this->client->fetchFreespinLimits($providerConfig);
        } catch (RuntimeException $exception) {
            Log::error('admin.slotegrator.freespin_limits_failed', [
                'message' => $exception->getMessage(),
            ]);

            return response()->json([
                'message' => 'Failed to load freespin limits from Slotegrator.',
            ], Response::HTTP_BAD_GATEWAY);
        }

        $rawItems = is_array($payload) ? $payload : [];
        $items = [];

        foreach ($rawItems as $rawItem) {
            if (! is_array($rawItem)) {
                continue;
            }

            $providers = [];
            if (is_array($rawItem['providers'] ?? null)) {
                $providers = array_values(array_filter(array_map(
                    static fn (mixed $provider): ?string => is_string($provider) ? $provider : null,
                    $rawItem['providers'],
                )));
            }

            $items[] = [
                'quantity' => (int) ($rawItem['quantity'] ?? 0),
                'currency' => (string) ($rawItem['currency'] ?? ''),
                'providers' => $providers,
            ];
        }

        return response()->json([
            'data' => $items,
        ]);
    }

    public function freeVouchers(): JsonResponse
    {
        return response()->json(['data' => []]);
    }

    public function validation(): JsonResponse
    {
        $providerConfig = $this->slotegratorProviderConfig();

        if (! $providerConfig) {
            return response()->json([
                'message' => 'Slotegrator provider config is not configured.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $session = $this->latestEligibleValidationSession();
        $latestRun = $this->latestRunForResource(SlotegratorSyncRun::RESOURCE_VALIDATION);

        return response()->json([
            'data' => [
                'eligible' => $session !== null,
                'message' => $session !== null
                    ? 'Validation can be started.'
                    : 'Validation requires a successful real game session opened within the last 15 minutes.',
                'session' => $session ? $this->serializeValidationSession($session) : null,
                'run' => $latestRun ? (new SlotegratorSyncRunResource($latestRun))->toArray(request()) : null,
            ],
        ]);
    }

    public function startValidation(Request $request): JsonResponse
    {
        $providerConfig = $this->slotegratorProviderConfig();

        if (! $providerConfig) {
            return response()->json([
                'message' => 'Slotegrator provider config is not configured.',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $session = $this->latestEligibleValidationSession();

        if ($session === null) {
            return response()->json([
                'message' => 'Validation requires a successful real game session opened within the last 15 minutes.',
                'error_code' => 'slotegrator.validation.session_required',
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $activeRun = SlotegratorSyncRun::query()
            ->where('resource', SlotegratorSyncRun::RESOURCE_VALIDATION)
            ->whereIn('status', SlotegratorSyncRun::activeStatuses())
            ->latest('id')
            ->first();

        if ($activeRun) {
            return response()->json([
                'data' => (new SlotegratorSyncRunResource($activeRun))->toArray($request),
            ], Response::HTTP_ACCEPTED);
        }

        $run = SlotegratorSyncRun::query()->create([
            'status' => SlotegratorSyncRun::STATUS_QUEUED,
            'mode' => 'manual',
            'resource' => SlotegratorSyncRun::RESOURCE_VALIDATION,
            'per_page' => 1,
            'current_page' => 1,
            'processed_items' => 0,
            'total_items' => 1,
            'failed_items' => 0,
            'meta' => [
                'session' => $this->serializeValidationSession($session),
                'success' => null,
                'log' => [],
            ],
        ]);

        RunSlotegratorValidationJob::dispatch($run->id);

        return response()->json([
            'data' => (new SlotegratorSyncRunResource($run))->toArray($request),
        ], Response::HTTP_ACCEPTED);
    }

    private function latestRunForResource(string $resource): ?SlotegratorSyncRun
    {
        return SlotegratorSyncRun::query()
            ->where(function ($query) use ($resource): void {
                $query->where('resource', $resource);

                if ($resource === SlotegratorSyncRun::RESOURCE_GAMES) {
                    $query->orWhereNull('resource');
                }
            })
            ->latest('id')
            ->first();
    }

    /**
     * @return array<string, mixed>|null
     */
    private function slotegratorProviderConfig(): ?array
    {
        $provider = Provider::query()
            ->where('slug', 'slotegrator')
            ->where('type', Provider::TYPE_GAME)
            ->where('is_active', true)
            ->first();

        if (! $provider || ! is_array($provider->config) || ! is_array($provider->config['slotegrator'] ?? null)) {
            return null;
        }

        return $provider->config['slotegrator'];
    }

    private function latestEligibleValidationSession(): ?Session
    {
        return Session::query()
            ->with(['user:id,email', 'game:id,name,slug', 'currency:id,code,name'])
            ->where('session_type', 'real')
            ->where('status', Session::STATUS_SUCCESS)
            ->where('created_at', '>=', now()->subMinutes(15))
            ->latest('id')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeValidationSession(Session $session): array
    {
        return [
            'id' => $session->id,
            'user_id' => $session->user_id,
            'game_id' => $session->game_id,
            'currency_id' => $session->currency_id,
            'session_type' => $session->session_type,
            'status' => $session->status,
            'created_at' => $session->created_at?->toISOString(),
            'user' => $session->relationLoaded('user') && $session->user !== null ? [
                'id' => $session->user->id,
                'email' => $session->user->email,
            ] : null,
            'game' => $session->relationLoaded('game') && $session->game !== null ? [
                'id' => $session->game->id,
                'name' => $session->game->name,
                'slug' => $session->game->slug,
            ] : null,
            'currency' => $session->relationLoaded('currency') && $session->currency !== null ? [
                'id' => $session->currency->id,
                'code' => $session->currency->code,
                'name' => $session->currency->name,
            ] : null,
        ];
    }
}
