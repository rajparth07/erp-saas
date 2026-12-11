<?php

use App\Domain\Identity\Actions\InviteMember;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Notifications\BusinessInvitation;
use App\Domain\Identity\Support\MemberRoles;
use App\Domain\Identity\Support\Roles;
use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Notification::fake();
    [$this->a, $this->owner] = Tenancy::tenantWithOwner('alpha');
});

/**
 * Invites through the action and returns the link that was emailed.
 */
function invite(string $email, SystemRole $role = SystemRole::FinanceManager, array $portals = [Portal::App]): string
{
    $test = test();
    Tenancy::as($test->a, fn () => app(InviteMember::class)->handle($email, $role->value, $portals, $test->owner));

    $url = null;
    Notification::assertSentTo(new AnonymousNotifiable, BusinessInvitation::class, function (BusinessInvitation $n, array $channels, AnonymousNotifiable $notifiable) use ($email, &$url) {
        if ($notifiable->routes['mail'] === $email) {
            $url = $n->url;

            return true;
        }

        return false;
    });

    return (string) $url;
}

function tokenOf(string $url): string
{
    return (string) str($url)->after('/invitations/')->before('?');
}

it('emails a signed link and stores only the token hash', function (): void {
    $url = invite('new@example.test');

    expect($url)->toContain('signature=')->toContain('expires=');
    $invitation = Tenancy::as($this->a, fn () => Invitation::query()->sole());
    expect($invitation->token_hash)->toBe(hash('sha256', tokenOf($url)))
        ->and($invitation->toArray())->not->toHaveKey('token_hash');
});

it('lets the invited user accept and join with the role and portals', function (): void {
    $user = User::factory()->create(['email' => 'new@example.test']);
    $url = invite('new@example.test', SystemRole::WarehouseManager, [Portal::Warehouse, Portal::App]);

    $this->actingAs($user)->get($url)->assertInertia(fn (Assert $page) => $page->component('invitations/show')->where('state', 'ready'));
    $this->actingAs($user)->post('/invitations/'.tokenOf($url).'/accept')->assertRedirect('/app/alpha');

    Tenancy::as($this->a, function () use ($user): void {
        $membership = TenantMembership::query()->where('user_id', $user->id)->sole();
        expect(MemberRoles::of($membership)?->name)->toBe(SystemRole::WarehouseManager->value)
            ->and($membership->portal_access->all())->toBe([Portal::Warehouse, Portal::App]);
    });
});

it('accepts an invitation only once', function (): void {
    $user = User::factory()->create(['email' => 'new@example.test']);
    $token = tokenOf(invite('new@example.test'));

    $this->actingAs($user)->post("/invitations/{$token}/accept")->assertRedirect();
    $this->actingAs($user)->post("/invitations/{$token}/accept")->assertSessionHasErrors('invitation');
});

it('refuses another account', function (): void {
    $other = User::factory()->create(['email' => 'other@example.test']);
    $url = invite('new@example.test');

    $this->actingAs($other)->get($url)->assertInertia(fn (Assert $page) => $page->where('state', 'wrong_account'));
    $this->actingAs($other)->post('/invitations/'.tokenOf($url).'/accept')->assertSessionHasErrors('invitation');
    expect(Tenancy::as($this->a, fn () => TenantMembership::query()->where('user_id', $other->id)->exists()))->toBeFalse();
});

it('treats a tampered or unknown link as invalid', function (): void {
    $url = invite('new@example.test');

    $this->get(str_replace('signature=', 'signature=x', $url))->assertInertia(fn (Assert $page) => $page->where('state', 'expired'));
    $this->get('/invitations/'.str_repeat('a', 64))->assertInertia(fn (Assert $page) => $page->where('state', 'invalid'));
});

it('expires after seven days', function (): void {
    $user = User::factory()->create(['email' => 'new@example.test']);
    $url = invite('new@example.test');

    $this->travel(8)->days();

    $this->actingAs($user)->get($url)->assertInertia(fn (Assert $page) => $page->where('state', 'expired'));
    $this->actingAs($user)->post('/invitations/'.tokenOf($url).'/accept')->assertSessionHasErrors('invitation');
});

it('replaces a pending invitation and can be revoked', function (): void {
    $first = tokenOf(invite('new@example.test'));
    Notification::fake();
    $second = tokenOf(invite('new@example.test'));
    $user = User::factory()->create(['email' => 'new@example.test']);

    $this->actingAs($user)->post("/invitations/{$first}/accept")->assertSessionHasErrors('invitation');

    Tenancy::as($this->a, fn () => Invitation::query()->whereNull('revoked_at')->sole()->forceFill(['revoked_at' => now()])->save());
    $this->actingAs($user)->post("/invitations/{$second}/accept")->assertSessionHasErrors('invitation');
});

it('lets a new person create an account from the link, with the email verified', function (): void {
    $url = invite('fresh@example.test');

    $this->get($url)->assertInertia(fn (Assert $page) => $page->where('state', 'guest')->where('invitation.account_exists', false));

    $this->post('/invitations/'.tokenOf($url).'/register', [
        'name' => 'Fresh Person',
        'password' => 'correct-horse-battery',
        'password_confirmation' => 'correct-horse-battery',
    ])->assertRedirect('/app/alpha');

    $user = User::query()->where('email', 'fresh@example.test')->sole();
    expect($user->email_verified_at)->not->toBeNull();
    $this->assertAuthenticatedAs($user);
});

it('does not create a second account for an existing email', function (): void {
    User::factory()->create(['email' => 'new@example.test']);
    $url = invite('new@example.test');

    $this->post('/invitations/'.tokenOf($url).'/register', [
        'name' => 'X', 'password' => 'correct-horse-battery', 'password_confirmation' => 'correct-horse-battery',
    ])->assertSessionHasErrors('email');
});

it('does not invite existing members', function (): void {
    Tenancy::as($this->a, fn () => expect(fn () => app(InviteMember::class)->handle($this->owner->email, 'business_admin', [Portal::App], $this->owner))
        ->toThrow(ValidationException::class, 'already a member'));
});

it('re-checks staff-only rules when the invitation is accepted', function (): void {
    $user = User::factory()->create(['email' => 'maker@example.test']);
    $token = tokenOf(invite('maker@example.test', SystemRole::Manufacturer, [Portal::Manufacturer]));

    // The role changes after the invitation was sent.
    Tenancy::as($this->a, fn () => Roles::find('manufacturer')->givePermissionTo('refunds.approve'));

    $this->actingAs($user)->post("/invitations/{$token}/accept")->assertSessionHasErrors('role');
});

it('asks an unverified account to verify its email before accepting', function (): void {
    $user = User::factory()->unverified()->create(['email' => 'new@example.test']);
    $token = tokenOf(invite('new@example.test'));

    $this->actingAs($user)->post("/invitations/{$token}/accept")->assertRedirect(route('verification.notice'));

    expect(Tenancy::as($this->a, fn () => TenantMembership::query()->where('user_id', $user->id)->exists()))->toBeFalse()
        ->and(Tenancy::as($this->a, fn () => Invitation::query()->sole()->accepted_at))->toBeNull();
});
