<?php

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Support\MemberRoles;
use App\Domain\Identity\Support\PermissionCatalogue;
use App\Domain\Identity\Support\Roles;
use App\Domain\Tenancy\Exceptions\TenantMismatch;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Domain\Tenancy\Support\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    [$this->a, $this->ownerA] = Tenancy::tenantWithOwner('alpha');
    [$this->b, $this->ownerB] = Tenancy::tenantWithOwner('bravo');
});

it('seeds the ten default roles for every new business, with the owner as Business Owner', function (): void {
    Tenancy::as($this->a, function (): void {
        expect(Roles::all()->pluck('name')->sort()->values()->all())
            ->toBe(collect(SystemRole::cases())->map->value->sort()->values()->all());

        $owner = TenantMembership::query()->where('user_id', $this->ownerA->id)->sole();
        expect(MemberRoles::of($owner)?->name)->toBe(SystemRole::BusinessOwner->value);

        foreach (SystemRole::cases() as $role) {
            expect(Roles::find($role->value)?->permissions->pluck('name')->sort()->values()->all())
                ->toBe(collect($role->permissions())->sort()->values()->all());
        }
    });
});

it('keeps each business\'s roles separate', function (): void {
    $roleA = Tenancy::as($this->a, fn () => Roles::find(SystemRole::BusinessAdmin->value));
    $roleB = Tenancy::as($this->b, fn () => Roles::find(SystemRole::BusinessAdmin->value));

    expect($roleA->id)->not->toBe($roleB->id)
        ->and($roleA->tenant_id)->toBe($this->a->id)
        ->and($roleB->tenant_id)->toBe($this->b->id);
});

it('answers permission checks only for the current business', function (): void {
    $fresh = fn () => $this->ownerA->fresh();

    expect(Tenancy::as($this->a, fn () => $fresh()->checkPermissionTo('team.manage')))->toBeTrue()
        ->and(Tenancy::as($this->b, fn () => $fresh()->checkPermissionTo('team.manage')))->toBeFalse()
        ->and($fresh()->checkPermissionTo('team.manage'))->toBeFalse();
});

it('gives a member of two businesses each business\'s role there only', function (): void {
    $user = Tenancy::memberWithRole($this->a, SystemRole::FinanceManager);
    Tenancy::as($this->b, function () use ($user): void {
        $membership = TenantMembership::factory()->for($user)->create();
        MemberRoles::set($membership, Roles::find(SystemRole::CustomerSupport->value));
    });

    expect(Tenancy::as($this->a, fn () => $user->fresh()->checkPermissionTo('refunds.approve')))->toBeTrue()
        ->and(Tenancy::as($this->b, fn () => $user->fresh()->checkPermissionTo('refunds.approve')))->toBeFalse()
        ->and(Tenancy::as($this->b, fn () => $user->fresh()->checkPermissionTo('returns.create')))->toBeTrue();
});

it('refuses to switch business through the permission package', function (): void {
    expect(fn () => app(PermissionRegistrar::class)->setPermissionsTeamId($this->a->id))->toThrow(LogicException::class);

    Tenancy::as($this->a, fn () => app(PermissionRegistrar::class)->setPermissionsTeamId($this->a->id));
    expect(app(TenantContext::class)->has())->toBeFalse();
});

it('cannot assign another business\'s role to a member', function (): void {
    $roleB = Tenancy::as($this->b, fn () => Roles::find(SystemRole::BusinessAdmin->value));

    Tenancy::as($this->a, function () use ($roleB): void {
        $membership = TenantMembership::factory()->create();

        expect(fn () => MemberRoles::set($membership, $roleB))->toThrow(LogicException::class);
    });
});

it('cannot create a role for another business or move one', function (): void {
    Tenancy::as($this->a, function (): void {
        expect(fn () => Role::query()->create(['name' => 'x', 'guard_name' => 'web', 'tenant_id' => $this->b->id]))
            ->toThrow(TenantMismatch::class);

        $role = Roles::find(SystemRole::QcInspector->value);
        $role->tenant_id = $this->b->id;
        expect(fn () => $role->save())->toThrow(TenantMismatch::class);
    });
});

it('flags the six staff-only permissions from the architecture, and the manufacturer role holds none', function (): void {
    expect(PermissionCatalogue::staffOnly())->toContain(
        'production.qc.approve', 'production.impacts.decide', 'production.reallocation.approve',
        'returned_stock.apply', 'refunds.approve', 'reconciliation.manual_match', 'customers.view_pii',
    );

    $staffOnlyInManufacturer = array_filter(SystemRole::Manufacturer->permissions(), fn ($p) => PermissionCatalogue::isStaffOnly($p));
    expect($staffOnlyInManufacturer)->toBe([]);
});

it('only references catalogue permissions in the default roles', function (): void {
    foreach (SystemRole::cases() as $role) {
        foreach ($role->permissions() as $permission) {
            expect(PermissionCatalogue::exists($permission))->toBeTrue("{$role->value}: {$permission}");
        }
    }
});
