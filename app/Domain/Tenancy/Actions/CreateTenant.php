<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Enums\SequenceKey;
use App\Domain\Tenancy\Enums\TenantStatus;
use App\Domain\Tenancy\Events\TenantCreated;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Domain\Tenancy\Models\TenantSequence;
use App\Domain\Tenancy\Support\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates a business with its owner's membership and its document number sequences, in one
 * transaction. TenantCreated is dispatched inside the transaction, so per-business defaults of
 * other modules (default roles and the owner's role) are created atomically with the business.
 */
final class CreateTenant
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  array{legal_name?: string|null, gstin?: string|null, country_code?: string, currency?: string, timezone?: string, status?: TenantStatus}  $attributes
     *
     * @throws ValidationException
     */
    public function handle(string $name, string $slug, User $owner, array $attributes = []): Tenant
    {
        $data = Validator::make(
            ['name' => $name, 'slug' => $slug] + $attributes,
            [
                'name' => ['required', 'string', 'max:160'],
                'slug' => ['required', 'string', 'regex:'.Tenant::SLUG_PATTERN, Rule::notIn(Tenant::RESERVED_SLUGS), Rule::unique('tenants', 'slug')],
                'legal_name' => ['nullable', 'string', 'max:200'],
                'gstin' => ['nullable', 'string', 'size:15'],
                'country_code' => ['sometimes', 'string', 'size:2'],
                'currency' => ['sometimes', 'string', 'size:3'],
                'timezone' => ['sometimes', 'timezone:all'],
                'status' => ['sometimes', Rule::enum(TenantStatus::class)],
            ],
        )->validate();

        return DB::transaction(function () use ($data, $owner): Tenant {
            $tenant = Tenant::create($data + ['status' => TenantStatus::Trialing]);

            $this->context->runAs($tenant, function () use ($owner): void {
                TenantMembership::create([
                    'user_id' => $owner->id,
                    'status' => MembershipStatus::Active,
                    'portal_access' => [Portal::App],
                    'joined_at' => now(),
                ]);

                foreach (SequenceKey::cases() as $key) {
                    TenantSequence::create([
                        'sequence_key' => $key->value,
                        'prefix' => $key->prefix(),
                        'next_value' => 1,
                        'padding' => $key->padding(),
                    ]);
                }
            });

            event(new TenantCreated($tenant, $owner));

            return $tenant;
        });
    }
}
