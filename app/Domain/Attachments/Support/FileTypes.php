<?php

namespace App\Domain\Attachments\Support;

/**
 * The file types the application accepts: extension => the content types (detected from the
 * file's bytes, not the browser's claim) that may carry it.
 */
final class FileTypes
{
    public const array MIME_TYPES = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'csv' => ['text/csv', 'text/plain', 'application/csv'],
        // Some libmagic versions report xlsx files as plain zip archives.
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
    ];

    public static function matches(string $extension, string $mimeType): bool
    {
        return in_array(strtolower($mimeType), self::MIME_TYPES[strtolower($extension)] ?? [], true);
    }
}
