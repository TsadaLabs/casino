<?php

namespace App\Jobs;

use App\Services\Bets\BetProjectionCoordinator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class ProjectSlotegratorTransactionToBetJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public int $timeout = 30;

    public function __construct(private readonly int $transactionId)
    {
    }

    public function handle(BetProjectionCoordinator $coordinator): void
    {
        $coordinator->projectSlotegratorTransaction($this->transactionId);
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('bets.projection.slotegrator.failed', [
            'incident_id' => (string) Str::uuid(),
            'provider' => 'slotegrator',
            'transaction_id' => $this->transactionId,
            'error_code' => 'BET_PROJECTION_FAILED',
            'message' => $exception->getMessage(),
        ]);
    }
}
