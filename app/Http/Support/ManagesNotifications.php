<?php

namespace App\Http\Support;

use App\Domain\Notifications\Models\BusinessDatabaseNotification;
use App\Domain\Notifications\Support\NotificationLinks;
use App\Domain\Tenancy\Enums\Portal;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The signed-in user's in-app notifications in the current business, shared by the notification
 * controllers of the three business portals. Users only ever reach their own notifications in
 * this business (User::notifications() is tenant-filtered); anything else is not found. A link
 * is followed only when it points into this business (NotificationLinks).
 */
trait ManagesNotifications
{
    abstract protected function portal(): Portal;

    public function index(Request $request, Tenant $tenant, #[CurrentUser] User $user): Response
    {
        $filters = $request->validate(['unread' => ['nullable', 'boolean']]);
        $unreadOnly = (bool) ($filters['unread'] ?? false);

        $page = $user->notifications()->reorder()
            ->when($unreadOnly, fn ($query) => $query->whereNull('read_at'))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->cursorPaginate(20)
            ->withQueryString();

        return Inertia::render($this->portal()->urlPrefix().'/notifications/index', [
            'notifications' => collect($page->items())->map(function (BusinessDatabaseNotification $notification) use ($tenant): array {
                $data = $notification->data;

                return [
                    'id' => $notification->id,
                    'title' => is_string($data['title'] ?? null) ? $data['title'] : 'Notification',
                    'body' => is_string($data['body'] ?? null) ? $data['body'] : null,
                    'has_link' => NotificationLinks::forBusiness($data['path'] ?? null, $tenant) !== null,
                    'read' => $notification->read_at !== null,
                    'created_at' => $notification->getAttribute('created_at')?->toIso8601String(),
                ];
            })->values(),
            'next' => $page->nextPageUrl(),
            'previous' => $page->previousPageUrl(),
            'filters' => ['unread' => $unreadOnly],
        ]);
    }

    /**
     * Marks one notification read; with open=1, then goes to its link when it has a safe one.
     */
    public function read(Request $request, Tenant $tenant, string $notification, #[CurrentUser] User $user): RedirectResponse
    {
        /** @var BusinessDatabaseNotification $found */
        $found = $user->notifications()->whereKey($notification)->firstOrFail();
        $found->markAsRead();

        $link = NotificationLinks::forBusiness($found->data['path'] ?? null, $tenant);

        return $request->boolean('open') && $link !== null ? redirect($link) : back();
    }

    public function readAll(Tenant $tenant, #[CurrentUser] User $user): RedirectResponse
    {
        $user->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }
}
