<?php

namespace Tests\Unit\Jobs;

use App\Jobs\ProcessEventJob;
use App\Models\Device;
use App\Models\Event;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProcessEventJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_updates_device_last_event_at(): void
    {
        $tenant = Tenant::factory()->create();
        $device = Device::factory()->create([
            'tenant_id' => $tenant->id,
            'last_event_at' => null,
        ]);
        $event = Event::factory()->create([
            'tenant_id' => $tenant->id,
            'device_id' => $device->id,
            'occurred_at' => '2026-01-28T08:00:00Z',
        ]);

        $job = new ProcessEventJob($event);
        $job->handle();

        $device->refresh();
        $this->assertNotNull($device->last_event_at);
        $this->assertEquals('2026-01-28 08:00:00', $device->last_event_at->format('Y-m-d H:i:s'));
    }

    public function test_marks_event_as_processed(): void
    {
        $tenant = Tenant::factory()->create();
        $device = Device::factory()->create(['tenant_id' => $tenant->id]);
        $event = Event::factory()->create([
            'tenant_id' => $tenant->id,
            'device_id' => $device->id,
            'processed_at' => null,
        ]);

        $job = new ProcessEventJob($event);
        $job->handle();

        $event->refresh();
        $this->assertNotNull($event->processed_at);
    }

    public function test_job_has_correct_tags(): void
    {
        $tenant = Tenant::factory()->create();
        $device = Device::factory()->create(['tenant_id' => $tenant->id]);
        $event = Event::factory()->create([
            'tenant_id' => $tenant->id,
            'device_id' => $device->id,
            'type' => 'location',
        ]);

        $job = new ProcessEventJob($event);
        $tags = $job->tags();

        $this->assertContains('event', $tags);
        $this->assertContains('tenant:' . $tenant->id, $tags);
        $this->assertContains('device:' . $device->id, $tags);
        $this->assertContains('type:location', $tags);
    }
}
