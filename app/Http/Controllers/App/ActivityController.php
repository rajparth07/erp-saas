<?php

namespace App\Http\Controllers\App;

use App\Domain\Audit\Enums\ActorType;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Models\AuditLog;
use App\Domain\Audit\Support\AuditLogs;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Read-only activity log of the business (milestone 2.4): who did what and when. Entries are
 * never changed or removed. Sign-in attempts are platform events and are not listed here.
 */
final class ActivityController extends Controller
{
    private const int PER_PAGE = 50;

    public function index(Request $request, Tenant $tenant): Response
    {
        Gate::authorize('viewAny', AuditLog::class);

        $filters = $request->validate([
            'event' => ['nullable', 'string', Rule::in(array_map(fn (AuditEvent $e) => $e->value, AuditEvent::cases()))],
        ]);

        $page = AuditLogs::forCurrentBusiness()
            ->when($filters['event'] ?? null, fn ($query, string $event) => $query->where('event', $event))
            ->orderByDesc('id')
            ->cursorPaginate(self::PER_PAGE)
            ->withQueryString();

        $userIds = collect($page->items())
            ->filter(fn (AuditLog $log) => $log->actor_type === ActorType::User && $log->actor_id !== null)
            ->pluck('actor_id')->unique()->values();
        $names = User::query()->whereIn('id', $userIds)->pluck('name', 'id');

        $events = AuditLogs::forCurrentBusiness()->distinct()->orderBy('event')->pluck('event');

        return Inertia::render('app/activity/index', [
            'entries' => collect($page->items())->map(fn (AuditLog $log): array => [
                'id' => $log->id,
                'event' => $log->event,
                'label' => AuditEvent::labelFor($log->event),
                'actor' => match ($log->actor_type) {
                    ActorType::User => $names[$log->actor_id] ?? 'Former user',
                    ActorType::PlatformAdmin => 'Platform support',
                    ActorType::System => 'System',
                },
                'subject' => $log->auditable_type === null ? null : class_basename($log->auditable_type).' #'.$log->auditable_id,
                'old' => $log->old_values,
                'new' => $log->new_values,
                'metadata' => $log->metadata,
                'ip_address' => $log->ip_address,
                'request_id' => $log->request_id,
                'created_at' => $log->created_at->toIso8601String(),
            ])->values(),
            'next' => $page->nextPageUrl(),
            'previous' => $page->previousPageUrl(),
            'events' => $events->map(fn (string $event) => ['value' => $event, 'label' => AuditEvent::labelFor($event)])->values(),
            'filters' => ['event' => $filters['event'] ?? null],
        ]);
    }
}
