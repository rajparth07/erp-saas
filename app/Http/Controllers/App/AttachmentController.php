<?php

namespace App\Http\Controllers\App;

use App\Domain\Attachments\Actions\AttachmentDownloadUrl;
use App\Domain\Attachments\Models\Attachment;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class AttachmentController extends Controller
{
    /**
     * Sends the user to a short-lived signed link for the file, after the policy check.
     */
    public function show(Tenant $tenant, Attachment $attachment, AttachmentDownloadUrl $url): RedirectResponse
    {
        Gate::authorize('view', $attachment);

        return redirect()->away($url->handle($attachment));
    }
}
