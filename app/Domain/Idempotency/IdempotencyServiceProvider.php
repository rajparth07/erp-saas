<?php

namespace App\Domain\Idempotency;

use App\Domain\Idempotency\Console\PruneIdempotencyKeysCommand;
use Illuminate\Support\ServiceProvider;

final class IdempotencyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([PruneIdempotencyKeysCommand::class]);
        }
    }
}
