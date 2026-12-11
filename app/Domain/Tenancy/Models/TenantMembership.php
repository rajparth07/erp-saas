<?php

namespace App\Domain\Tenancy\Models;

use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Support\BelongsToTenant;
use App\Models\User;
use Carbon\CarbonInterface;
use Database\Factories\TenantMembershipFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * A user's membership of a business: tenant_user [T].
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property MembershipStatus $status
 * @property Collection<int, Portal> $portal_access
 * @property CarbonInterface|null $joined_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Table('tenant_user')]
#[DateFormat('Y-m-d H:i:s.v')]
#[UseFactory(TenantMembershipFactory::class)]
#[Fillable(['user_id', 'status', 'portal_access', 'joined_at'])]
class TenantMembership extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<TenantMembershipFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->status === MembershipStatus::Active;
    }

    public function canUsePortal(Portal $portal): bool
    {
        return $this->portal_access->contains($portal);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => MembershipStatus::class,
            'portal_access' => AsEnumCollection::of(Portal::class),
            'joined_at' => 'datetime',
        ];
    }
}
