<?php

use App\Domain\Identity\Actions\InviteMember;
use App\Domain\Identity\Actions\SuspendMember;
use App\Domain\Identity\Actions\UpdateMemberAccess;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Support\AccessRules;
use App\Domain\Identity\Support\MemberRoles;
use App\Domain\Identity\Support\Roles;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    [$this->a, $this->owner] = Tenancy::tenantWithOwner('alpha');
});

function membershipOf(User $user): TenantMembership
{
    return TenantMembership::query()->where('user_id', $user->id)->sole();
}

it('never gives a manufacturer member a role with staff-only permissions', function (SystemRole $role): void {
    $user = Tenancy::memberWithRole($this->a, SystemRole::Manufacturer);

    Tenancy::as($this->a, function () use ($user, $role): void {
        expect(fn () => app(UpdateMemberAccess::class)->handle(membershipOf($user), $role->value, [Portal::Manufacturer], $this->owner))
            ->toThrow(ValidationException::class, 'staff-only');

        expect(MemberRoles::of(membershipOf($user))?->name)->toBe(SystemRole::Manufacturer->value);
    });
})->with([SystemRole::BusinessAdmin, SystemRole::QcInspector, SystemRole::ProductionManager, SystemRole::FinanceManager]);

it('never invites a manufacturer member with a staff-only role', function (): void {
    Tenancy::as($this->a, fn () => expect(fn () => app(InviteMember::class)->handle('m@example.test', SystemRole::QcInspector->value, [Portal::Manufacturer], $this->owner))
        ->toThrow(ValidationException::class, 'staff-only'));
});

it('keeps a manufacturer membership on the manufacturer portal', function (): void {
    $maker = Tenancy::memberWithRole($this->a, SystemRole::Manufacturer);

    Tenancy::as($this->a, function () use ($maker): void {
        // Unchanged kind: fine.
        app(UpdateMemberAccess::class)->handle(membershipOf($maker), SystemRole::Manufacturer->value, [Portal::Manufacturer], $this->owner);

        // Manufacturer to staff (review finding M2): refused, with any staff role.
        expect(fn () => app(UpdateMemberAccess::class)->handle(membershipOf($maker), SystemRole::FinanceManager->value, [Portal::App], $this->owner))
            ->toThrow(ValidationException::class, 'manufacturer member can only use the manufacturer portal');
        expect(fn () => app(UpdateMemberAccess::class)->handle(membershipOf($maker), SystemRole::WarehouseStaff->value, [Portal::Warehouse], $this->owner))
            ->toThrow(ValidationException::class, 'manufacturer member can only use the manufacturer portal');

        expect(MemberRoles::of(membershipOf($maker))?->name)->toBe('manufacturer');
    });
});

it('keeps a staff membership off the manufacturer portal', function (): void {
    $user = Tenancy::memberWithRole($this->a, SystemRole::CustomerSupport);

    Tenancy::as($this->a, fn () => expect(fn () => app(UpdateMemberAccess::class)->handle(membershipOf($user), SystemRole::Manufacturer->value, [Portal::Manufacturer], $this->owner))
        ->toThrow(ValidationException::class, 'moved to the manufacturer portal'));
});

it('keeps the manufacturer portal exclusive', function (): void {
    $user = Tenancy::memberWithRole($this->a, SystemRole::Manufacturer);

    Tenancy::as($this->a, fn () => expect(fn () => app(UpdateMemberAccess::class)->handle(membershipOf($user), SystemRole::Manufacturer->value, [Portal::Manufacturer, Portal::App], $this->owner))
        ->toThrow(ValidationException::class, 'only use the manufacturer portal'));
});

it('requires at least one portal', function (): void {
    $user = Tenancy::memberWithRole($this->a, SystemRole::CustomerSupport);

    Tenancy::as($this->a, fn () => expect(fn () => app(UpdateMemberAccess::class)->handle(membershipOf($user), SystemRole::CustomerSupport->value, [], $this->owner))
        ->toThrow(ValidationException::class));
});

it('keeps at least one active Business Owner', function (): void {
    Tenancy::as($this->a, fn () => expect(fn () => AccessRules::assertNotLastOwner(membershipOf($this->owner)))
        ->toThrow(ValidationException::class, 'at least one active Business Owner'));

    $second = Tenancy::memberWithRole($this->a, SystemRole::BusinessOwner);

    Tenancy::as($this->a, function () use ($second): void {
        expect(fn () => AccessRules::assertNotLastOwner(membershipOf($this->owner)))->not->toThrow(Throwable::class);
        app(SuspendMember::class)->handle(membershipOf($this->owner), $second);
        expect(fn () => AccessRules::assertNotLastOwner(membershipOf($second)))
            ->toThrow(ValidationException::class, 'at least one active Business Owner');
    });
});

it('does not let a member suspend themselves', function (): void {
    Tenancy::as($this->a, fn () => expect(fn () => app(SuspendMember::class)->handle(membershipOf($this->owner), $this->owner))
        ->toThrow(ValidationException::class, 'suspend yourself'));
});

it('suspending keeps the role so reactivation restores access', function (): void {
    $user = Tenancy::memberWithRole($this->a, SystemRole::FinanceManager);

    Tenancy::as($this->a, function () use ($user): void {
        app(SuspendMember::class)->handle(membershipOf($user), $this->owner);
        expect(membershipOf($user)->status)->toBe(MembershipStatus::Suspended)
            ->and(MemberRoles::of(membershipOf($user))?->name)->toBe(SystemRole::FinanceManager->value);
    });
});

it('rejects unknown roles', function (): void {
    $user = Tenancy::memberWithRole($this->a, SystemRole::CustomerSupport);

    Tenancy::as($this->a, fn () => expect(fn () => app(UpdateMemberAccess::class)->handle(membershipOf($user), 'super_admin', [Portal::App], $this->owner))
        ->toThrow(ValidationException::class, 'valid role'));

    expect(Tenancy::as($this->a, fn () => Roles::find('super_admin')))->toBeNull();
});
