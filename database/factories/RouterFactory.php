<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Crypt;
use Vandiza\NetsightCore\Models\Router;

class RouterFactory extends Factory
{
    protected $model = Router::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->company . ' Router',
            'host' => $this->faker->ipv4,
            'api_user' => 'admin',
            'api_port' => 8729,
            'credential_encrypted' => Crypt::encryptString('password123'),
            'routeros_version' => '7.12.1',
            'sync_offset_minutes' => $this->faker->numberBetween(0, 59),
            'status' => 'HEALTHY',
            'last_synced_at' => null,
            'consecutive_sync_failures' => 0,
        ];
    }
}
