<?php

use App\Domain\Audit\Actions\RecordAudit;
use App\Domain\Audit\Actions\TransitionStatus;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Enums\TransitionSource;
use App\Domain\Audit\Exceptions\AuditLogIsAppendOnly;
use App\Domain\Audit\Exceptions\IllegalStatusTransition;
use App\Domain\Audit\Exceptions\StatusChangedOutsideStateMachine;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Audit\Models\StatusTransition;
use App\Domain\Audit\Support\AuditLogs;
use App\Domain\Audit\Support\Redactor;
use App\Domain\Audit\Support\UnauthenticatedAuditLimit;
use App\Domain\Idempotency\Middleware\EnsureIdempotency;
use App\Domain\Idempotency\Models\IdempotencyKey;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Domain\Tenancy\Support\TenantContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Tests\Fixtures\Audit\Enums\ParcelStatus;
use Tests\Fixtures\Audit\Models\Parcel;
use Tests\Fixtures\Audit\Notifications\ParcelDelayed;
use Tests\Fixtures\Tenancy\Models\Widget;
use Tests\Support\Tenancy;

/*
| Regression tests for the findings of the pre-merge review of milestone 2.4 (H1, M1–M5 and the
| low-priority reason-length and redaction findings).
*/

uses(RefreshDatabase::class);

beforeEach(function (): void {
    [$this->a, $this->owner] = Tenancy::tenantWithOwner('alpha');
    [$this->b] = Tenancy::tenantWithOwner('bravo');
});

// H1 — unauthenticated audit writes are bounded and never keep raw non-email input

it('H1: caps failed sign-in entries per IP address', function (): void {
    foreach (range(1, UnauthenticatedAuditLimit::PER_MINUTE + 10) as $i) {
        $this->post('/login', ['email' => "spray{$i}@example.com", 'password' => 'wrong-password-123']);
    }

    expect(AuditLog::query()->where('event', 'auth.login_failed')->count())->toBe(UnauthenticatedAuditLimit::PER_MINUTE);
});

it('H1: stores only a keyed hash when the typed identifier is not an email', function (): void {
    $typed = 'MyS3cret-Passw0rd!'.str_repeat('x', 400);

    $this->post('/login', ['email' => $typed, 'password' => 'whatever-123456']);

    $log = AuditLog::query()->where('event', 'auth.login_failed')->firstOrFail();
    expect($log->metadata['email'])->toBeNull()
        ->and($log->metadata['identifier_hash'])->toHaveLength(64)
        ->and(json_encode($log->getAttributes()))->not->toContain('MyS3cret');
});

it('H1: records a lockout once per identifier and IP, not on every refused attempt', function (): void {
    $user = User::factory()->create();

    foreach (range(1, 12) as $ignored) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password-123']);
    }

    expect(AuditLog::query()->where('event', 'auth.lockout')->count())->toBe(1);
});

it('H1: rate-limits invitation links and records anonymous lookups once per hour per IP', function (): void {
    $statuses = collect(range(1, 35))->map(fn (int $i) => $this->get('/invitations/'.str_pad((string) $i, 64, 'a'))->status());

    expect($statuses->filter(fn (int $s) => $s === 429)->count())->toBe(5)
        ->and(AuditLog::query()->where('event', 'tenancy.bypass')->count())->toBe(1);
});

it('H1: still records every bypass made by a signed-in user', function (): void {
    $this->actingAs($this->owner)->get('/businesses');
    $this->actingAs($this->owner)->get('/businesses');

    expect(AuditLog::query()->where('event', 'tenancy.bypass')->where('actor_id', $this->owner->id)->count())->toBe(2);
});

it('H1: caps failed platform sign-in entries per IP address', function (): void {
    foreach (range(1, UnauthenticatedAuditLimit::PER_MINUTE + 5) as $i) {
        $this->post('/platform/login', ['email' => "ghost{$i}@example.com", 'password' => 'whatever-123456']);
    }

    expect(AuditLog::query()->where('event', 'platform.login_failed')->count())->toBe(UnauthenticatedAuditLimit::PER_MINUTE);
});

