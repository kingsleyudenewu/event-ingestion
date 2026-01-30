<?php

namespace Tests\Feature\Api;

use App\Jobs\ProcessEventJob;
use App\Models\Device;
use App\Models\Event;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EventIngestionTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create([
            'key' => 'acme',
            'name' => 'Acme Corp',
            'is_active' => true,
        ]);
    }

    public function test_can_store_new_event(): void
    {
        Queue::fake();

        $payload = [
            'tenant_key' => 'acme',
            'device_uid' => 'DEV-001',
            'event_uid' => 'evt_000001',
            'type' => 'location',
            'occurred_at' => '2026-01-28T08:12:11Z',
            'payload' => [
                'lat' => 48.1486,
                'lng' => 17.1077,
                'accuracy' => 12,
            ],
        ];

        $response = $this->postJson('/api/v1/events', $payload);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'data' => [
                    'event_uid' => 'evt_000001',
                    'is_new' => true,
                ],
            ]);

        $this->assertDatabaseHas('events', [
            'event_uid' => 'evt_000001',
            'type' => 'location',
        ]);

        $this->assertDatabaseHas('devices', [
            'uid' => 'DEV-001',
        ]);

        Queue::assertPushed(ProcessEventJob::class);
    }

    public function test_duplicate_event_returns_success_idempotent(): void
    {
        Queue::fake();

        $device = Device::factory()->create([
            'tenant_id' => $this->tenant->id,
            'uid' => 'DEV-001',
        ]);

        Event::factory()->create([
            'tenant_id' => $this->tenant->id,
            'device_id' => $device->id,
            'event_uid' => 'evt_000001',
        ]);

        $payload = [
            'tenant_key' => 'acme',
            'device_uid' => 'DEV-001',
            'event_uid' => 'evt_000001',
            'type' => 'location',
            'occurred_at' => '2026-01-28T08:12:11Z',
            'payload' => ['lat' => 48.1486, 'lng' => 17.1077],
        ];

        $response = $this->postJson('/api/v1/events', $payload);

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [
                    'is_new' => false,
                ],
            ]);

        // Should not dispatch job for duplicate
        Queue::assertNotPushed(ProcessEventJob::class);
    }

    public function test_rejects_invalid_tenant(): void
    {
        $payload = [
            'tenant_key' => 'nonexistent',
            'device_uid' => 'DEV-001',
            'event_uid' => 'evt_000001',
            'type' => 'location',
            'occurred_at' => '2026-01-28T08:12:11Z',
            'payload' => ['lat' => 48.1486, 'lng' => 17.1077],
        ];

        $response = $this->postJson('/api/v1/events', $payload);

        $response->assertStatus(422)
            ->assertJsonPath('errors.tenant_key.0', 'Invalid or inactive tenant.');
    }

    public function test_rejects_future_event(): void
    {
        $payload = [
            'tenant_key' => 'acme',
            'device_uid' => 'DEV-001',
            'event_uid' => 'evt_000001',
            'type' => 'location',
            'occurred_at' => now()->addDay()->toIso8601String(),
            'payload' => ['lat' => 48.1486, 'lng' => 17.1077],
        ];

        $response = $this->postJson('/api/v1/events', $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['occurred_at']);
    }

    public function test_validates_required_fields(): void
    {
        $response = $this->postJson('/api/v1/events', []);

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'tenant_key',
                'device_uid',
                'event_uid',
                'type',
                'occurred_at',
                'payload',
            ]);
    }

    public function test_inactive_tenant_is_rejected(): void
    {
        $this->tenant->update(['is_active' => false]);

        $payload = [
            'tenant_key' => 'acme',
            'device_uid' => 'DEV-001',
            'event_uid' => 'evt_000001',
            'type' => 'location',
            'occurred_at' => '2026-01-28T08:12:11Z',
            'payload' => ['lat' => 48.1486, 'lng' => 17.1077],
        ];

        $response = $this->postJson('/api/v1/events', $payload);

        $response->assertStatus(422)
            ->assertJsonPath('errors.tenant_key.0', 'Invalid or inactive tenant.');
    }

    public function test_rejects_invalid_event_type(): void
    {
        $payload = [
            'tenant_key' => 'acme',
            'device_uid' => 'DEV-001',
            'event_uid' => 'evt_000001',
            'type' => 'invalid type with spaces',
            'occurred_at' => '2026-01-28T08:12:11Z',
            'payload' => ['lat' => 48.1486, 'lng' => 17.1077],
        ];

        $response = $this->postJson('/api/v1/events', $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['type']);
    }

    // ==================== Event Listing Tests ====================

    public function test_can_list_events_for_tenant(): void
    {
        $device = Device::factory()->create([
            'tenant_id' => $this->tenant->id,
            'uid' => 'DEV-001',
        ]);

        Event::factory()->count(3)->create([
            'tenant_id' => $this->tenant->id,
            'device_id' => $device->id,
        ]);

        $response = $this->getJson('/api/v1/events?tenant_key=acme');

        $response->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonCount(3, 'data.data')
            ->assertJsonStructure([
                'success',
                'data' => [
                    'data' => [
                        '*' => ['id', 'event_uid', 'type', 'occurred_at', 'payload'],
                    ],
                    'current_page',
                    'per_page',
                    'total',
                ],
            ]);
    }

    public function test_list_events_filters_by_device_uid(): void
    {
        $device1 = Device::factory()->create([
            'tenant_id' => $this->tenant->id,
            'uid' => 'DEV-001',
        ]);
        $device2 = Device::factory()->create([
            'tenant_id' => $this->tenant->id,
            'uid' => 'DEV-002',
        ]);

        Event::factory()->count(2)->create([
            'tenant_id' => $this->tenant->id,
            'device_id' => $device1->id,
        ]);
        Event::factory()->count(3)->create([
            'tenant_id' => $this->tenant->id,
            'device_id' => $device2->id,
        ]);

        $response = $this->getJson('/api/v1/events?tenant_key=acme&device_uid=DEV-001');

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data.data');
    }

    public function test_list_events_filters_by_type(): void
    {
        $device = Device::factory()->create([
            'tenant_id' => $this->tenant->id,
            'uid' => 'DEV-001',
        ]);

        Event::factory()->count(2)->create([
            'tenant_id' => $this->tenant->id,
            'device_id' => $device->id,
            'type' => 'location',
        ]);
        Event::factory()->count(3)->create([
            'tenant_id' => $this->tenant->id,
            'device_id' => $device->id,
            'type' => 'heartbeat',
        ]);

        $response = $this->getJson('/api/v1/events?tenant_key=acme&type=location');

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data.data');
    }

    public function test_list_events_sorted_by_occurred_at_descending(): void
    {
        $device = Device::factory()->create([
            'tenant_id' => $this->tenant->id,
            'uid' => 'DEV-001',
        ]);

        $oldEvent = Event::factory()->create([
            'tenant_id' => $this->tenant->id,
            'device_id' => $device->id,
            'occurred_at' => '2026-01-01T00:00:00Z',
        ]);
        $newEvent = Event::factory()->create([
            'tenant_id' => $this->tenant->id,
            'device_id' => $device->id,
            'occurred_at' => '2026-01-28T00:00:00Z',
        ]);

        $response = $this->getJson('/api/v1/events?tenant_key=acme');

        $response->assertStatus(200);
        $data = $response->json('data.data');
        $this->assertEquals($newEvent->id, $data[0]['id']);
        $this->assertEquals($oldEvent->id, $data[1]['id']);
    }

    public function test_list_events_rejects_invalid_tenant(): void
    {
        $response = $this->getJson('/api/v1/events?tenant_key=nonexistent');

        $response->assertStatus(422)
            ->assertJsonPath('errors.tenant_key.0', 'Invalid or inactive tenant.');
    }

    public function test_list_events_requires_tenant_key(): void
    {
        $response = $this->getJson('/api/v1/events');

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['tenant_key']);
    }

    public function test_list_events_returns_empty_when_no_events(): void
    {
        $response = $this->getJson('/api/v1/events?tenant_key=acme');

        $response->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonCount(0, 'data.data');
    }

    public function test_list_events_isolates_tenant_data(): void
    {
        $otherTenant = Tenant::factory()->create(['key' => 'other']);
        $device = Device::factory()->create([
            'tenant_id' => $otherTenant->id,
            'uid' => 'DEV-001',
        ]);
        Event::factory()->count(5)->create([
            'tenant_id' => $otherTenant->id,
            'device_id' => $device->id,
        ]);

        $response = $this->getJson('/api/v1/events?tenant_key=acme');

        $response->assertStatus(200)
            ->assertJsonCount(0, 'data.data');
    }
}
