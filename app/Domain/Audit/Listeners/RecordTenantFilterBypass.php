<?php

namespace App\Domain\Audit\Listeners;

use App\Domain\Audit\Actions\RecordAudit;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Tenancy\Events\TenantFilterBypassed;

/**
 * Every TenantContext::bypass() becomes an audit entry: in the business that was current, or a
 * platform event when none was.
 */
final class RecordTenantFilterBypass
{
    public function __construct(private readonly RecordAudit $audit) {}

    public function handle(TenantFilterBypassed $event): void
    {
        $this->audit->handle(
            AuditEvent::TenantFilterBypassed,
            metadata: ['reason' => $event->reason],
            platform: $event->tenantId === null,
        );
    }
}
