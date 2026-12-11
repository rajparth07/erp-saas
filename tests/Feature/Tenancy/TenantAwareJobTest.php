<?php

use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Exceptions\MissingTenantContext;
use App\Domain\Tenancy\Exceptions\TenantInaccessible;
use App\Domain\Tenancy\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\Tenancy\Jobs\RecordTenantJob;
use Tests\Fixtures\Tenancy\Models\Widget;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    RecordTenantJob::$runs = [];

    [$this->a] = Tenancy::tenantWithOwner('alpha');
    [$this->b] = Tenancy::tenantWithOwner('bravo');

    Tenancy::as($this->a, fn () => Widget::create(['name' => 'a-1']));
    Tenancy::as($this->b, fn () => Widget::create(['name' => 'b-1']));
});

it('cannot be created without a tenant context', function (): void {
    expect(fn () => new RecordTenantJob('orphan'))->toThrow(MissingTenantContext::class);
});

it('runs as the tenant it was dispatched for and leaves no context behind', function (): void {
    Tenancy::as($this->a, fn () => RecordTenantJob::dispatchSync('a'));
    Tenancy::as($this->b, fn () => RecordTenantJob::dispatchSync('b'));

    expect(RecordTenantJob::$runs)->toBe([
        ['label' => 'a', 'tenant_id' => $this->a->id, 'widgets' => ['a-1']],
        ['label' => 'b', 'tenant_id' => $this->b->id, 'widgets' => ['b-1']],
    ])->and(app(TenantContext::class)->has())->toBeFalse();
});

it('restores the dispatching tenant after a synchronous job for another tenant', function (): void {
    $job = Tenancy::as($this->b, fn () => new RecordTenantJob('b'));

    $after = Tenancy::as($this->a, function () use ($job): int {
        dispatch_sync($job);

        return app(TenantContext::class)->id();
    });

    expect($after)->toBe($this->a->id)
        ->and(RecordTenantJob::$runs[0]['tenant_id'])->toBe($this->b->id);
});

it('clears the context when a job fails', function (): void {
    expect(fn () => Tenancy::as($this->a, fn () => RecordTenantJob::dispatchSync('boom', fail: true)))
        ->toThrow(RuntimeException::class);

    expect(app(TenantContext::class)->has())->toBeFalse();
});

it('does not run jobs for a suspended business', function (): void {
    $job = Tenancy::as($this->a, fn () => new RecordTenantJob('a'));
    $this->a->update(['status' => TenantStatus::Suspended]);

    expect(fn () => dispatch_sync($job))->toThrow(TenantInaccessible::class);
    expect(RecordTenantJob::$runs)->toBe([]);
});

it('keeps tenants apart in a long-running queue worker, including after a failed job', function (): void {
    config(['queue.default' => 'database']);

    Tenancy::as($this->a, fn () => RecordTenantJob::dispatch('a1'));
    Tenancy::as($this->b, fn () => RecordTenantJob::dispatch('b-fails', fail: true));
    Tenancy::as($this->a, fn () => RecordTenantJob::dispatch('a2'));
    Tenancy::as($this->b, fn () => RecordTenantJob::dispatch('b2'));

    $this->artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--sleep' => 0])->assertSuccessful();

    expect(collect(RecordTenantJob::$runs)->map(fn ($run) => [$run['label'], $run['tenant_id'], $run['widgets']])->all())->toBe([
        ['a1', $this->a->id, ['a-1']],
        ['b-fails', $this->b->id, ['b-1']],
        ['a2', $this->a->id, ['a-1']],
        ['b2', $this->b->id, ['b-1']],
    ]);

    expect(DB::table('failed_jobs')->count())->toBe(1)
        ->and(DB::table('jobs')->count())->toBe(0)
        ->and(app(TenantContext::class)->has())->toBeFalse();
});
