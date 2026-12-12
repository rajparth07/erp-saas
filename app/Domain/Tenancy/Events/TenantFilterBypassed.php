<?php

namespace App\Domain\Tenancy\Events;

/**
 * TenantContext::bypass() was used. The audit module records it (system architecture §5.2).
 */
final readonly class TenantFilterBypassed
{
    public function __construct(public string $reason, public ?int $tenantId) {}
}
