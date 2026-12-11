<?php

namespace App\Domain\Attachments\Policies;

use App\Domain\Attachments\Models\Attachment;
use App\Domain\Tenancy\Support\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * A file is visible to whoever may view the record it is attached to (that record's policy).
 * Records without a policy keep their files hidden.
 */
final class AttachmentPolicy
{
    public function view(User $user, Attachment $attachment): bool
    {
        if ($attachment->tenant_id !== app(TenantContext::class)->idOrNull()) {
            return false;
        }

        $attachable = $attachment->attachable;

        return $attachable !== null && Gate::forUser($user)->allows('view', $attachable);
    }
}
