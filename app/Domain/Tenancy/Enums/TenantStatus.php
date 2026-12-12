<?php

namespace App\Domain\Tenancy\Enums;

use App\Support\Enums\BadgeTone;
use App\Support\Enums\ExportToTypeScript;
use App\Support\Enums\HasBadge;

#[ExportToTypeScript]
enum TenantStatus: string implements HasBadge
{
    case Trialing = 'trialing';
    case Active = 'active';
    case PastDue = 'past_due';
    case Suspended = 'suspended';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Trialing => 'Trial',
            self::Active => 'Active',
            self::PastDue => 'Payment overdue',
            self::Suspended => 'Suspended',
            self::Cancelled => 'Cancelled',
        };
    }

    public function tone(): BadgeTone
    {
        return match ($this) {
            self::Trialing => BadgeTone::Info,
            self::Active => BadgeTone::Success,
            self::PastDue => BadgeTone::Warning,
            self::Suspended => BadgeTone::Danger,
            self::Cancelled => BadgeTone::Neutral,
        };
    }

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
