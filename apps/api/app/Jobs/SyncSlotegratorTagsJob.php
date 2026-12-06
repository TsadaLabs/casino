<?php

namespace App\Jobs;

use App\Models\Provider;
use App\Models\SlotegratorSyncRun;
use App\Services\SlotegratorApiClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SyncSlotegratorTagsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(private readonly int $runId)
    {
    }

    public int $tries = 1;

    public function handle(SlotegratorApiClient $client): void
    {
        $run = SlotegratorSyncRun::query()->find($this->runId);

        if (! $run || $run->resource !== SlotegratorSyncRun::RESOURCE_TAGS) {
            return;
        }

        $run->update([
            'status' => SlotegratorSyncRun::STATUS_RUNNING,
            'started_at' => $run->started_at ?? now(),
            'finished_at' => null,
            'cancelled_at' => null,
            'last_error' => null,
            'heartbeat_at' => now(),
        ]);

        try {
            $provider = Provider::query()->where('slug', 'slotegrator')->first();

            if (! $provider || ! is_array($provider->config) || ! is_array($provider->config['slotegrator'] ?? null)) {
                throw new \RuntimeException('Slotegrator provider config is not configured.');
            }

            $providerConfig = $provider->config['slotegrator'];
            $page = 1;
            $perPage = max(1, min(50, (int) $run->per_page));

            while (true) {
                $run->refresh();

                if ($run->status === SlotegratorSyncRun::STATUS_CANCELLING) {
                    $run->update([
                        'status' => SlotegratorSyncRun::STATUS_CANCELLED,
                        'cancelled_at' => $run->cancelled_at ?? now(),
                        'finished_at' => now(),
                        'heartbeat_at' => now(),
                    ]);

                    return;
                }

                $payload = $client->fetchGameTagsPage($providerConfig, $page, $perPage);
                $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];
                $meta = is_array($payload['_meta'] ?? null) ? $payload['_meta'] : [];

                $this->syncItems($items);

                $processedItems = (int) $run->processed_items + count($items);

                $run->update([
                    'current_page' => $page,
                    'processed_items' => $processedItems,
                    'total_items' => (int) Arr::get($meta, 'totalCount', $run->total_items),
                    'meta' => [
                        'current_page' => (int) Arr::get($meta, 'currentPage', $page),
                        'page_count' => (int) Arr::get($meta, 'pageCount', $page),
                        'per_page' => (int) Arr::get($meta, 'perPage', $perPage),
                    ],
                    'heartbeat_at' => now(),
                ]);

                $pageCount = (int) Arr::get($meta, 'pageCount', 0);
                $currentPage = (int) Arr::get($meta, 'currentPage', $page);

                if ($pageCount > 0 && $currentPage >= $pageCount) {
                    break;
                }

                if (count($items) === 0) {
                    break;
                }

                $page++;
            }

            $run->update([
                'status' => SlotegratorSyncRun::STATUS_COMPLETED,
                'finished_at' => now(),
                'heartbeat_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            $run->update([
                'status' => SlotegratorSyncRun::STATUS_FAILED,
                'last_error' => $exception->getMessage(),
                'failed_items' => (int) $run->failed_items + 1,
                'finished_at' => now(),
                'heartbeat_at' => now(),
            ]);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $items
     */
    private function syncItems(array $items): void
    {
        if ($items === []) {
            return;
        }

        $now = Carbon::now();
        $tagRows = [];

        foreach ($items as $item) {
            $code = trim((string) ($item['code'] ?? ''));

            if ($code === '') {
                continue;
            }

            $tagRows[] = [
                'code' => $code,
                'label' => isset($item['label']) ? (string) $item['label'] : null,
                'category' => isset($item['category']) && is_array($item['category']) ? json_encode($item['category']) : null,
                'source_payload_hash' => hash('sha256', json_encode($item) ?: ''),
                'synced_at' => $now,
                'updated_at' => $now,
                'created_at' => $now,
            ];
        }

        if ($tagRows === []) {
            return;
        }

        DB::connection('slotegrator')->table('slotegrator_tags')->upsert(
            $tagRows,
            ['code'],
            [
                'label',
                'category',
                'source_payload_hash',
                'synced_at',
                'updated_at',
            ],
        );
    }
}
