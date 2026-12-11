<?php

namespace App\Domain\Attachments;

use App\Domain\Attachments\Models\Attachment;
use App\Domain\Attachments\Policies\AttachmentPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class AttachmentsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Attachment::class, AttachmentPolicy::class);
    }
}
