<?php

namespace App\Domain\Idempotency\Console;

use App\Domain\Idempotency\Models\IdempotencyKey;
use App\Domain\Tenancy\Support\TenantContext;
use Illuminate\Console\Command;

/**
 * Deletes expired idempotency keys of every business. Scheduled daily (routes/console.php).
 */
final class PruneIdempotencyKeysCommand extends Command
{
    protected $signature = 'idempotency:prune';

    protected $description = 'Delete expired idempotency keys';

    public function handle(TenantContext $context): int
    {
        $deleted = $context->bypass('Pruning expired idempotency keys of every business', function (): int {
            $total = 0;

            do {
                $count = IdempotencyKey::query()->where('expires_at', '<', now())->limit(1000)->delete();
                $total += $count;
            } while ($count > 0);

            return $total;
        });

        $this->info("Deleted {$deleted} expired idempotency keys.");

        return self::SUCCESS;
    }
}
