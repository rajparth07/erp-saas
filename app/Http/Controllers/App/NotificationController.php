<?php

namespace App\Http\Controllers\App;

use App\Domain\Notifications\Models\BusinessDatabaseNotification;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;

/**
 * Marks in-app notifications as read. Users only ever reach their own notifications in the
 * current business; anything else is not found.
 */
final class NotificationController extends Controller
{
    public function read(Tenant $tenant, string $notification, #[CurrentUser] User $user): RedirectResponse
    {
        /** @var BusinessDatabaseNotification $found */
        $found = $user->notifications()->whereKey($notification)->firstOrFail();
        $found->markAsRead();

        return back();
    }

    public function readAll(Tenant $tenant, #[CurrentUser] User $user): RedirectResponse
    {
        $user->unreadNotifications()->update(['read_at' => now()]);

        return back();
    }
}
