<?php

namespace App\Jobs;

use App\Models\Event;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessEventJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The number of seconds to wait before retrying.
     *
     * @var array<int, int>
     */
    public array $backoff = [10, 60, 300];

    /**
     * Create a new job instance.
     */
    public function __construct(
        public readonly Event $event
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        Log::info('Processing event', [
            'event_id' => $this->event->id,
            'event_uid' => $this->event->event_uid,
            'type' => $this->event->type,
            'tenant_id' => $this->event->tenant_id,
            'device_id' => $this->event->device_id,
        ]);

        // Update device's last_event_at timestamp
        $this->event->device->update([
            'last_event_at' => $this->event->occurred_at,
        ]);

        // Mark event as processed
        $this->event->markAsProcessed();

        Log::info('Event processed successfully', [
            'event_id' => $this->event->id,
            'event_uid' => $this->event->event_uid,
        ]);
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('Event processing failed', [
            'event_id' => $this->event->id,
            'event_uid' => $this->event->event_uid,
            'error' => $exception->getMessage(),
        ]);
    }

    /**
     * Get the tags that should be assigned to the job.
     *
     * @return array<int, string>
     */
    public function tags(): array
    {
        return [
            'event',
            'tenant:' . $this->event->tenant_id,
            'device:' . $this->event->device_id,
            'type:' . $this->event->type,
        ];
    }
}
