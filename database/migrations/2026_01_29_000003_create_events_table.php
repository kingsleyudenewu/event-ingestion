<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('device_id')->constrained()->cascadeOnDelete();
            $table->string('event_uid', 100);
            $table->string('type', 50);
            $table->timestamp('occurred_at');
            $table->json('payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            // Critical: Idempotency constraint
            $table->unique(['tenant_id', 'event_uid'], 'events_tenant_event_unique');

            // Query performance indexes
            $table->index(['tenant_id', 'device_id', 'occurred_at']);
            $table->index(['tenant_id', 'type']);
            $table->index('occurred_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
