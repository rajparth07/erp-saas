<?php

namespace App\Domain\Identity\Actions;

use App\Domain\Audit\Actions\RecordAudit;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Identity\Models\Invitation;

final class RevokeInvitation
{
    public function __construct(private readonly RecordAudit $audit) {}

    public function handle(Invitation $invitation): void
    {
        if ($invitation->isPending()) {
            $invitation->forceFill(['revoked_at' => now()])->save();

            $this->audit->handle(AuditEvent::InvitationRevoked, $invitation, metadata: ['email' => $invitation->email, 'role' => $invitation->role_name]);
        }
    }
}
