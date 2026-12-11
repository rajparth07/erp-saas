<?php

use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantMembership;
use Database\Seeders\LocalTenantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

it('seeds two separate sample businesses, and can run twice', function (): void {
    $this->seed(LocalTenantSeeder::class);
    $this->seed(LocalTenantSeeder::class);

    $tenants = Tenant::query()->orderBy('slug')->get();

    expect($tenants->pluck('slug')->all())->toBe(['demo-apparel', 'sample-threads']);

    foreach ($tenants as $tenant) {
        expect(Tenancy::as($tenant, fn () => TenantMembership::query()->count()))->toBe(1);
    }
});

it('refuses to run in production', function (): void {
    app()->instance('env', 'production');

    try {
        expect(fn () => app(LocalTenantSeeder::class)->setContainer(app())->__invoke())->toThrow(RuntimeException::class, 'only runs in the local');
        expect(Tenant::query()->count())->toBe(0);
    } finally {
        app()->instance('env', 'testing');
    }
});
