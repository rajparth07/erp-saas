<?php

namespace App\Domain\Attachments\Actions;

use App\Domain\Attachments\Enums\AttachmentCategory;
use App\Domain\Attachments\Models\Attachment;
use App\Domain\Attachments\Support\FileTypes;
use App\Domain\Tenancy\Support\TenantContext;
use App\Models\User;
use finfo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Stores an uploaded file for a business record (system architecture §10): the extension must be
 * allowed for the category and match the content type detected from the file itself; the size
 * is limited; the stored name is random; a SHA-256 checksum is kept. If saving the record fails
 * the file is removed again.
 */
final class StoreAttachment
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @throws ValidationException
     */
    public function handle(UploadedFile $file, Model $attachable, AttachmentCategory $category, ?User $uploader, string $field = 'file'): Attachment
    {
        $tenant = $this->context->tenant();

        if ((int) $attachable->getAttribute('tenant_id') !== $tenant->id) {
            throw ValidationException::withMessages([$field => __('The file can only be attached to this business\'s records.')]);
        }

        $extension = strtolower($file->getClientOriginalExtension());
        // Detected from the file's bytes; the browser's claimed type is ignored.
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file((string) $file->getRealPath());
        $maxKb = (int) config('attachments.max_kilobytes');

        if (! $file->isValid()) {
            throw ValidationException::withMessages([$field => __('The file could not be uploaded.')]);
        }

        if (! in_array($extension, $category->allowedExtensions(), true) || ! FileTypes::matches($extension, $mime)) {
            throw ValidationException::withMessages([$field => __('This file type is not allowed. Allowed: :types.', ['types' => implode(', ', $category->allowedExtensions())])]);
        }

        if ($file->getSize() === false || $file->getSize() > $maxKb * 1024) {
            throw ValidationException::withMessages([$field => __('The file may not be larger than :size MB.', ['size' => round($maxKb / 1024, 1)])]);
        }

        $disk = (string) config('attachments.disk');
        $ulid = (string) Str::ulid();
        $directory = sprintf('tenants/%s/%s/%s', $tenant->ulid, $category->value, now()->format('Y/m'));
        $name = strtolower($ulid).'.'.$extension;
        $path = Storage::disk($disk)->putFileAs($directory, $file, $name, ['visibility' => 'private']);

        if ($path === false) {
            throw ValidationException::withMessages([$field => __('The file could not be stored. Try again.')]);
        }

        try {
            return DB::transaction(fn () => Attachment::query()->create([
                'ulid' => $ulid,
                'attachable_type' => $attachable->getMorphClass(),
                'attachable_id' => $attachable->getKey(),
                'category' => $category,
                'disk' => $disk,
                'path' => $path,
                'original_name' => Str::limit(basename($file->getClientOriginalName()), 250, ''),
                'mime_type' => $mime,
                'size_bytes' => (int) $file->getSize(),
                'checksum_sha256' => (string) hash_file('sha256', (string) $file->getRealPath()),
                'uploaded_by' => $uploader?->id,
            ]));
        } catch (Throwable $e) {
            Storage::disk($disk)->delete($path);

            throw $e;
        }
    }
}
