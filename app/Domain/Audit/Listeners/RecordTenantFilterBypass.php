<?php

namespace App\Domain\Audit\Listeners;

use App\Domain\Audit\Actions\RecordAudit;
use App\Domain\Audit\Enums\ActorType;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Support\Actor;
use App\Domain\Audit\Support\UnauthenticatedAuditLimit;
use App\Domain\Tenancy\Events\TenantFilterBypassed;

/**
 * Every TenantContext::bypass() becomes an audit entry: in the business that was current, or a
 * platform event when none was.
 *
 * Bypasses caused by someone who isn't signed in (invitation-link lookups) are recorded once per
 * reason, business and IP address per hour, and are capped per minute, so they can't be used to
 * fill the audit log. Every use is still written to the application log by TenantContext.
 */
final class RecordTenantFilterBypass
{
    public function __construct(private readonly RecordAudit $audit) {}

    public function handle(TenantFilterBypassed $event): void
    {
        $actor = Actor::current();

        $inRequest = ! app()->runningInConsole() || app()->runningUnitTests();

        if ($actor->type === ActorType::System && $inRequest) {
            $ip = request()->ip();

            if (! UnauthenticatedAuditLimit::firstWithin("bypass|{$event->reason}|{$event->tenantId}|{$ip}", 3600)
                || ! UnauthenticatedAuditLimit::allows('bypass', $ip)) {
                return;
            }
        }

        $this->audit->handle(
            AuditEvent::TenantFilterBypassed,
            metadata: ['reason' => $event->reason],
            actor: $actor,
            platform: $event->tenantId === null,
        );
    }
}
