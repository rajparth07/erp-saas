<?php

namespace Database\Seeders;

use App\Domain\Tenancy\Actions\CreateTenant;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Two sample businesses for local development and manual isolation checks. Refuses to run outside
 * the local and testing environments. Sign-in passwords come from UserFactory (see README).
 */
class LocalTenantSeeder extends Seeder
{
    public function run(CreateTenant $createTenant): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('LocalTenantSeeder only runs in the local and testing environments.');
        }

        $samples = [
            ['slug' => 'demo-apparel', 'name' => 'Demo Apparel', 'owner' => 'owner@demo-apparel.test'],
            ['slug' => 'sample-threads', 'name' => 'Sample Threads', 'owner' => 'owner@sample-threads.test'],
        ];

        foreach ($samples as $sample) {
            if (Tenant::withTrashed()->where('slug', $sample['slug'])->exists()) {
                continue;
            }

            $owner = User::query()->where('email', $sample['owner'])->first()
                ?? User::factory()->create(['name' => $sample['name'].' Owner', 'email' => $sample['owner']]);

            $createTenant->handle($sample['name'], $sample['slug'], $owner, ['status' => TenantStatus::Active]);
        }
    }
}
