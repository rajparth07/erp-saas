<?php

namespace Tests\Fixtures\Identity;

use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\TenantContext;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Test-only job: records whether a user holds refunds.approve in a business when the job runs.
 */
final class CheckPermissionJob implements ShouldQueue
{
    use Queueable;

    public static ?bool $result = null;

    public function __construct(public int $tenantId, public int $userId) {}

    public function handle(TenantContext $context): void
    {
        $tenant = Tenant::query()->findOrFail($this->tenantId);
        $user = User::query()->findOrFail($this->userId);

        self::$result = $context->runAs($tenant, fn () => $user->checkPermissionTo('refunds.approve'));
    }
}