// M1 — bulk changes to append-only tables are refused

it('M1: refuses bulk updates, deletes and truncation of the audit log', function (string $operation): void {
    Tenancy::as($this->a, fn () => app(RecordAudit::class)->handle(AuditEvent::MemberSuspended));

    Tenancy::as($this->a, fn () => match ($operation) {
        'update' => AuditLogs::forCurrentBusiness()->update(['event' => 'tampered.event']),
        'delete' => AuditLogs::forCurrentBusiness()->delete(),
        'increment' => AuditLogs::forCurrentBusiness()->increment('actor_id'),
        'upsert' => AuditLog::query()->upsert([['id' => 1, 'event' => 'x.y']], ['id'], ['event']),
        'truncate' => AuditLog::query()->truncate(),
    });
})->with(['update', 'delete', 'increment', 'upsert', 'truncate'])->throws(AuditLogIsAppendOnly::class);

it('M1: refuses bulk changes to status history', function (string $operation): void {
    $parcel = Tenancy::as($this->a, fn () => Parcel::query()->create(['reference' => 'P-1', 'status' => ParcelStatus::Draft]));
    Tenancy::as($this->a, fn () => app(TransitionStatus::class)->handle($parcel, 'status', ParcelStatus::Packed, TransitionSource::Ui));

    Tenancy::as($this->a, fn () => $operation === 'update'
        ? StatusTransition::query()->update(['to_status' => 'shipped'])
        : StatusTransition::query()->delete());
})->with(['update', 'delete'])->throws(AuditLogIsAppendOnly::class);

it('M1: still reads, counts and pages the audit log', function (): void {
    Tenancy::as($this->a, fn () => app(RecordAudit::class)->handle(AuditEvent::MemberSuspended));

    Tenancy::as($this->a, function (): void {
        expect(AuditLogs::forCurrentBusiness()->count())->toBe(1)
            ->and(AuditLogs::forCurrentBusiness()->pluck('event')->all())->toBe(['team.member_suspended'])
            ->and(AuditLogs::forCurrentBusiness()->paginate()->total())->toBe(1);
    });
});

// M2 — status columns change only through TransitionStatus

it('M2: refuses a direct change of a status column', function (): void {
    $parcel = Tenancy::as($this->a, fn () => Parcel::query()->create(['reference' => 'P-1', 'status' => ParcelStatus::Draft]));

    Tenancy::as($this->a, function () use ($parcel): void {
        $parcel->status = ParcelStatus::Delivered;

        expect(fn () => $parcel->save())->toThrow(StatusChangedOutsideStateMachine::class);
    });

    expect($parcel->fresh()?->status)->toBe(ParcelStatus::Draft);
});

it('M2: still allows other changes and the initial status on create', function (): void {
    $parcel = Tenancy::as($this->a, fn () => Parcel::query()->create(['reference' => 'P-1', 'status' => ParcelStatus::Packed]));

    Tenancy::as($this->a, fn () => $parcel->forceFill(['reference' => 'P-2'])->save());

    expect($parcel->fresh()?->reference)->toBe('P-2')->and($parcel->fresh()?->status)->toBe(ParcelStatus::Packed);
});

it('M2: refuses models and fields that are not state machines', function (): void {
    $widget = Tenancy::as($this->a, fn () => Widget::query()->create(['name' => 'W']));

    Tenancy::as($this->a, fn () => app(TransitionStatus::class)->handle($widget, 'name', ParcelStatus::Packed, TransitionSource::Ui));
})->throws(StatusChangedOutsideStateMachine::class);

// M5 — unsaved changes are not silently discarded

