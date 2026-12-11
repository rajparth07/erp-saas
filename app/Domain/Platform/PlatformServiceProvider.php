<?php

namespace App\Domain\Platform;

use App\Domain\Platform\Console\CreatePlatformAdminCommand;
use Illuminate\Support\ServiceProvider;

final class PlatformServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([CreatePlatformAdminCommand::class]);
        }
    }
}
