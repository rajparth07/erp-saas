<?php

namespace App\Domain\Tenancy\Enums;

use App\Support\Enums\BadgeTone;
use App\Support\Enums\ExportToTypeScript;
use App\Support\Enums\HasBadge;

#[ExportToTypeScript]
enum MembershipStatus: string implements HasBadge
{
    case Invited = 'invited';
    case Active = 'active';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Invited => 'Invited',
            self::Active => 'Active',
            self::Suspended => 'Suspended',
        };
    }

    public function tone(): BadgeTone
    {
        return match ($this) {
            self::Invited => BadgeTone::Info,
            self::Active => BadgeTone::Success,
            self::Suspended => BadgeTone::Warning,
        };
    }
}
