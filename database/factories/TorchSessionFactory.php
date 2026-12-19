<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Vandiza\NetsightCore\Models\Router;
use Vandiza\NetsightCore\Models\StaffNoc;
use Vandiza\NetsightCore\Models\TorchSession;

class TorchSessionFactory extends Factory
{
    protected $model = TorchSession::class;

    public function definition(): array
    {
        return [
            'router_id' => Router::factory(),
            'username' => $this->faker->userName,
            'session_id_snapshot' => $this->faker->uuid,
            'dynamic_interface' => '<pppoe-test>',
            'initiated_by' => StaffNoc::factory(),
            'tag' => 'torch-' . bin2hex(random_bytes(8)),
            'status' => 'RUNNING',
            'auto_cleanup' => false,
            'started_at' => now(),
        ];
    }
}
