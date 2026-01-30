<?php

namespace Database\Factories;

use App\Models\Device;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Device>
 */
class DeviceFactory extends Factory
{
    protected $model = Device::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'uid' => 'DEV-' . $this->faker->unique()->numerify('####'),
            'name' => $this->faker->word(),
            'status' => 'active',
            'last_event_at' => null,
            'metadata' => [],
        ];
    }
}
