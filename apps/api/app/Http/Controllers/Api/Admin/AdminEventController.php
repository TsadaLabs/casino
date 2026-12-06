<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\EventResource;
use App\Models\Event;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AdminEventController extends Controller
{
    public function types(): JsonResponse
    {
        $knownTypes = collect(config('events.known_types', []))
            ->filter(fn ($value): bool => is_string($value) && trim($value) !== '')
            ->map(fn (string $value): string => trim($value));

        $recordedTypes = Event::query()
            ->select('event_type')
            ->distinct()
            ->orderBy('event_type')
            ->pluck('event_type');

        $types = $knownTypes
            ->merge($recordedTypes)
            ->unique()
            ->sort()
            ->values()
            ->map(fn (string $type): array => ['event_type' => $type])
            ->all();

        return response()->json([
            'data' => $types,
        ]);
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'cursor' => ['nullable', 'string'],
            'event_type' => ['nullable', 'string', 'max:128'],
            'user_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $perPage = (int) ($validated['per_page'] ?? 20);

        $eventsQuery = Event::query()
            ->with('user')
            ->orderByDesc('timestamp')
            ->orderByDesc('id');

        if (isset($validated['event_type']) && trim($validated['event_type']) !== '') {
            $eventsQuery->where('event_type', trim($validated['event_type']));
        }

        if (isset($validated['user_id'])) {
            $eventsQuery->where('user_id', (int) $validated['user_id']);
        }

        if (isset($validated['from'])) {
            $eventsQuery->where('timestamp', '>=', $validated['from']);
        }

        if (isset($validated['to'])) {
            $eventsQuery->where('timestamp', '<=', $validated['to']);
        }

        if (isset($validated['search'])) {
            $search = trim($validated['search']);

            if ($search !== '') {
                $eventsQuery->where(function ($query) use ($search): void {
                    if (ctype_digit($search)) {
                        $query->orWhere('id', (int) $search)
                            ->orWhere('user_id', (int) $search);
                    }

                    $query->orWhere('event_id', 'ilike', '%'.$search.'%')
                        ->orWhere('event_type', 'ilike', '%'.$search.'%')
                        ->orWhere('incident_id', 'ilike', '%'.$search.'%')
                        ->orWhere('error_code', 'ilike', '%'.$search.'%')
                        ->orWhere('provider_name', 'ilike', '%'.$search.'%')
                        ->orWhere('source', 'ilike', '%'.$search.'%');
                });
            }
        }

        $events = $eventsQuery->cursorPaginate(
            perPage: $perPage,
            columns: ['*'],
            cursorName: 'cursor',
            cursor: $validated['cursor'] ?? null,
        );

        return EventResource::collection($events);
    }
}
