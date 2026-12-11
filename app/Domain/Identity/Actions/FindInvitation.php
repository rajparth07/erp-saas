<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\Invitation;
use App\Domain\Tenancy\Support\TenantContext;

/**
 * Looks up an invitation by the token from its link. The token identifies the business, so this
 * is a lookup across businesses by an unguessable hash, through a logged bypass.
 */
final class FindInvitation
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(string $token): ?Invitation
    {
        if (strlen($token) !== 64) {
            return null;
        }

        return $this->context->bypass('look up an invitation by its link token', fn () => Invitation::query()
            ->with('tenant')
            ->where('token_hash', Invitation::hashToken($token))
            ->first());
    }
}