it('M5: refuses a transition on a record with unsaved changes', function (): void {
    $parcel = Tenancy::as($this->a, fn () => Parcel::query()->create(['reference' => 'P-1', 'status' => ParcelStatus::Draft]));

    Tenancy::as($this->a, function () use ($parcel): void {
        $parcel->reference = 'CHANGED';

        expect(fn () => app(TransitionStatus::class)->handle($parcel, 'status', ParcelStatus::Packed, TransitionSource::Ui))
            ->toThrow(StatusChangedOutsideStateMachine::class);

        expect($parcel->reference)->toBe('CHANGED')
            ->and(StatusTransition::query()->count())->toBe(0);
    });
});

// Low — long reasons are a validation error, not a database error

it('refuses a reason longer than the limit with a validation error', function (): void {
    $parcel = Tenancy::as($this->a, fn () => Parcel::query()->create(['reference' => 'P-1', 'status' => ParcelStatus::Draft]));

    Tenancy::as($this->a, fn () => app(TransitionStatus::class)->handle($parcel, 'status', ParcelStatus::Cancelled, TransitionSource::Ui, str_repeat('x', TransitionStatus::MAX_REASON_LENGTH + 1)));
})->throws(IllegalStatusTransition::class, 'may not be longer than');

// M3 — only active members of the business receive its notifications

it('M3: does not notify suspended members or non-members, by any channel', function (): void {
    Notification::fake();
    $suspended = Tenancy::memberWithRole($this->a, SystemRole::CustomerSupport);
    Tenancy::as($this->a, fn () => TenantMembership::query()->where('user_id', $suspended->id)->firstOrFail()->forceFill(['status' => MembershipStatus::Suspended])->save());
    $stranger = User::factory()->create();

    Tenancy::as($this->a, function () use ($suspended, $stranger): void {
        $suspended->notify(new ParcelDelayed('P-1'));
        $stranger->notify(new ParcelDelayed('P-2'));
        $this->owner->notify(new ParcelDelayed('P-3'));
    });

    Notification::assertNothingSentTo($suspended);
    Notification::assertNothingSentTo($stranger);
    Notification::assertSentTo($this->owner, ParcelDelayed::class);
});

it('M3: stores nothing for a non-member when delivered by a worker', function (): void {
    config(['queue.default' => 'database']);
    $stranger = User::factory()->create();

    Tenancy::as($this->a, function () use ($stranger): void {
        $stranger->notify(new ParcelDelayed('P-1'));
        $this->owner->notify(new ParcelDelayed('P-2'));
    });

    expect(app(TenantContext::class)->has())->toBeFalse();
    $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'notifications', '--stop-when-empty' => true]);

    expect(Tenancy::as($this->a, fn () => $this->owner->notifications()->count()))->toBe(1)
        ->and(Tenancy::as($this->a, fn () => $stranger->notifications()->count()))->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});

// M4 — only final responses are stored; abandoned keys can be taken over

beforeEach(function (): void {
    $this->calls = 0;

    Route::middleware(['web', 'auth', 'verified', 'tenant', 'portal:app', 'tenant.2fa', 'idempotent'])
        ->post('/app/{tenant}/__outcome', function () {
            $this->calls++;

            return match (request('outcome')) {
                'forbidden' => abort(403),
                'throttled' => abort(429),
                'invalid' => request()->validate(['required_field' => 'required']),
                default => response()->json(['call' => $this->calls], 201),
            };
        });
});

it('M4: releases the key after a refusal that may change', function (string $outcome, int $status): void {
    $this->actingAs($this->owner);

    $this->withHeader('Idempotency-Key', 'outcome-key-01')->postJson('/app/alpha/__outcome', ['outcome' => $outcome])->assertStatus($status);

    expect(Tenancy::as($this->a, fn () => IdempotencyKey::query()->count()))->toBe(0);
})->with([['forbidden', 403], ['throttled', 429], ['invalid', 422]]);

it('M4: releases the key after a web form fails validation', function (): void {
    $this->actingAs($this->owner)->from('/app/alpha')
        ->withHeader('Idempotency-Key', 'outcome-key-02')->post('/app/alpha/__outcome', ['outcome' => 'invalid'])
        ->assertRedirect('/app/alpha')->assertSessionHasErrors('required_field');

    expect(Tenancy::as($this->a, fn () => IdempotencyKey::query()->count()))->toBe(0);
});

