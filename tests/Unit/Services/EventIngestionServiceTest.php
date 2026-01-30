<?php

namespace Tests\Unit\Services;

use App\Jobs\ProcessEventJob;
use App\Models\Tenant;
use App\Services\EventIngestionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EventIngestionServiceTest extends TestCase
{
    use RefreshDatabase;

    private EventIngestionService $service;
    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new EventIngestionService();
        $this->tenant = Tenant::factory()->create(['key' => 'test']);
    }

    public function test_creates_device_if_not_exists(): void
    {
        Queue::fake();

        $result = $this->service->ingest(
            tenant: $this->tenant,
            deviceUid: 'NEW-DEVICE',
            eventUid: 'evt_001',
            type: 'location',
            occurredAt: '2026-01-28T08:00:00Z',
            payload: ['lat' => 0, 'lng' => 0],
        );

        $this->assertTrue($result->wasRecentlyCreated);
        $this->assertDatabaseHas('devices', [
            'tenant_id' => $this->tenant->id,
            'uid' => 'NEW-DEVICE',
        ]);
    }

    public function test_dispatches_job_for_new_event(): void
    {
        Queue::fake();

        $result = $this->service->ingest(
            tenant: $this->tenant,
            deviceUid: 'DEV-001',
            eventUid: 'evt_001',
            type: 'location',
            occurredAt: '2026-01-28T08:00:00Z',
            payload: ['lat' => 0, 'lng' => 0],
        );

        $this->assertTrue($result->wasRecentlyCreated);
        Queue::assertPushed(ProcessEventJob::class);
    }

    public function test_does_not_dispatch_job_for_duplicate(): void
    {
        Queue::fake();

        // First ingestion
        $this->service->ingest(
            tenant: $this->tenant,
            deviceUid: 'DEV-001',
            eventUid: 'evt_001',
            type: 'location',
            occurredAt: '2026-01-28T08:00:00Z',
            payload: ['lat' => 0, 'lng' => 0],
        );

        Queue::fake(); // Reset queue

        // Duplicate ingestion
        $result = $this->service->ingest(
            tenant: $this->tenant,
            deviceUid: 'DEV-001',
            eventUid: 'evt_001',
            type: 'location',
            occurredAt: '2026-01-28T08:00:00Z',
            payload: ['lat' => 0, 'lng' => 0],
        );

        $this->assertFalse($result->wasRecentlyCreated);
        Queue::assertNotPushed(ProcessEventJob::class);
    }

    public function test_reuses_existing_device(): void
    {
        Queue::fake();

        // First event creates device
        $this->service->ingest(
            tenant: $this->tenant,
            deviceUid: 'DEV-001',
            eventUid: 'evt_001',
            type: 'location',
            occurredAt: '2026-01-28T08:00:00Z',
            payload: ['lat' => 0, 'lng' => 0],
        );

        // Second event with same device
        $result = $this->service->ingest(
            tenant: $this->tenant,
            deviceUid: 'DEV-001',
            eventUid: 'evt_002',
            type: 'heartbeat',
            occurredAt: '2026-01-28T09:00:00Z',
            payload: ['battery' => 80],
        );

        $this->assertTrue($result->wasRecentlyCreated);
        $this->assertDatabaseCount('devices', 1);
        $this->assertDatabaseCount('events', 2);
    }
}
