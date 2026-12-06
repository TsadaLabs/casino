<?php

namespace App\Events;

use App\Models\Event;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AdminEventRecorded implements ShouldBroadcastNow
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    public function __construct(
        public Event $event,
    ) {
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel('dashboard.events')];
    }

    public function broadcastAs(): string
    {
        return 'admin.event.recorded';
    }

    public function broadcastWith(): array
    {
        return [
            'event' => [
                'id' => $this->event->id,
                'event_id' => $this->event->event_id,
                'event_type' => $this->event->event_type,
                'user_id' => $this->event->user_id,
                'user_email' => $this->event->user?->email,
                'timestamp' => $this->event->timestamp?->toISOString(),
                'event_details' => $this->event->event_details,
                'incident_id' => $this->event->incident_id,
                'error_code' => $this->event->error_code,
                'provider_name' => $this->event->provider_name,
                'source' => $this->event->source,
                'created_at' => $this->event->created_at?->toISOString(),
                'updated_at' => $this->event->updated_at?->toISOString(),
            ],
        ];
    }
}
