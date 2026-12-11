<?php

namespace App\Domain\Identity;

use App\Domain\Identity\Console\SeedDefaultRolesCommand;
use App\Domain\Identity\Listeners\SetUpBusinessRoles;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Identity\Models\Role;
use App\Domain\Identity\Policies\BusinessSettingsPolicy;
use App\Domain\Identity\Policies\InvitationPolicy;
use App\Domain\Identity\Policies\MembershipPolicy;
use App\Domain\Identity\Policies\RolePolicy;
use App\Domain\Tenancy\Events\TenantCreated;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\PermissionRegistrar;

final class IdentityServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Event::listen(TenantCreated::class, SetUpBusinessRoles::class);

        Event::listen(function (Login $event): void {
            if ($event->guard === 'web' && $event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });

        // A queue worker is a long-running process: the permission package keeps its permission
        // list in memory for the life of the process. Drop it before every job so each job reads
        // the shared cache, which is cleared whenever roles or permissions change.
        Event::listen(function (JobProcessing $event): void {
            $this->app->make(PermissionRegistrar::class)->clearPermissionsCollection();
        });

        Gate::policy(TenantMembership::class, MembershipPolicy::class);
        Gate::policy(Invitation::class, InvitationPolicy::class);
        Gate::policy(Role::class, RolePolicy::class);
        Gate::policy(Tenant::class, BusinessSettingsPolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([SeedDefaultRolesCommand::class]);
        }
    }
}
