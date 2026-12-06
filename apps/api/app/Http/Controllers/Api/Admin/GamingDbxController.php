<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogSyncRunResource;
use App\Http\Resources\GamingDbxGameResource;
use App\Http\Resources\GamingDbxStudioResource;
use App\Jobs\SyncGamingDbxCatalogJob;
use App\Models\CatalogSyncRun;
use App\Models\GamingDbxGame;
use App\Models\GamingDbxStudio;
use App\Models\Provider;
use App\Models\ProviderCredential;
use App\Services\GamingDbxApiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class GamingDbxController extends Controller
{
    public function __construct(private readonly GamingDbxApiClient $client) {}

    public function testConnection(): JsonResponse
    {
        [$provider, $config, $apiKey] = $this->connectionSettings(requireActive: false);
        $payload = $this->client->fetchManifest($config, $apiKey);
        $manifest = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;

        return response()->json([
            'data' => [
                'provider_id' => $provider->id,
                'schema_version' => $manifest['schema_version'] ?? null,
                'studios_count' => $manifest['studios_count'] ?? data_get($manifest, 'counts.studios'),
                'games_count' => $manifest['games_count'] ?? data_get($manifest, 'counts.games'),
                'has_snapshot_cursor' => is_string($manifest['snapshot_cursor'] ?? null)
                    && $manifest['snapshot_cursor'] !== '',
            ],
        ]);
    }

    public function studios(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $query = GamingDbxStudio::query()->orderBy('id');
        $search = trim((string) ($validated['search'] ?? ''));

        if ($search !== '') {
            $query->where(function ($nested) use ($search): void {
                $nested->where('uuid', 'ilike', '%'.$search.'%')
                    ->orWhere('name', 'ilike', '%'.$search.'%')
                    ->orWhere('slug', 'ilike', '%'.$search.'%');
            });
        }

        if (array_key_exists('is_active', $validated)) {
            $query->where('is_active', $validated['is_active']);
        }

        return GamingDbxStudioResource::collection($query->cursorPaginate(
            perPage: (int) ($validated['per_page'] ?? 50),
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        ));
    }

    public function games(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:255'],
            'game_type' => ['nullable', 'string', 'max:64'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $query = GamingDbxGame::query()->orderBy('id');
        $search = trim((string) ($validated['search'] ?? ''));

        if ($search !== '') {
            $query->where(function ($nested) use ($search): void {
                $nested->where('uuid', 'ilike', '%'.$search.'%')
                    ->orWhere('name', 'ilike', '%'.$search.'%')
                    ->orWhere('public_slug', 'ilike', '%'.$search.'%');
            });
        }

        if (isset($validated['game_type'])) {
            $query->where('game_type', $validated['game_type']);
        }

        if (array_key_exists('is_active', $validated)) {
            $query->where('is_active', $validated['is_active']);
        }

        return GamingDbxGameResource::collection($query->cursorPaginate(
            perPage: (int) ($validated['per_page'] ?? 50),
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        ));
    }

    public function startSync(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['required', 'string', 'in:full,incremental'],
        ]);
        [$provider] = $this->connectionSettings(requireActive: true);

        $activeRun = CatalogSyncRun::query()
            ->where('provider_id', $provider->id)
            ->whereIn('status', CatalogSyncRun::activeStatuses())
            ->latest('id')
            ->first();

        if ($activeRun) {
            return response()->json([
                'message' => 'A GamingDBX sync run is already active.',
                'data' => (new CatalogSyncRunResource($activeRun))->resolve(),
            ], Response::HTTP_CONFLICT);
        }

        if ($validated['mode'] === CatalogSyncRun::MODE_INCREMENTAL) {
            $hasCursor = CatalogSyncRun::query()
                ->where('provider_id', $provider->id)
                ->where('status', CatalogSyncRun::STATUS_COMPLETED)
                ->whereNotNull('committed_cursor')
                ->exists();

            if (! $hasCursor) {
                return response()->json([
                    'message' => 'Run a full GamingDBX sync before incremental synchronization.',
                ], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        $run = CatalogSyncRun::query()->create([
            'provider_id' => $provider->id,
            'status' => CatalogSyncRun::STATUS_QUEUED,
            'mode' => $validated['mode'],
            'per_page' => 250,
            'processed_items' => 0,
            'total_items' => 0,
            'failed_items' => 0,
            'heartbeat_at' => now(),
        ]);

        SyncGamingDbxCatalogJob::dispatch($run->id);

        return (new CatalogSyncRunResource($run))
            ->response()
            ->setStatusCode(Response::HTTP_ACCEPTED);
    }

    public function syncRuns(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
        ]);
        $provider = $this->provider();

        $runs = CatalogSyncRun::query()
            ->where('provider_id', $provider->id)
            ->orderByDesc('id')
            ->cursorPaginate(
                perPage: (int) ($validated['per_page'] ?? 20),
                columns: ['*'],
                cursorName: 'cursor',
                cursor: $validated['cursor'] ?? null,
            );

        return CatalogSyncRunResource::collection($runs);
    }

    public function showSyncRun(CatalogSyncRun $run): CatalogSyncRunResource
    {
        $this->guardRun($run);

        return new CatalogSyncRunResource($run);
    }

    public function cancelSyncRun(CatalogSyncRun $run): CatalogSyncRunResource
    {
        $this->guardRun($run);

        if (in_array($run->status, [CatalogSyncRun::STATUS_QUEUED, CatalogSyncRun::STATUS_RUNNING], true)) {
            $run->update([
                'status' => CatalogSyncRun::STATUS_CANCELLING,
                'cancelled_at' => $run->cancelled_at ?? now(),
                'heartbeat_at' => now(),
            ]);
        }

        return new CatalogSyncRunResource($run->refresh());
    }

    /**
     * @return array{0: Provider, 1: array<string, mixed>, 2: string}
     */
    private function connectionSettings(bool $requireActive): array
    {
        $provider = $this->provider();

        if ($requireActive && ! $provider->is_active) {
            abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'GamingDBX provider is disabled.');
        }

        $config = is_array($provider->config['gamingdbx'] ?? null)
            ? $provider->config['gamingdbx']
            : [];
        $credential = ProviderCredential::query()
            ->where('provider_id', $provider->id)
            ->where('name', 'api_key')
            ->first();
        $apiKey = trim((string) ($credential?->value ?? ''));

        if ($apiKey === '') {
            abort(Response::HTTP_UNPROCESSABLE_ENTITY, 'GamingDBX API key is not configured.');
        }

        return [$provider, $config, $apiKey];
    }

    private function provider(): Provider
    {
        return Provider::query()->where('slug', 'gamingdbx')->firstOrFail();
    }

    private function guardRun(CatalogSyncRun $run): void
    {
        if ((int) $run->provider_id !== (int) $this->provider()->id) {
            abort(Response::HTTP_NOT_FOUND);
        }
    }
}
