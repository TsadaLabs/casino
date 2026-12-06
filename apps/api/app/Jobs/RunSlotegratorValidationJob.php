<?php

namespace App\Jobs;

use App\Models\Provider;
use App\Models\Session;
use App\Models\SlotegratorSyncRun;
use App\Services\SlotegratorApiClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class RunSlotegratorValidationJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 330;

    public function __construct(private readonly int $runId)
    {
    }

    public function handle(SlotegratorApiClient $client): void
    {
        $run = SlotegratorSyncRun::query()->find($this->runId);

        if (! $run || $run->resource !== SlotegratorSyncRun::RESOURCE_VALIDATION) {
            return;
        }

        $sessionId = (int) data_get($run->meta, 'session.id', 0);
        $session = $sessionId > 0 ? Session::query()->find($sessionId) : null;

        $run->update([
            'status' => SlotegratorSyncRun::STATUS_RUNNING,
            'started_at' => $run->started_at ?? now(),
            'finished_at' => null,
            'cancelled_at' => null,
            'last_error' => null,
            'heartbeat_at' => now(),
            'processed_items' => 0,
            'total_items' => 1,
            'failed_items' => 0,
        ]);

        try {
            $provider = Provider::query()
                ->where('slug', 'slotegrator')
                ->where('type', Provider::TYPE_GAME)
                ->where('is_active', true)
                ->first();

            if (! $provider || ! is_array($provider->config) || ! is_array($provider->config['slotegrator'] ?? null)) {
                throw new RuntimeException('Slotegrator provider config is not configured.');
            }

            $payload = $client->selfValidate($provider->config['slotegrator']);
            $log = is_array($payload['log'] ?? null)
                ? array_values(array_filter(array_map(
                    static fn (mixed $item): ?string => is_string($item) ? $item : null,
                    $payload['log'],
                )))
                : [];

            $run->update([
                'status' => SlotegratorSyncRun::STATUS_COMPLETED,
                'processed_items' => 1,
                'total_items' => 1,
                'failed_items' => 0,
                'finished_at' => now(),
                'heartbeat_at' => now(),
                'meta' => [
                    'session' => $session ? $this->serializeSession($session) : data_get($run->meta, 'session'),
                    'success' => (bool) ($payload['success'] ?? false),
                    'log' => $log,
                ],
            ]);
        } catch (\Throwable $exception) {
            Log::error('admin.slotegrator.validation_failed', [
                'message' => $exception->getMessage(),
                'run_id' => $run->id,
                'session_id' => $session?->id,
            ]);

            $run->update([
                'status' => SlotegratorSyncRun::STATUS_FAILED,
                'processed_items' => 1,
                'total_items' => 1,
                'failed_items' => 1,
                'last_error' => $exception->getMessage(),
                'finished_at' => now(),
                'heartbeat_at' => now(),
                'meta' => [
                    'session' => $session ? $this->serializeSession($session) : data_get($run->meta, 'session'),
                    'success' => false,
                    'log' => [],
                ],
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeSession(Session $session): array
    {
        $session->loadMissing(['user:id,email', 'game:id,name,slug', 'currency:id,code,name']);

        return [
            'id' => $session->id,
            'user_id' => $session->user_id,
            'game_id' => $session->game_id,
            'currency_id' => $session->currency_id,
            'session_type' => $session->session_type,
            'status' => $session->status,
            'created_at' => optional($session->created_at)?->toISOString(),
            'user' => $session->user ? [
                'id' => $session->user->id,
                'email' => $session->user->email,
            ] : null,
            'game' => $session->game ? [
                'id' => $session->game->id,
                'name' => $session->game->name,
                'slug' => $session->game->slug,
            ] : null,
            'currency' => $session->currency ? [
                'id' => $session->currency->id,
                'code' => $session->currency->code,
                'name' => $session->currency->name,
            ] : null,
        ];
    }
}
