<?php

namespace App\Domain\Tenancy\Exceptions;

use LogicException;

final class TenantMismatch extends LogicException
{
    public static function onCreate(string $model, int $given, int $current): self
    {
        return new self("Cannot create {$model} for tenant {$given} while tenant {$current} is current.");
    }

    public static function changed(string $model): self
    {
        return new self("The tenant_id of {$model} cannot be changed.");
    }
}
