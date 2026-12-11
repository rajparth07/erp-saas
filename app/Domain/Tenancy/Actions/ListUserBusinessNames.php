<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Models\TenantMembership;
use App\Domain\Tenancy\Support\TenantContext;
use App\Models\User;

/**
 * Names of every business the user has a membership of, whatever its status. Reads only rows of
 * this user, through a logged bypass.
 */
final class ListUserBusinessNames
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @return list<string>
     */
    public function handle(User $user): array
    {
        /** @var list<string> $names */
        $names = $this->context->bypass('list the businesses a user belongs to before account deletion', fn () => TenantMembership::query()
            ->where('user_id', $user->id)
            ->with('tenant')
            ->get()
            ->map(fn (TenantMembership $membership) => (string) $membership->tenant?->name)
            ->sort()
            ->values()
            ->all());

        return $names;
    }
}
