<?php

namespace App\Domain\Attachments\Actions;

use App\Domain\Attachments\Models\Attachment;
use Illuminate\Support\Facades\Storage;

/**
 * A signed download link for an attachment that expires after config('attachments.url_minutes')
 * (never more than 10). Callers check the AttachmentPolicy first.
 */
final class AttachmentDownloadUrl
{
    public function handle(Attachment $attachment): string
    {
        $minutes = min(10, max(1, (int) config('attachments.url_minutes')));
        $name = str_replace(['"', '\\', "\r", "\n"], '', $attachment->original_name);

        return Storage::disk($attachment->disk)->temporaryUrl($attachment->path, now()->addMinutes($minutes), [
            'ResponseContentDisposition' => 'attachment; filename="'.$name.'"',
            'ResponseContentType' => $attachment->mime_type,
        ]);
    }
}
