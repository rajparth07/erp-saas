<?php

use App\Domain\Audit\Actions\RecordAudit;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Support\Actor;
use App\Domain\Audit\Support\AuditLogs;
use App\Domain\Identity\Actions\AcceptInvitation;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Support\Roles;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    [$this->a, $this->owner] = Tenancy::tenantWithOwner('alpha');
    [$this->b, $this->ownerB] = Tenancy::tenantWithOwner('bravo');
    $this->confirmed = ['auth.password_confirmed_at' => time()];
    // Turning on the business's 2FA rule needs 2FA on the owner's own account.
    $this->owner->forceFill(['two_factor_confirmed_at' => now()])->save();
});

it('gives audit.view to the Owner and Admin roles only by default', function (): void {
    Tenancy::as($this->a, function (): void {
        foreach (SystemRole::cases() as $role) {
            $has = Roles::find($role->value)?->permissions->pluck('name')->contains('audit.view');

            expect($has)->toBe(in_array($role, [SystemRole::BusinessOwner, SystemRole::BusinessAdmin], true), $role->value);
        }
    });
});

it('lists the business\'s activity, newest first, with the actor\'s name', function (): void {
    $this->actingAs($this->owner)->withSession($this->confirmed)
        ->post('/app/alpha/team/invitations', ['email' => 'new@example.com', 'role' => 'customer_support', 'portal_access' => ['app']]);
    $this->put('/app/alpha/settings/security', ['require_two_factor' => true]);

    $this->get('/app/alpha/activity')->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('app/activity/index')
        ->has('entries', 2)
        ->where('entries.0.event', 'settings.security_changed')
        ->where('entries.0.actor', $this->owner->name)
        ->where('entries.0.new', ['require_two_factor' => true])
        ->where('entries.1.event', 'team.invitation_sent')
        ->where('entries.1.label', 'Invitation sent'));
});

it('never shows another business\'s entries or platform events', function (): void {
    Tenancy::as($this->b, fn () => app(RecordAudit::class)->handle(AuditEvent::MemberSuspended, actor: Actor::system()));
    Tenancy::as($this->a, fn () => app(RecordAudit::class)->handle(AuditEvent::LoginFailed, actor: Actor::system(), platform: true));
    Tenancy::as($this->a, fn () => app(RecordAudit::class)->handle(AuditEvent::MemberReactivated, actor: Actor::system()));

    $this->actingAs($this->owner)->get('/app/alpha/activity')->assertInertia(fn (Assert $page) => $page
        ->has('entries', 1)
        ->where('entries.0.event', 'team.member_reactivated')
        ->where('entries.0.actor', 'System'));
});

it('filters by event', function (): void {
    Tenancy::as($this->a, function (): void {
        app(RecordAudit::class)->handle(AuditEvent::MemberSuspended, actor: Actor::system());
        app(RecordAudit::class)->handle(AuditEvent::MemberReactivated, actor: Actor::system());
    });

    $this->actingAs($this->owner)->get('/app/alpha/activity?event=team.member_suspended')->assertInertia(fn (Assert $page) => $page
        ->has('entries', 1)
        ->where('filters.event', 'team.member_suspended')
        ->has('events', 2));

    $this->get('/app/alpha/activity?event=bogus')->assertSessionHasErrors('event');
});

it('pages through long histories', function (): void {
    Tenancy::as($this->a, function (): void {
        foreach (range(1, 55) as $ignored) {
            app(RecordAudit::class)->handle(AuditEvent::MemberSuspended, actor: Actor::system());
        }
    });

    $first = $this->actingAs($this->owner)->get('/app/alpha/activity');
    $first->assertInertia(fn (Assert $page) => $page->has('entries', 50)->where('previous', null)->whereNot('next', null));

    $next = $first->viewData('page')['props']['next'];
    $this->get($next)->assertInertia(fn (Assert $page) => $page->has('entries', 5));
});

