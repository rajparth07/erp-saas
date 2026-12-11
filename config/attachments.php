<?php

/*
| Business file uploads (system architecture §10). Allowed types per category are in
| App\Domain\Attachments\Enums\AttachmentCategory.
*/

return [
    // Disk for attachments: "attachments" (private local disk) in development, "s3" in production.
    'disk' => env('ATTACHMENTS_DISK', 'attachments'),

    // Largest file accepted, in kilobytes.
    'max_kilobytes' => (int) env('ATTACHMENTS_MAX_KB', 20480),

    // How long a download link works (at most 10 minutes).
    'url_minutes' => 5,
];
