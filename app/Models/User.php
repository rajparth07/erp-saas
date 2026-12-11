<?php

namespace App\Models;

use App\Domain\Notifications\Models\BusinessDatabaseNotification;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Domain\Tenancy\Support\TenantContext;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string $status
 * @property Carbon|null $last_login_at
 * @property string $locale
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token', 'roles', 'permissions'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    /**
     * Roles are per business (permission package teams mode, team = TenantContext), so role and
     * permission checks only answer for the current business. Without one, a user has none.
     */
    protected string $guard_name = 'web';

    /**
     * Match the column defaults, so a new model is complete before it is reloaded.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
        'locale' => 'en',
    ];

    /**
     * Relations whose rows depend on the current business (permission package teams mode).
     */
    private const array BUSINESS_RELATIONS = ['roles', 'permissions'];

    /**
     * The business each loaded business relation was loaded for.
     *
     * @var array<string, int|null>
     */
    private array $relationBusiness = [];

    /**
     * Records the business a roles or permissions relation is loaded for.
     *
     * @param  string  $relation
     * @param  mixed  $value
     * @return $this
     */
    public function setRelation($relation, $value)
    {
        if (in_array($relation, self::BUSINESS_RELATIONS, true)) {
            $this->relationBusiness[$relation] = app(TenantContext::class)->idOrNull();
        }

        return parent::setRelation($relation, $value);
    }

    /**
     * A roles or permissions relation loaded for another business (or none) counts as not loaded,
     * so it is read again for the current business. Without this, the same User object used in
     * two businesses (runAs loops, commands, jobs) would answer with the first business's roles.
     *
     * @param  string  $key
     */
    public function relationLoaded($key): bool
    {
        if (in_array($key, self::BUSINESS_RELATIONS, true) && parent::relationLoaded($key)) {
            $current = app(TenantContext::class)->idOrNull();

            if (! array_key_exists($key, $this->relationBusiness) || $this->relationBusiness[$key] !== $current) {
                $this->unsetRelation($key);
                unset($this->relationBusiness[$key]);

                return false;
            }
        }

        return parent::relationLoaded($key);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * The user's memberships in the current business. tenant_user is tenant-filtered, so this
     * returns at most the current tenant's membership and needs a tenant context.
     *
     * @return HasMany<TenantMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(TenantMembership::class);
    }

    /**
     * In-app notifications, stored per business (notifications [T]). Tenant-filtered like every
     * business record, so only the current business's notifications are returned.
     *
     * @return MorphMany<BusinessDatabaseNotification, $this>
     */
    public function notifications(): MorphMany
    {
        return $this->morphMany(BusinessDatabaseNotification::class, 'notifiable')->latest();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }
}