it('is refused without audit.view and hidden from their menu', function (): void {
    $finance = Tenancy::memberWithRole($this->a, SystemRole::FinanceManager);

    $this->actingAs($finance)->get('/app/alpha/activity')->assertForbidden();
    $this->get('/app/alpha')->assertInertia(fn (Assert $page) => $page
        ->where('portal.navigation', fn ($items) => collect($items)->pluck('title')->doesntContain('Activity')));

    $this->actingAs($this->owner)->get('/app/alpha')->assertInertia(fn (Assert $page) => $page
        ->where('portal.navigation', fn ($items) => collect($items)->pluck('title')->contains('Activity')));
});

it('records team changes with before and after values', function (): void {
    $member = Tenancy::memberWithRole($this->a, SystemRole::CustomerSupport);
    $membershipId = Tenancy::as($this->a, fn () => TenantMembership::query()->where('user_id', $member->id)->value('id'));

    $this->actingAs($this->owner)->withSession($this->confirmed);
    $this->put("/app/alpha/team/members/{$membershipId}", ['role' => 'finance_manager', 'portal_access' => ['app']])->assertSessionHasNoErrors();
    $this->post("/app/alpha/team/members/{$membershipId}/suspend")->assertSessionHasNoErrors();
    $this->post("/app/alpha/team/members/{$membershipId}/reactivate")->assertSessionHasNoErrors();

    $entries = Tenancy::as($this->a, fn () => AuditLogs::forCurrentBusiness()->orderBy('id')->get());

    expect($entries->pluck('event')->all())->toBe(['team.member_access_changed', 'team.member_suspended', 'team.member_reactivated'])
        ->and($entries[0]->old_values)->toBe(['role' => 'customer_support', 'portal_access' => ['app']])
        ->and($entries[0]->new_values)->toBe(['role' => 'finance_manager', 'portal_access' => ['app']])
        ->and($entries->pluck('actor_id')->unique()->all())->toBe([$this->owner->id]);
});

it('records invitations being revoked and accepted', function (): void {
    $this->actingAs($this->owner)->withSession($this->confirmed)
        ->post('/app/alpha/team/invitations', ['email' => 'first@example.com', 'role' => 'customer_support', 'portal_access' => ['app']]);
    $invitation = Tenancy::as($this->a, fn () => Invitation::query()->firstOrFail());
    $this->delete("/app/alpha/team/invitations/{$invitation->id}");

    $token = 'accept-token-'.bin2hex(random_bytes(8));
    $pending = Tenancy::as($this->a, fn () => Invitation::query()->create([
        'email' => 'joiner@example.com', 'role_name' => 'customer_support', 'portal_access' => ['app'],
        'token_hash' => Invitation::hashToken($token), 'invited_by' => $this->owner->id, 'expires_at' => now()->addDay(),
    ]));
    $joiner = User::factory()->create(['email' => 'joiner@example.com']);
    app(AcceptInvitation::class)->handle($pending, $joiner);

    $events = Tenancy::as($this->a, fn () => AuditLogs::forCurrentBusiness()->orderBy('id')->get());

    expect($events->pluck('event')->all())->toBe(['team.invitation_sent', 'team.invitation_revoked', 'team.invitation_accepted'])
        ->and($events[2]->actor_id)->toBe($joiner->id);
});

it('gives audit.view to the Owner and Admin roles of businesses that existed before 2.4', function (): void {
    // Simulate a business created before the permission existed.
    $roles = Tenancy::as($this->a, fn () => Roles::all()->keyBy('name'));
    $roles['business_owner']->revokePermissionTo('audit.view');
    $roles['business_admin']->revokePermissionTo('audit.view');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $this->actingAs($this->owner)->get('/app/alpha/activity')->assertForbidden();

    (require database_path('migrations/2026_12_12_100005_grant_audit_view_to_existing_owner_and_admin_roles.php'))->up();
    (require database_path('migrations/2026_12_12_100005_grant_audit_view_to_existing_owner_and_admin_roles.php'))->up(); // idempotent

    $this->get('/app/alpha/activity')->assertOk();

    $finance = Tenancy::memberWithRole($this->a, SystemRole::FinanceManager);
    $this->actingAs($finance)->get('/app/alpha/activity')->assertForbidden();
});
