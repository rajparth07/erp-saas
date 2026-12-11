<?php

namespace Database\Factories;

use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Creates the tenant row only. Use App\Domain\Tenancy\Actions\CreateTenant when the owner
 * membership and sequences are needed too.
 *
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::limit(Str::slug($name), 50, '').'-'.Str::lower(Str::random(6)),
            'country_code' => 'IN',
            'currency' => 'INR',
            'timezone' => 'Asia/Kolkata',
            'status' => TenantStatus::Active,
            'settings' => [],
        ];
    }

    public function status(TenantStatus $status): static
    {
        return $this->state(['status' => $status]);
    }
}
