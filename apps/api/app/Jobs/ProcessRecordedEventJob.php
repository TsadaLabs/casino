<?php

namespace App\Jobs;

use App\Models\Event;
use App\Support\Rules\RuleEngine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class ProcessRecordedEventJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 5;

    public int $timeout = 60;

    public function __construct(private readonly int $eventId)
    {
    }

    public function handle(RuleEngine $ruleEngine): void
    {
        $event = Event::query()->find($this->eventId);

        if ($event === null) {
            Log::warning('rules.process_recorded_event.missing_event', [
                'event_id' => $this->eventId,
            ]);

            return;
        }

        $ruleEngine->processEvent($event);
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('rules.process_recorded_event.failed', [
            'incident_id' => (string) Str::uuid(),
            'event_id' => $this->eventId,
            'error' => $exception->getMessage(),
        ]);
    }
}
