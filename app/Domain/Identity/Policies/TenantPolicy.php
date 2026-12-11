<?php

namespace App\Domain\Identity\Policies;

use App\Domain\Tenancy\Support\TenantContext;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Base for every policy on business data (system architecture §5.2 layer 4): the user needs the
 * permission in the current business, and the record must belong to that business.
 */
abstract class TenantPolicy
{
    protected function allows(User $user, string $permission, ?Model $record = null): bool
    {
        $context = app(TenantContext::class);

        if (! $context->has()) {
            return false;
        }

        if ($record !== null && (int) $record->getAttribute('tenant_id') !== $context->id()) {
            return false;
        }

        $user->unsetRelation('roles')->unsetRelation('permissions');

        return $user->checkPermissionTo($permission);
    }
}
