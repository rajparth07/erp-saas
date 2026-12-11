<?php

namespace App\Domain\Tenancy\Exceptions;

use LogicException;

/**
 * Thrown when business-owned data is touched without a current tenant. Tenancy fails closed:
 * code must never fall back to unscoped data.
 */
final class MissingTenantContext extends LogicException
{
    public static function make(string $detail = ''): self
    {
        return new self(trim('No tenant context is bound. '.$detail));
    }
}
