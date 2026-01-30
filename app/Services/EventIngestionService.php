<?php

namespace App\Services;

use App\DTOs\EventIngestionResult;
use App\Jobs\ProcessEventJob;
use App\Models\Device;
use App\Models\Event;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EventIngestionService
{
    /**
     * Ingest an event with idempotency guarantee.
     */
    public function ingest(
        Tenant $tenant,
        string $deviceUid,
        string $eventUid,
        string $type,
        string $occurredAt,
        array $payload,
    ): EventIngestionResult {
        return DB::transaction(function () use (
            $tenant, $deviceUid, $eventUid, $type, $occurredAt, $payload
        ) {
            // Get or create device
            $device = Device::findOrCreateForTenant($tenant, $deviceUid);

            // Idempotent event creation
            $event = Event::firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'event_uid' => $eventUid,
                ],
                [
                    'device_id' => $device->id,
                    'type' => $type,
                    'occurred_at' => Carbon::parse($occurredAt),
                    'payload' => $payload,
                ]
            );

            $wasRecentlyCreated = $event->wasRecentlyCreated;

            // Only dispatch job for new events
            if ($wasRecentlyCreated) {
                ProcessEventJob::dispatch($event);

                Log::info('Event ingested', [
                    'tenant' => $tenant->key,
                    'device' => $deviceUid,
                    'event' => $eventUid,
                    'type' => $type,
                ]);
            } else {
                Log::debug('Duplicate event ignored', [
                    'tenant' => $tenant->key,
                    'event' => $eventUid,
                ]);
            }

            return new EventIngestionResult($event, $wasRecentlyCreated);
        });
    }
}
