<?php

namespace App\Http\Controllers\App;

use App\Domain\Audit\Enums\ActorType;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Audit\Support\AuditLogs;
use App\Domain\Identity\Models\Invitation;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Owner/Admin portal home. Every figure comes from a live query and is shown only to people
 * allowed to see its page (team.view for team figures, audit.view for recent activity). Order,
 * production, inventory and finance figures arrive with their modules (Dashboard v1, 3.9).
 */
final class DashboardController extends Controller
{
    public function __invoke(Tenant $tenant, #[CurrentUser] User $user): Response
    {
        $canSeeTeam = Gate::allows('viewAny', TenantMembership::class);
        $canSeeActivity = Gate::allows('viewAny', AuditLog::class);

        return Inertia::render('app/dashboard', [
            'team' => $canSeeTeam ? [
                'active' => TenantMembership::query()->where('status', MembershipStatus::Active)->count(),
                'suspended' => TenantMembership::query()->where('status', MembershipStatus::Suspended)->count(),
                'pending_invitations' => Invitation::query()
                    ->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())
                    ->count(),
            ] : null,
            'activity' => $canSeeActivity ? $this->recentActivity() : null,
        ]);
    }

    /**
     * @return array<int, array{id: int, label: string, actor: string, created_at: string}>
     */
    private function recentActivity(): array
    {
        $entries = AuditLogs::forCurrentBusiness()->orderByDesc('id')->limit(6)->get();
        $names = User::query()
            ->whereIn('id', $entries->where('actor_type', ActorType::User)->pluck('actor_id')->filter()->unique())
            ->pluck('name', 'id');

        return $entries->map(fn (AuditLog $log): array => [
            'id' => $log->id,
            'label' => AuditEvent::labelFor($log->event),
            'actor' => match ($log->actor_type) {
                ActorType::User => (string) ($names[$log->actor_id] ?? 'Former user'),
                ActorType::PlatformAdmin => 'Platform support',
                ActorType::System => 'System',
            },
            'created_at' => $log->created_at->toIso8601String(),
        ])->values()->all();
    }
}
