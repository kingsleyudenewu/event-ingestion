<?php

namespace App\DTOs;

use App\Models\Event;

readonly class EventIngestionResult
{
    public function __construct(
        public Event $event,
        public bool $wasRecentlyCreated,
    ) {}
}
