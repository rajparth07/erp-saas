<?php

namespace App\Domain\Tenancy\Models;

use App\Domain\Tenancy\Enums\TenantStatus;
use Carbon\CarbonInterface;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A business using the SaaS: tenants [G][SD]. Global table, so it is not tenant-filtered.
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string $slug
 * @property string|null $legal_name
 * @property string|null $gstin
 * @property string $country_code
 * @property string $currency
 * @property string $timezone
 * @property TenantStatus $status
 * @property array<string, mixed> $settings
 * @property CarbonInterface|null $onboarded_at
 * @property CarbonInterface|null $suspended_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $deleted_at
 */
#[Table('tenants')]
#[DateFormat('Y-m-d H:i:s.v')]
#[UseFactory(TenantFactory::class)]
#[Fillable(['name', 'slug', 'legal_name', 'gstin', 'country_code', 'currency', 'timezone', 'status', 'settings'])]
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, HasUlids, SoftDeletes;

    /**
     * Slugs that would clash with routes or be confusing as a business URL.
     */
    public const array RESERVED_SLUGS = [
        'admin', 'api', 'app', 'assets', 'auth', 'billing', 'build', 'dashboard', 'docs', 'help',
        'integrations', 'login', 'logout', 'platform', 'portal', 'register', 'settings', 'status',
        'storage', 'support', 'up', 'warehouse', 'webhooks', 'www',
    ];

    public const string SLUG_PATTERN = '/^[a-z0-9](?:[a-z0-9-]{1,62}[a-z0-9])$/';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'country_code' => 'IN',
        'currency' => 'INR',
        'timezone' => 'Asia/Kolkata',
        'settings' => '{}',
    ];

    /**
     * The ULID is a secondary public identifier (file paths, exports); the primary key stays
     * an auto-increment integer for composite foreign keys.
     *
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * Memberships of this business. Tenant-filtered, so it needs this tenant as the context.
     *
     * @return HasMany<TenantMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(TenantMembership::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'settings' => 'array',
            'onboarded_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }
}