it('M4: stores a success that directly follows a failed form, so its retry is replayed', function (): void {
    $this->actingAs($this->owner)->from('/app/alpha');

    $this->withHeader('Idempotency-Key', 'outcome-key-04')->post('/app/alpha/__outcome', ['outcome' => 'invalid'])
        ->assertSessionHasErrors('required_field');
    $this->withHeader('Idempotency-Key', 'outcome-key-05')->postJson('/app/alpha/__outcome')->assertCreated()->assertJson(['call' => 2]);
    $this->withHeader('Idempotency-Key', 'outcome-key-05')->postJson('/app/alpha/__outcome')
        ->assertCreated()->assertJson(['call' => 2])->assertHeader('Idempotent-Replayed', 'true');

    expect($this->calls)->toBe(2);
});

it('M4: does not store a redirect to password confirmation, so the retry goes through', function (): void {
    Notification::fake();
    $body = ['email' => 'new@example.com', 'role' => 'customer_support', 'portal_access' => ['app']];

    $this->actingAs($this->owner)->withHeader('Idempotency-Key', 'invite-key-0001')
        ->post('/app/alpha/team/invitations', $body)->assertRedirect(route('password.confirm'));

    $this->withSession(['auth.password_confirmed_at' => time()])->withHeader('Idempotency-Key', 'invite-key-0001')
        ->post('/app/alpha/team/invitations', $body)->assertRedirect()->assertHeaderMissing('Idempotent-Replayed');

    expect(Tenancy::as($this->a, fn () => Invitation::query()->count()))->toBe(1);
});

it('M4: lets a retry take over a key left processing by a request that died', function (): void {
    $this->actingAs($this->owner);
    $this->withHeader('Idempotency-Key', 'outcome-key-03')->postJson('/app/alpha/__outcome')->assertCreated();
    Tenancy::as($this->a, fn () => IdempotencyKey::query()->firstOrFail()->forceFill(['status' => IdempotencyKey::PROCESSING])->save());

    $this->withHeader('Idempotency-Key', 'outcome-key-03')->postJson('/app/alpha/__outcome')->assertStatus(409);

    $this->travel(EnsureIdempotency::PROCESSING_LEASE_MINUTES + 1)->minutes();
    $this->withHeader('Idempotency-Key', 'outcome-key-03')->postJson('/app/alpha/__outcome')->assertCreated()->assertJson(['call' => 2]);
});

it('M4: replays a stored redirect as a redirect', function (): void {
    Notification::fake();
    $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()]);
    $body = ['email' => 'again@example.com', 'role' => 'customer_support', 'portal_access' => ['app']];

    $first = $this->withHeader('Idempotency-Key', 'invite-key-0002')->post('/app/alpha/team/invitations', $body);
    $replay = $this->withHeader('Idempotency-Key', 'invite-key-0002')->post('/app/alpha/team/invitations', $body);

    expect($replay->baseResponse)->toBeInstanceOf(RedirectResponse::class)
        ->and($replay->headers->get('Location'))->toBe($first->headers->get('Location'));
});

// Low — redaction matches whole words

it('redacts secrets by whole words and keeps ordinary keys readable', function (string $key, bool $secret): void {
    expect(Redactor::isSecret($key))->toBe($secret);
})->with([
    ['password', true], ['current_password', true], ['two_factor_secret', true], ['api_key', true], ['apiKey', true],
    ['access_token', true], ['remember_token', true], ['pin', true], ['bank_account_number', true], ['card_number', true],
    ['session_id', true], ['bearer', true], ['recovery_codes', true], ['client-secret', true], ['otp', true],
    ['passport_country', false], ['bypass_reason', false], ['compass', false], ['footprint', false], ['email', false],
    ['event_key', false], ['idem_key', false], ['remember', false], ['reason', false], ['portal_access', false],
]);
