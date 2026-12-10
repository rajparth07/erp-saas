<?php

use App\Domain\Tenancy\Actions\CreateTenant;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Enums\SequenceKey;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Domain\Tenancy\Models\TenantSequence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

it('creates the business with an active owner membership and every sequence', function (): void {
    $owner = User::factory()->create();

    $tenant = app(CreateTenant::class)->handle('Acme Apparel', 'acme-apparel', $owner);

    expect($tenant->status)->toBe(TenantStatus::Trialing)
        ->and($tenant->ulid)->toHaveLength(26)
        ->and($tenant->timezone)->toBe('Asia/Kolkata')
        ->and($tenant->settings)->toBe([]);

    Tenancy::as($tenant, function () use ($owner): void {
        $membership = TenantMembership::query()->sole();

        expect($membership->user_id)->toBe($owner->id)
            ->and($membership->status)->toBe(MembershipStatus::Active)
            ->and($membership->canUsePortal(Portal::App))->toBeTrue()
            ->and($membership->canUsePortal(Portal::Manufacturer))->toBeFalse()
            ->and(TenantSequence::query()->orderBy('sequence_key')->pluck('sequence_key')->all())
            ->toBe(collect(SequenceKey::cases())->map->value->sort()->values()->all());
    });
});

it('stores timestamps with millisecond precision in UTC', function (): void {
    [$tenant] = Tenancy::tenantWithOwner('alpha');

    $raw = DB::table('tenants')->where('id', $tenant->id)->value('created_at');

    expect($raw)->toMatch('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{3}$/');
});

it('rejects invalid, reserved and duplicate slugs', function (string $slug): void {
    Tenancy::tenantWithOwner('taken');

    expect(fn () => app(CreateTenant::class)->handle('X', $slug, User::factory()->create()))
        ->toThrow(ValidationException::class);
})->with(['Upper', 'has space', '-leading', 'trailing-', 'a', 'app', 'platform', 'warehouse', 'taken']);

it('never reuses the slug of a deleted business', function (): void {
    [$tenant] = Tenancy::tenantWithOwner('gone');
    $tenant->delete();

    expect(fn () => app(CreateTenant::class)->handle('Gone again', 'gone', User::factory()->create()))
        ->toThrow(ValidationException::class);
});

it('creates nothing when a step fails', function (): void {
    $owner = User::factory()->create();
    $before = Tenant::withTrashed()->count();

    TenantSequence::creating(fn () => throw new RuntimeException('disk full'));

    expect(fn () => app(CreateTenant::class)->handle('Half', 'half-made', $owner))->toThrow(RuntimeException::class);
    expect(Tenant::withTrashed()->count())->toBe($before);
});
