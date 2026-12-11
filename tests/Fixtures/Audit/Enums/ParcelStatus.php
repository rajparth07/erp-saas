<?php

namespace Tests\Fixtures\Audit\Enums;

use App\Domain\Audit\Contracts\HasTransitions;
use App\Domain\Audit\Contracts\StateMachineStatus;

enum ParcelStatus: string implements StateMachineStatus
{
    use HasTransitions;

    case Draft = 'draft';
    case Packed = 'packed';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Packed, self::Cancelled],
            self::Packed => [self::Shipped, self::Cancelled],
            self::Shipped => [self::Delivered],
            self::Delivered, self::Cancelled => [],
        };
    }

    public function requiresReason(): bool
    {
        return $this === self::Cancelled;
    }
}
