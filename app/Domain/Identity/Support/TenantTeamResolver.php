<?php

namespace App\Domain\Identity\Support;

use App\Domain\Tenancy\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Spatie\Permission\Contracts\PermissionsTeamResolver;

/**
 * Makes the permission package's "current team" the current business. There is no separate team
 * state that could drift from TenantContext: without a business, a user has no roles and no
 * permissions. Switching business goes through TenantContext::runAs(), never through the package.
 */
final class TenantTeamResolver implements PermissionsTeamResolver
{
    public function getPermissionsTeamId(): ?int
    {
        return app(TenantContext::class)->idOrNull();
    }

    public function setPermissionsTeamId(int|string|Model|null $id): void
    {
        if ($id instanceof Model) {
            $id = $id->getKey();
        }

        if ($id !== null && (int) $id === app(TenantContext::class)->idOrNull()) {
            return;
        }

        throw new LogicException('Set the business with TenantContext::runAs(), not setPermissionsTeamId().');
    }
}
