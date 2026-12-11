<?php

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Support\MemberRoles;
use App\Domain\Tenancy\Actions\SuggestSlug;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

it('creates the business with the new user as Business Owner on sign-up', function (): void {
    $this->post('/register', [
        'name' => 'Asha',
        'email' => 'asha@example.test',
        'business_name' => 'Asha Apparel',
        'password' => 'correct-horse-battery',
        'password_confirmation' => 'correct-horse-battery',
    ])->assertRedirect('/businesses');

    $tenant = Tenant::query()->sole();
    $user = User::query()->where('email', 'asha@example.test')->sole();

    expect($tenant->name)->toBe('Asha Apparel')->and($tenant->slug)->toBe('asha-apparel');
    Tenancy::as($tenant, fn () => expect(MemberRoles::of(TenantMembership::query()->where('user_id', $user->id)->sole())?->name)
        ->toBe(SystemRole::BusinessOwner->value));
});

it('creates neither user nor business when sign-up is invalid', function (array $input): void {
    $this->post('/register', $input + [
        'name' => 'Asha', 'email' => 'asha@example.test', 'business_name' => 'Asha Apparel',
        'password' => 'correct-horse-battery', 'password_confirmation' => 'correct-horse-battery',
    ])->assertSessionHasErrors();

    expect(User::query()->count())->toBe(0)->and(Tenant::query()->count())->toBe(0);
})->with([
    'no business name' => [['business_name' => '']],
    'short password' => [['password' => 'short-pass1', 'password_confirmation' => 'short-pass1']],
]);

it('suggests unique, valid slugs', function (): void {
    Tenancy::tenantWithOwner('asha-apparel');
    $suggest = app(SuggestSlug::class);

    expect($suggest->handle('Asha Apparel'))->toMatch('/^asha-apparel-[a-z0-9]{4}$/')
        ->and($suggest->handle('App'))->toBe('app-business')
        ->and($suggest->handle('!!'))->toBe('business')
        ->and($suggest->handle('Platform'))->toBe('platform-business');
});

it('sends a member of one business straight in, and lists several', function (): void {
    [$a, $owner] = Tenancy::tenantWithOwner('alpha');

    $this->actingAs($owner)->get('/businesses')->assertRedirect('/app/alpha');
    $this->actingAs($owner)->get('/businesses?choose=1')->assertOk();

    [$b] = Tenancy::tenantWithOwner('bravo');
    Tenancy::as($b, fn () => TenantMembership::factory()->for($owner)->create());

    $this->actingAs($owner)->get('/businesses')->assertInertia(fn (Assert $page) => $page
        ->component('businesses/index')
        ->has('businesses', 2));
});

it('sends manufacturer and warehouse members to their own portal', function (): void {
    [$a] = Tenancy::tenantWithOwner('alpha');

    $this->actingAs(Tenancy::memberWithRole($a, SystemRole::Manufacturer))->get('/businesses')->assertRedirect('/portal/alpha');
    $this->actingAs(Tenancy::memberWithRole($a, SystemRole::WarehouseStaff))->get('/businesses')->assertRedirect('/warehouse/alpha');
});

it('does not list suspended memberships or inactive businesses', function (): void {
    [$a, $owner] = Tenancy::tenantWithOwner('alpha');
    [$b] = Tenancy::tenantWithOwner('bravo', TenantStatus::Suspended);
    Tenancy::as($b, fn () => TenantMembership::factory()->for($owner)->create());

    $this->actingAs($owner)->get('/businesses')->assertRedirect('/app/alpha');
});
