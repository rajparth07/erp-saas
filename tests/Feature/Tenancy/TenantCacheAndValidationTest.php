<?php

use App\Domain\Tenancy\Exceptions\MissingTenantContext;
use App\Domain\Tenancy\Support\TenantCache;
use App\Domain\Tenancy\Validation\TenantRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Tests\Fixtures\Tenancy\Models\Widget;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    [$this->a] = Tenancy::tenantWithOwner('alpha');
    [$this->b] = Tenancy::tenantWithOwner('bravo');
    config(['cache.default' => 'array']);
});

it('prefixes cache keys with the tenant and keeps values apart', function (): void {
    Tenancy::as($this->a, fn () => app(TenantCache::class)->put('report', 'A data', 60));

    expect(Tenancy::as($this->a, fn () => app(TenantCache::class)->key('report')))->toBe("t:{$this->a->id}:report")
        ->and(Tenancy::as($this->a, fn () => app(TenantCache::class)->get('report')))->toBe('A data')
        ->and(Tenancy::as($this->b, fn () => app(TenantCache::class)->get('report')))->toBeNull();
});

it('scopes locks to the tenant', function (): void {
    $lockA = Tenancy::as($this->a, fn () => app(TenantCache::class)->lock('sync', 10));
    $lockB = Tenancy::as($this->b, fn () => app(TenantCache::class)->lock('sync', 10));

    expect($lockA->get())->toBeTrue()
        ->and($lockB->get())->toBeTrue();

    $lockA->release();
    $lockB->release();
});

it('builds storage paths inside the tenant folder', function (): void {
    expect(Tenancy::as($this->a, fn () => app(TenantCache::class)->storagePath('/exports/orders.csv')))
        ->toBe("tenants/{$this->a->ulid}/exports/orders.csv");
});

it('refuses cache access without a tenant', function (): void {
    expect(fn () => app(TenantCache::class)->get('report'))->toThrow(MissingTenantContext::class);
});

it('validates exists against the current tenant only', function (): void {
    $own = Tenancy::as($this->a, fn () => Widget::create(['name' => 'mine']));
    $other = Tenancy::as($this->b, fn () => Widget::create(['name' => 'theirs']));

    $passes = fn (int $id) => Tenancy::as($this->a, fn () => Validator::make(
        ['widget_id' => $id],
        ['widget_id' => [TenantRule::exists('fixture_widgets')]],
    )->passes());

    expect($passes($own->id))->toBeTrue()
        ->and($passes($other->id))->toBeFalse();
});

it('validates unique within the current tenant only', function (): void {
    Tenancy::as($this->b, fn () => Widget::create(['name' => 'shared-name']));
    $existing = Tenancy::as($this->a, fn () => Widget::create(['name' => 'taken']));

    $passes = fn (string $name, ?int $ignore = null) => Tenancy::as($this->a, fn () => Validator::make(
        ['name' => $name],
        ['name' => [TenantRule::unique('fixture_widgets', 'name')->ignore($ignore)]],
    )->passes());

    expect($passes('shared-name'))->toBeTrue()
        ->and($passes('taken'))->toBeFalse()
        ->and($passes('taken', $existing->id))->toBeTrue();
});
