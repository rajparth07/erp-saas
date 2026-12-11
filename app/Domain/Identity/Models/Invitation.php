<?php

namespace App\Domain\Identity\Models;

use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Support\BelongsToTenant;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * An invitation to join a business: invitations [T]. Only the SHA-256 hash of the token is
 * stored; the token itself exists only in the emailed link.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $email
 * @property string $role_name
 * @property Collection<int, Portal> $portal_access
 * @property string $token_hash
 * @property int $invited_by
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $accepted_at
 * @property int|null $accepted_by
 * @property CarbonInterface|null $revoked_at
 * @property CarbonInterface|null $created_at
 */
#[Table('invitations')]
#[DateFormat('Y-m-d H:i:s.v')]
#[Hidden(['token_hash'])]
#[Fillable(['email', 'role_name', 'portal_access', 'token_hash', 'invited_by', 'expires_at'])]
class Invitation extends Model
{
    use BelongsToTenant;

    public const int VALID_DAYS = 7;

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function isPending(): bool
    {
        return $this->accepted_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'portal_access' => AsEnumCollection::of(Portal::class),
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
