<?php

use App\Domain\Idempotency\Models\IdempotencyKey;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Models\Invitation;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    [$this->a, $this->owner] = Tenancy::tenantWithOwner('alpha');
    [$this->b, $this->ownerB] = Tenancy::tenantWithOwner('bravo');
    $this->calls = 0;

    // A test-only route in the Owner/Admin portal stack, which includes the idempotent middleware.
    Route::middleware(['web', 'auth', 'verified', 'tenant', 'portal:app', 'tenant.2fa', 'idempotent'])
        ->post('/app/{tenant}/__counter', function () {
            $this->calls++;

            if (request('fail') === 'server') {
                abort(500);
            }

            if (request('fail') === 'exception') {
                throw new RuntimeException('boom');
            }

            return response()->json(['call' => $this->calls, 'amount' => request('amount')], 201);
        });
});

function counter(mixed $test, string $key, array $body = ['amount' => 10], string $tenant = 'alpha'): TestResponse
{
    return $test->withHeader('Idempotency-Key', $key)->postJson("/app/{$tenant}/__counter", $body);
}

it('runs a request once and replays the stored response for the same key', function (): void {
    $this->actingAs($this->owner);

    counter($this, 'key-00000001')->assertCreated()->assertJson(['call' => 1]);
    counter($this, 'key-00000001')->assertCreated()->assertJson(['call' => 1])->assertHeader('Idempotent-Replayed', 'true');

    expect($this->calls)->toBe(1);
});

it('refuses the same key with a different request', function (): void {
    $this->actingAs($this->owner);

    counter($this, 'key-00000002', ['amount' => 10])->assertCreated();
    counter($this, 'key-00000002', ['amount' => 99])->assertStatus(422);

    expect($this->calls)->toBe(1);
});

it('treats the same input in another order as the same request', function (): void {
    $this->actingAs($this->owner);

    counter($this, 'key-00000003', ['a' => 1, 'b' => ['y' => 2, 'x' => 1]])->assertCreated();
    counter($this, 'key-00000003', ['b' => ['x' => 1, 'y' => 2], 'a' => 1])->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
});

it('answers 409 while the first request with the key is still running', function (): void {
    $this->actingAs($this->owner);

    Tenancy::as($this->a, fn () => IdempotencyKey::query()->create([
        'scope' => "user:{$this->owner->id}|POST app/{tenant}/__counter",
        'idem_key' => 'key-00000004',
        'request_hash' => hash('sha256', json_encode(['POST', 'app/alpha/__counter', ['amount' => 10], []])),
        'status' => IdempotencyKey::PROCESSING,
        'expires_at' => now()->addDay(),
    ]));

    counter($this, 'key-00000004')->assertStatus(409);
    expect($this->calls)->toBe(0);
});

it('releases the key after a server error or exception so the client can retry', function (string $failure): void {
    $this->actingAs($this->owner);

    counter($this, 'key-00000005', ['fail' => $failure])->assertStatus(500);

    expect(Tenancy::as($this->a, fn () => IdempotencyKey::query()->count()))->toBe(0);
})->with(['server', 'exception']);

it('runs the request again once the key has expired', function (): void {
    $this->actingAs($this->owner);

    counter($this, 'key-00000006')->assertJson(['call' => 1]);
    $this->travel(25)->hours();
    counter($this, 'key-00000006')->assertJson(['call' => 2])->assertHeaderMissing('Idempotent-Replayed');
});

it('keeps keys separate per business and per user', function (): void {
    $this->actingAs($this->owner);
    counter($this, 'key-00000007')->assertJson(['call' => 1]);

    $this->actingAs($this->ownerB);
    counter($this, 'key-00000007', tenant: 'bravo')->assertJson(['call' => 2]);

    $admin = Tenancy::memberWithRole($this->a, SystemRole::BusinessAdmin);
    $this->actingAs($admin);
    counter($this, 'key-00000007')->assertJson(['call' => 3]);

    expect(Tenancy::as($this->a, fn () => IdempotencyKey::query()->count()))->toBe(2)
        ->and(Tenancy::as($this->b, fn () => IdempotencyKey::query()->count()))->toBe(1);
});

it('rejects malformed keys', function (): void {
    $this->actingAs($this->owner);

    counter($this, 'short')->assertStatus(400);
    counter($this, 'has spaces in it!')->assertStatus(400);
    expect($this->calls)->toBe(0);
});

it('leaves requests without the header alone', function (): void {
    $this->actingAs($this->owner);

    $this->postJson('/app/alpha/__counter', ['amount' => 1])->assertJson(['call' => 1]);
    $this->postJson('/app/alpha/__counter', ['amount' => 1])->assertJson(['call' => 2]);

    expect(Tenancy::as($this->a, fn () => IdempotencyKey::query()->count()))->toBe(0);
});

it('replays redirects of web forms', function (): void {
    $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()]);
    Notification::fake();

    $body = ['email' => 'new@example.com', 'role' => 'customer_support', 'portal_access' => ['app']];
    $this->withHeader('Idempotency-Key', 'invite-0000001')->post('/app/alpha/team/invitations', $body)->assertRedirect();
    $this->withHeader('Idempotency-Key', 'invite-0000001')->post('/app/alpha/team/invitations', $body)
        ->assertRedirect()->assertHeader('Idempotent-Replayed', 'true');

    expect(Tenancy::as($this->a, fn () => Invitation::query()->count()))->toBe(1);
});

it('prunes expired keys of every business', function (): void {
    Tenancy::as($this->a, fn () => IdempotencyKey::query()->create(['scope' => 's', 'idem_key' => 'old-key-0001', 'request_hash' => str_repeat('a', 64), 'status' => 'completed', 'expires_at' => now()->subHour()]));
    Tenancy::as($this->b, fn () => IdempotencyKey::query()->create(['scope' => 's', 'idem_key' => 'old-key-0002', 'request_hash' => str_repeat('a', 64), 'status' => 'completed', 'expires_at' => now()->subHour()]));
    Tenancy::as($this->a, fn () => IdempotencyKey::query()->create(['scope' => 's', 'idem_key' => 'new-key-0003', 'request_hash' => str_repeat('a', 64), 'status' => 'completed', 'expires_at' => now()->addHour()]));

    $this->artisan('idempotency:prune')->assertSuccessful();

    expect(Tenancy::as($this->a, fn () => IdempotencyKey::query()->pluck('idem_key')->all()))->toBe(['new-key-0003'])
        ->and(Tenancy::as($this->b, fn () => IdempotencyKey::query()->count()))->toBe(0);
});

it('schedules the daily prune', function (): void {
    $events = collect(app(Schedule::class)->events());

    expect($events->contains(fn ($e) => str_contains((string) $e->command, 'idempotency:prune')))->toBeTrue();
});
