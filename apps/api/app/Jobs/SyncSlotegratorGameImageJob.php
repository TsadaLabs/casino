<?php

namespace App\Jobs;

use App\Models\Game;
use App\Models\SlotegratorSyncRun;
use App\Services\GameImageService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SyncSlotegratorGameImageJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $timeout = 120;

    public function __construct(
        private readonly int $runId,
        private readonly int $gameId,
        private readonly string $sourceUrl,
        private readonly string $sourceHash,
        public readonly string $runToken,
    ) {}

    public function handle(GameImageService $gameImages): void
    {
        $game = Game::query()->find($this->gameId);

        if (! $game) {
            return;
        }

        $existingImage = $game->images()
            ->whereHas('variants', fn ($query) => $query->where('url', 'like', '%/'.$this->sourceHash.'.%'))
            ->first();

        if ($existingImage) {
            if (! $game->images()->where('is_primary', true)->exists()) {
                $gameImages->markPrimary($game, $existingImage);
            }

            return;
        }

        try {
            $response = Http::timeout(30)
                ->retry(2, 300)
                ->get($this->sourceUrl);
        } catch (ConnectionException $exception) {
            $this->logImageFailure($exception->getMessage());

            return;
        }

        if (! $response->successful()) {
            $this->logImageFailure('source response is not successful', [
                'status_code' => $response->status(),
            ]);

            return;
        }

        $body = $response->body();

        if ($body === '') {
            $this->logImageFailure('source response body is empty');

            return;
        }

        try {
            $contentTypeHeader = (string) $response->header('Content-Type', '');
            $mimeType = strtolower(trim(explode(';', $contentTypeHeader)[0] ?? ''));
            $extension = $this->detectExtension($mimeType, $this->sourceUrl);
            $path = sprintf('games/%d/%s.%s', $game->id, $this->sourceHash, $extension);

            /** @var \Illuminate\Filesystem\FilesystemAdapter $disk */
            $disk = Storage::disk('s3');

            $putOptions = $mimeType !== '' ? ['ContentType' => $mimeType] : [];
            $disk->put($path, $body, $putOptions);

            $publicUrl = $disk->url($path);

            $dimensions = @getimagesizefromstring($body);

            $gameImages->syncVariants($game, [[
                'url' => $publicUrl,
                'width' => is_array($dimensions) ? ($dimensions[0] ?? null) : null,
                'height' => is_array($dimensions) ? ($dimensions[1] ?? null) : null,
            ]]);
        } catch (\Throwable $exception) {
            $this->logImageFailure($exception->getMessage());
        }
    }

    private function detectExtension(string $mimeType, string $sourceUrl): string
    {
        $map = [
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
            'image/svg+xml' => 'svg',
        ];

        if (isset($map[$mimeType])) {
            return $map[$mimeType];
        }

        $path = parse_url($sourceUrl, PHP_URL_PATH);
        $rawExtension = is_string($path) ? pathinfo($path, PATHINFO_EXTENSION) : '';
        $extension = strtolower((string) $rawExtension);

        if ($extension !== '' && preg_match('/^[a-z0-9]{2,5}$/', $extension)) {
            return $extension;
        }

        return 'bin';
    }

    /**
     * @param  array<string, scalar|null>  $context
     */
    private function logImageFailure(string $message, array $context = []): void
    {
        $errorId = (string) Str::uuid();

        Log::warning('admin.slotegrator.catalog_link_image_failed', array_merge([
            'error_id' => $errorId,
            'run_id' => $this->runId,
            'game_id' => $this->gameId,
            'source_url' => $this->sourceUrl,
            'message' => $message,
        ], $context));

        SlotegratorSyncRun::query()
            ->whereKey($this->runId)
            ->update(['heartbeat_at' => now()]);
    }
}
