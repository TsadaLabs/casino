<?php

namespace Tests\Contracts;

use App\Events\AdminEventRecorded;
use App\Jobs\ProcessRecordedEventJob;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event as Events;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;
use Tests\Traits\RefreshAllDatabases;

abstract class WriteContractCase extends TestCase
{
    use CommittedFixtures, RefreshAllDatabases {
        CommittedFixtures::beginDatabaseTransaction insteadof RefreshAllDatabases;
        CommittedFixtures::beforeRefreshingDatabase insteadof RefreshAllDatabases;
    }

    protected function fakeDeliveries(): void
    {
        DB::statement('CREATE TABLE event_deliveries (event_id bigint REFERENCES events(id), kind text NOT NULL, PRIMARY KEY(event_id,kind))');
        Queue::fake([ProcessRecordedEventJob::class]);
        Events::fake([AdminEventRecorded::class]);
    }

    protected function deliveryIntents(): array
    {
        if (getenv('WRITE_TEST_TARGET') === 'go') {
            $deliveries = DB::table('event_deliveries')->orderBy('event_id')->orderBy('kind')->get()->map(fn ($row) => [$row->event_id, $row->kind])->all();
        } else {
            $deliveries = [];
            foreach (Events::dispatched(AdminEventRecorded::class) as $record) {
                $deliveries[] = [$record[0]->event->id, 'broadcast'];
            }
            foreach (Queue::pushed(ProcessRecordedEventJob::class) as $job) {
                $deliveries[] = [(new \ReflectionProperty($job, 'eventId'))->getValue($job), $job->queue];
            }
            sort($deliveries);
        }

        return $deliveries;
    }

    protected function committedIntents(bool $insufficient): array
    {
        // Queue and event fakes observe PHP's attempted dispatch inside a rolled-back transaction.
        $positions = array_flip(\App\Models\Event::orderBy('id')->pluck('id')->all());
        $intents = [];
        $rolledBack = [];
        foreach ($this->deliveryIntents() as [$id,$kind]) {
            if (isset($positions[$id])) {
                $intents[] = [$positions[$id], $kind];
            } else {
                $rolledBack[] = $kind;
            }
        }
        if ($insufficient && getenv('WRITE_TEST_TARGET') === 'laravel') {
            $this->assertSame(['broadcast', 'rules'], $rolledBack);
        } else {
            $this->assertSame([], $rolledBack);
        }

        return $intents;
    }
}
