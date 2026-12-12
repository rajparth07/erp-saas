<?php

namespace App\Domain\Attachments\Models;

use App\Domain\Attachments\Enums\AttachmentCategory;
use App\Domain\Tenancy\Support\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A file linked to a business record: attachments [T]. Stored on a private disk under
 * tenants/{business ulid}/{category}/{yyyy}/{mm}/{random}.{ext}. Addressed by its ULID in URLs.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $ulid
 * @property string $attachable_type
 * @property int $attachable_id
 * @property AttachmentCategory $category
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $checksum_sha256
 * @property int|null $uploaded_by
 * @property-read Model|null $attachable
 */
#[Table('attachments')]
#[DateFormat('Y-m-d H:i:s.v')]
class Attachment extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    protected $hidden = ['disk', 'path'];

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['category' => AttachmentCategory::class, 'size_bytes' => 'integer'];
    }
}
