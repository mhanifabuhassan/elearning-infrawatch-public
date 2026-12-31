<?php

namespace Database\Seeders;

use App\Models\Server;
use Illuminate\Database\Seeder;

class MockInventorySeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing') || config('monitoring.mode') !== 'mock') {
            throw new \LogicException('Local mock mode required.');
        }

        foreach (['demo-web' => 'Learning portal', 'demo-db' => 'Course database', 'demo-worker' => 'Task worker', 'demo-cache' => 'Session cache', 'demo-media' => 'Media library'] as $target => $name) {
            Server::firstOrCreate(['target' => $target], [
                'name' => $name, 'enabled' => true, 'environment' => $target === 'demo-cache' ? 'Staging' : 'Production',
            ]);
        }
    }
}
