<?php

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Support\MemberRoles;
use App\Domain\Identity\Support\Roles;
use App\Domain\Tenancy\Models\TenantMembership;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Permission;
use Tests\Fixtures\Identity\CheckPermissionJob;
use Tests\Support\Tenancy;

/*
| Regression tests for the milestone 2.3 review findings H1 (roles loaded for one business reused
| in another) and H2 (permission names as gate abilities skipping the record's business check).
*/

uses(RefreshDatabase::class);

beforeEach(function (): void {
    [$this->a, $this->owner] = Tenancy::tenantWithOwner('alpha');
    [$this->b, $this->ownerB] = Tenancy::tenantWithOwner('bravo');

    Tenancy::as($this->b, function (): void {
        $membership = TenantMembership::factory()->for($this->owner)->create();
        MemberRoles::set($membership, Roles::find(SystemRole::CustomerSupport->value));
    });
});

it('answers each business with its own roles on the same user object', function (): void {
    $user = $this->owner->fresh();

    expect(Tenancy::as($this->a, fn () => $user->checkPermissionTo('billing.manage')))->toBeTrue()
        ->and(Tenancy::as($this->b, fn () => $user->checkPermissionTo('billing.manage')))->toBeFalse()
        ->and(Tenancy::as($this->b, fn () => $user->hasRole('business_owner')))->toBeFalse()
        ->and(Tenancy::as($this->b, fn () => $user->roles->pluck('name')->all()))->toBe(['customer_support'])
        ->and($user->checkPermissionTo('billing.manage'))->toBeFalse()
        ->and($user->roles)->toBeEmpty()
        ->and(Tenancy::as($this->a, fn () => $user->checkPermissionTo('billing.manage')))->toBeTrue();
});

it('reloads eager-loaded roles in another business', function (): void {
    $user = Tenancy::as($this->a, fn () => TenantMembership::query()->with('user.roles')->where('user_id', $this->owner->id)->sole()->user);

    expect(Tenancy::as($this->b, fn () => $user->roles->pluck('name')->all()))->toBe(['customer_support']);
});

it('never answers a gate check from a permission name alone', function (): void {
    $foreign = Tenancy::as($this->b, fn () => TenantMembership::query()->where('user_id', $this->ownerB->id)->sole());
    $own = Tenancy::as($this->a, fn () => TenantMembership::query()->where('user_id', $this->owner->id)->sole());
    $gate = Gate::forUser($this->owner->fresh());

    Tenancy::as($this->a, function () use ($gate, $foreign, $own): void {
        expect($gate->allows('team.manage'))->toBeFalse()
            ->and($gate->allows('team.manage', $foreign))->toBeFalse()
            ->and($gate->allows('update', $foreign))->toBeFalse()
            ->and($gate->allows('update', $own))->toBeTrue();
    });
});

it('keeps roles out of the serialised user', function (): void {
    $user = $this->owner->fresh();
    Tenancy::as($this->a, fn () => $user->checkPermissionTo('team.view'));

    expect($user->toArray())->not->toHaveKey('roles')->not->toHaveKey('permissions');
});

it('drops a worker\'s in-memory permission list before each queued job', function (): void {
    $user = Tenancy::memberWithRole($this->a, SystemRole::FinanceManager);
    expect(Tenancy::as($this->a, fn () => $user->fresh()->checkPermissionTo('refunds.approve')))->toBeTrue();

    // Another process removes the permission from the role and clears the shared cache.
    $roleId = Tenancy::as($this->a, fn () => Roles::find('finance_manager')->id);
    $permissionId = Permission::query()->where('name', 'refunds.approve')->value('id');
    DB::table('role_has_permissions')->where(['role_id' => $roleId, 'permission_id' => $permissionId])->delete();
    app('cache')->store()->forget(config('permission.cache.key'));

    // This process still holds the old list in memory...
    expect(Tenancy::as($this->a, fn () => $user->fresh()->checkPermissionTo('refunds.approve')))->toBeTrue();

    // ...until the next queued job starts.
    Queue::connection('sync')->push(new CheckPermissionJob($this->a->id, $user->id));
    expect(CheckPermissionJob::$result)->toBeFalse();
});
