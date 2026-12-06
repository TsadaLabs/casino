<?php

namespace App\Jobs;

use App\Models\SlotegratorSyncRun;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class FinalizeSlotegratorCatalogLinkRunJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public function __construct(
        private readonly int $runId,
        private readonly string $runToken,
    ) {
    }

    public function handle(): void
    {
        $run = SlotegratorSyncRun::query()->find($this->runId);

        if (! $run) {
            return;
        }

        if (in_array($run->status, [
            SlotegratorSyncRun::STATUS_COMPLETED,
            SlotegratorSyncRun::STATUS_FAILED,
            SlotegratorSyncRun::STATUS_CANCELLED,
        ], true)) {
            return;
        }

        if ($run->status === SlotegratorSyncRun::STATUS_CANCELLING) {
            $run->update([
                'status' => SlotegratorSyncRun::STATUS_CANCELLED,
                'cancelled_at' => $run->cancelled_at ?? now(),
                'finished_at' => now(),
                'heartbeat_at' => now(),
            ]);

            return;
        }

        $pendingImageJobs = $this->countPendingImageJobs();
        $meta = $run->meta ?? [];
        $meta['image_jobs_pending'] = $pendingImageJobs;

        if ($pendingImageJobs > 0) {
            $run->update([
                'status' => SlotegratorSyncRun::STATUS_RUNNING,
                'meta' => $meta,
                'heartbeat_at' => now(),
            ]);

            self::dispatch($this->runId, $this->runToken)
                ->onQueue('default')
                ->delay(now()->addSeconds(10));

            return;
        }

        $run->update([
            'status' => SlotegratorSyncRun::STATUS_COMPLETED,
            'meta' => $meta,
            'finished_at' => now(),
            'heartbeat_at' => now(),
        ]);
    }

    private function countPendingImageJobs(): int
    {
        $connection = config('queue.default');
        $table = (string) config("queue.connections.{$connection}.table", 'jobs');
        $dbConnection = config("queue.connections.{$connection}.connection");

        return (int) DB::connection($dbConnection)
            ->table($table)
            ->where('queue', 'slotegrator-images')
            ->where('payload', 'like', '%' . $this->runToken . '%')
            ->count();
    }
}
