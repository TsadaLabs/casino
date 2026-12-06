<?php

namespace App\Jobs;

use App\Services\WithdrawalExecutionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessWithdrawalRequestJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly int $withdrawalRequestId,
    ) {}

    public function handle(WithdrawalExecutionService $withdrawalExecutionService): void
    {
        $withdrawalExecutionService->execute($this->withdrawalRequestId);
    }
}
