<?php

namespace App\Domain\Tenancy\Enums;

enum TenantStatus: string
{
    case Trialing = 'trialing';
    case Active = 'active';
    case PastDue = 'past_due';
    case Suspended = 'suspended';
    case Cancelled = 'cancelled';

    /**
     * Whether members may use the business's portals and its queued work may run.
     */
    public function allowsAccess(): bool
    {
        return match ($this) {
            self::Trialing, self::Active, self::PastDue => true,
            self::Suspended, self::Cancelled => false,
        };
    }
}
