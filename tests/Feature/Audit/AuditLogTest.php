<?php

use App\Domain\Audit\Actions\RecordAudit;
use App\Domain\Audit\Enums\ActorType;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Exceptions\AuditLogIsAppendOnly;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Audit\Support\Actor;
use App\Domain\Audit\Support\AuditLogs;
use App\Domain\Audit\Support\Redactor;
use App\Domain\Tenancy\Exceptions\MissingTenantContext;
use App\Domain\Tenancy\Support\TenantContext;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\Tenancy;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    [$this->a, $this->owner] = Tenancy::tenantWithOwner('alpha');
    [$this->b] = Tenancy::tenantWithOwner('bravo');
});

it('records an entry in the current business with the actor', function (): void {
    $this->actingAs($this->owner);

    $log = Tenancy::as($this->a, fn () => app(RecordAudit::class)->handle(AuditEvent::SecuritySettingsChanged, $this->a, ['require_two_factor' => false], ['require_two_factor' => true]));

    expect($log->tenant_id)->toBe($this->a->id)
        ->and($log->actor_type)->toBe(ActorType::User)
        ->and($log->actor_id)->toBe($this->owner->id)
        ->and($log->event)->toBe('settings.security_changed')
        ->and($log->old_values)->toBe(['require_two_factor' => false])
        ->and($log->new_values)->toBe(['require_two_factor' => true]);
});

it('records platform events with no business', function (): void {
    $log = Tenancy::as($this->a, fn () => app(RecordAudit::class)->handle(AuditEvent::LoginFailed, platform: true, actor: Actor::system()));

    expect($log->tenant_id)->toBeNull()->and($log->actor_type)->toBe(ActorType::System);
});

it('refuses updates and deletes: the log is append-only', function (): void {
    $log = Tenancy::as($this->a, fn () => app(RecordAudit::class)->handle(AuditEvent::MemberSuspended));

    expect(fn () => $log->forceFill(['event' => 'team.other'])->save())->toThrow(AuditLogIsAppendOnly::class)
        ->and(fn () => $log->delete())->toThrow(AuditLogIsAppendOnly::class);

    expect(AuditLog::query()->find($log->id)?->event)->toBe('team.member_suspended');
});

it('has no updated_at column', function (): void {
    expect(Schema::hasColumn('audit_logs', 'updated_at'))->toBeFalse()
        ->and(Schema::hasColumn('status_transitions', 'updated_at'))->toBeFalse();
});

it('redacts secrets at any depth and the model\'s hidden fields', function (): void {
    $user = User::factory()->create();

    $log = Tenancy::as($this->a, fn () => app(RecordAudit::class)->handle(
        AuditEvent::PasswordChanged,
        $user,
        old: ['password' => 'old-secret', 'two_factor_secret' => 'abc', 'name' => 'Old'],
        new: ['name' => 'New', 'nested' => ['api_key' => 'k', 'access_token' => 't', 'ok' => 1]],
        metadata: ['client_secret' => 's', 'note' => 'fine'],
    ));

    expect($log->old_values)->toBe(['password' => Redactor::REDACTED, 'two_factor_secret' => Redactor::REDACTED, 'name' => 'Old'])
        ->and($log->new_values)->toBe(['name' => 'New', 'nested' => ['api_key' => Redactor::REDACTED, 'access_token' => Redactor::REDACTED, 'ok' => 1]])
        ->and($log->metadata)->toBe(['client_secret' => Redactor::REDACTED, 'note' => 'fine']);

    $raw = json_encode(AuditLog::query()->find($log->id)?->getAttributes());
    expect($raw)->not->toContain('old-secret');
});

it('rejects malformed event names', function (): void {
    Tenancy::as($this->a, fn () => app(RecordAudit::class)->handle('Not An Event'));
})->throws(InvalidArgumentException::class);

it('reads entries of the current business only', function (): void {
    Tenancy::as($this->a, fn () => app(RecordAudit::class)->handle(AuditEvent::MemberSuspended));
    Tenancy::as($this->b, fn () => app(RecordAudit::class)->handle(AuditEvent::MemberReactivated));
    Tenancy::as($this->a, fn () => app(RecordAudit::class)->handle(AuditEvent::LoginFailed, platform: true));

    $events = Tenancy::as($this->a, fn () => AuditLogs::forCurrentBusiness()->pluck('event')->all());

    expect($events)->toContain('team.member_suspended')
        ->not->toContain('team.member_reactivated')
        ->not->toContain('auth.login_failed');
});

it('refuses to read the audit log outside a business', function (): void {
    AuditLogs::forCurrentBusiness();
})->throws(MissingTenantContext::class);

it('records every tenant filter bypass', function (): void {
    Tenancy::as($this->a, fn () => app(TenantContext::class)->bypass('Nightly reconciliation', fn () => null));
    app(TenantContext::class)->bypass('Platform report', fn () => null);

    $inBusiness = AuditLog::query()->where('event', 'tenancy.bypass')->where('tenant_id', $this->a->id)->first();
    $platform = AuditLog::query()->where('event', 'tenancy.bypass')->whereNull('tenant_id')->first();

    expect($inBusiness?->metadata)->toBe(['reason' => 'Nightly reconciliation'])
        ->and($platform?->metadata)->toBe(['reason' => 'Platform report']);
});

it('stores the request id with entries made during a request', function (): void {
    $this->owner->forceFill(['two_factor_confirmed_at' => now()])->save();

    $this->actingAs($this->owner)->withSession(['auth.password_confirmed_at' => time()])
        ->withHeader('X-Request-Id', 'req-test-12345')
        ->put('/app/alpha/settings/security', ['require_two_factor' => true])
        ->assertHeader('X-Request-Id', 'req-test-12345');

    $log = AuditLog::query()->where('event', 'settings.security_changed')->firstOrFail();

    expect($log->request_id)->toBe('req-test-12345')
        ->and($log->tenant_id)->toBe($this->a->id)
        ->and($log->ip_address)->toBe('127.0.0.1')
        ->and($log->new_values)->toBe(['require_two_factor' => true]);
});
