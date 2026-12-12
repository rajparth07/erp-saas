<?php

namespace App\Domain\Notifications\Actions;

use App\Domain\Notifications\Models\NotificationPreference;
use App\Domain\Notifications\Support\NotificationChannel;
use App\Models\User;

/**
 * Saves the channels a user wants for one kind of notification in the current business.
 */
final class SetNotificationPreference
{
    /**
     * @param  list<NotificationChannel>  $channels  empty to turn the notification off
     */
    public function handle(User $user, string $eventKey, array $channels): NotificationPreference
    {
        return NotificationPreference::query()->updateOrCreate(
            ['user_id' => $user->id, 'event_key' => $eventKey],
            ['channels' => array_values(array_unique(array_map(fn (NotificationChannel $c) => $c->value, $channels)))],
        );
    }
}
