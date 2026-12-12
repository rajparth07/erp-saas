<?php

namespace App\Domain\Audit\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Audit\Support\Actor;
use App\Domain\Audit\Support\Redactor;
use App\Domain\Tenancy\Support\TenantContext;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Writes one audit log entry (system architecture §10). The business is the current tenant
 * context unless given; platform events pass `platform: true` and get no business. Values are
 * redacted before they are stored. The actor defaults to the signed-in user or admin.
 */
final class RecordAudit
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @param  array<string, mixed>  $metadata
     */
    public function handle(
        AuditEvent|BackedEnum|string $event,
        ?Model $auditable = null,
        array $old = [],
        array $new = [],
        array $metadata = [],
        ?Actor $actor = null,
        bool $platform = false,
    ): AuditLog {
        $name = $event instanceof BackedEnum ? (string) $event->value : $event;

        if (preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/', $name) !== 1 || strlen($name) > 96) {
            throw new InvalidArgumentException("Invalid audit event name [{$name}].");
        }

        $actor ??= Actor::current();
        $hidden = $auditable?->getHidden() ?? [];
        // Console commands and queue workers have no real request.
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        return AuditLog::query()->create([
            'tenant_id' => $platform ? null : $this->context->idOrNull(),
            'actor_type' => $actor->type,
            'actor_id' => $actor->id,
            'event' => $name,
            'auditable_type' => $auditable?->getMorphClass(),
            'auditable_id' => $auditable?->getKey(),
            'old_values' => $old === [] ? null : Redactor::clean($old, $hidden),
            'new_values' => $new === [] ? null : Redactor::clean($new, $hidden),
            'metadata' => $metadata === [] ? null : Redactor::clean($metadata),
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? Str::limit((string) $request->userAgent(), 252) : null,
            'request_id' => Context::get('request_id'),
            'created_at' => now(),
        ]);
    }
}
