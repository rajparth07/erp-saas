<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Models\Invitation;

final class RevokeInvitation
{
    public function handle(Invitation $invitation): void
    {
        if ($invitation->isPending()) {
            $invitation->forceFill(['revoked_at' => now()])->save();
        }
    }
}
