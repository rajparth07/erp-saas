<?php

namespace App\Domain\Tenancy\Exceptions;

use RuntimeException;

/**
 * Queued work for a business that no longer exists or whose status doesn't allow access.
 */
final class TenantInaccessible extends RuntimeException
{
    public static function forJob(string $job, int $tenantId): self
    {
        return new self("Job {$job} was not run: tenant {$tenantId} is missing or not accessible.");
    }
}
