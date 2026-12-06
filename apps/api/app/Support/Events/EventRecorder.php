<?php

namespace App\Support\Events;

use App\Events\AdminEventRecorded;
use App\Jobs\ProcessRecordedEventJob;
use App\Models\Event;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Throwable;

class EventRecorder
{
    /**
     * @param array<string, mixed> $context
     */
    public function record(string $eventType, array $context = []): void
    {
        $userId = isset($context['user_id']) && is_numeric($context['user_id'])
            ? (int) $context['user_id']
            : null;

        $timestamp = $context['timestamp'] ?? now();
        if (! $timestamp instanceof CarbonInterface) {
            $timestamp = now();
        }

        $eventDetails = isset($context['event_details']) && is_array($context['event_details'])
            ? $context['event_details']
            : Arr::except($context, ['user_id', 'timestamp', 'incident_id', 'error_code', 'provider_name', 'source']);

        try {
            $event = Event::query()->create([
                'event_type' => $eventType,
                'user_id' => $userId,
                'timestamp' => $timestamp,
                'event_details' => $eventDetails,
                'incident_id' => isset($context['incident_id']) ? (string) $context['incident_id'] : null,
                'error_code' => isset($context['error_code']) ? (string) $context['error_code'] : null,
                'provider_name' => isset($context['provider_name']) ? (string) $context['provider_name'] : null,
                'source' => isset($context['source']) ? (string) $context['source'] : null,
            ]);
        } catch (Throwable $exception) {
            Log::warning('events.record_failed', [
                'event_type' => $eventType,
                'error' => $exception->getMessage(),
            ]);

            return;
        }

        $event->loadMissing('user');

        try {
            broadcast(new AdminEventRecorded($event));
        } catch (Throwable $exception) {
            Log::warning('events.broadcast_failed', [
                'event_type' => $eventType,
                'event_id' => $event->event_id,
                'error' => $exception->getMessage(),
            ]);
        }

        try {
            $this->processRecordedEvent($event);
        } catch (Throwable $exception) {
            Log::warning('events.rule_processing_failed', [
                'event_type' => $eventType,
                'event_id' => $event->event_id,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function processRecordedEvent(Event $event): void
    {
        if (! (bool) config('rules.async_processing', true)) {
            app(\App\Support\Rules\RuleEngine::class)->processEvent($event);

            return;
        }

        ProcessRecordedEventJob::dispatch($event->id)
            ->onQueue((string) config('rules.queue', 'rules'))
            ->afterCommit();
    }
}
