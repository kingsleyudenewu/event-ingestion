<?php

namespace Database\Factories;

use App\Models\Device;
use App\Models\Event;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Event>
 */
class EventFactory extends Factory
{
    protected $model = Event::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'device_id' => Device::factory(),
            'event_uid' => 'evt_' . $this->faker->unique()->numerify('######'),
            'type' => $this->faker->randomElement(['location', 'heartbeat', 'alert']),
            'occurred_at' => $this->faker->dateTimeBetween('-1 day', 'now'),
            'payload' => [
                'lat' => $this->faker->latitude(),
                'lng' => $this->faker->longitude(),
            ],
            'processed_at' => null,
        ];
    }

    /**
     * Indicate that the event has been processed.
     */
    public function processed(): static
    {
        return $this->state(fn () => ['processed_at' => now()]);
    }
}
