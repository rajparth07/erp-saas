<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        // Model events stay on: tenant-owned rows get their tenant_id and ULIDs from them.
        if (app()->environment(['local', 'testing'])) {
            $this->call(LocalTenantSeeder::class);
        }
    }
}
