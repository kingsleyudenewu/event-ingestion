<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListEventsRequest;
use App\Http\Requests\StoreEventRequest;
use App\Models\Event;
use App\Services\EventIngestionService;
use Illuminate\Http\JsonResponse;

class EventController extends Controller
{
    public function __construct(
        private readonly EventIngestionService $ingestionService
    ) {}

    /**
     * List events with optional filters.
     */
    public function index(ListEventsRequest $request): JsonResponse
    {
        $query = Event::query()
            ->where('tenant_id', $request->getTenant()->id)
            ->when($request->validated('device_uid'), fn ($q, $uid) =>
                $q->whereHas('device', fn ($d) => $d->where('uid', $uid)))
            ->when($request->validated('type'), fn ($q, $type) =>
                $q->where('type', $type))
            ->orderBy('occurred_at', 'desc');

        return response()->json([
            'success' => true,
            'data' => $query->paginate(),
        ]);
    }

    /**
     * Store a new event.
     *
     * Idempotent: Returns success for duplicate (tenant_key, event_uid).
     */
    public function store(StoreEventRequest $request): JsonResponse
    {
        $tenant = $request->getTenant();

        $result = $this->ingestionService->ingest(
            tenant: $tenant,
            deviceUid: $request->validated('device_uid'),
            eventUid: $request->validated('event_uid'),
            type: $request->validated('type'),
            occurredAt: $request->validated('occurred_at'),
            payload: $request->validated('payload'),
        );

        return response()->json([
            'success' => true,
            'message' => $result->wasRecentlyCreated
                ? 'Event stored successfully.'
                : 'Event already exists (idempotent).',
            'data' => [
                'event_id' => $result->event->id,
                'event_uid' => $result->event->event_uid,
                'is_new' => $result->wasRecentlyCreated,
            ],
        ], $result->wasRecentlyCreated ? 201 : 200);
    }
}
