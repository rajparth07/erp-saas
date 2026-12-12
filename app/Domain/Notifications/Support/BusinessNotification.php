<?php

namespace App\Domain\Notifications\Support;

use App\Domain\Notifications\Jobs\RestoreNotificationTenant;
use App\Domain\Notifications\Models\NotificationPreference;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Domain\Tenancy\Models\TenantMembership;
use App\Domain\Tenancy\Support\TenantContext;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Base class for notifications about a business's work (system architecture §9, §11). Queued on
 * the "notifications" queue and delivered in the business it was sent from: the in-app copy is
 * stored with that business, and the user's preferences for that business decide the channels.
 *
 * Only active members of the business receive it (shouldSend()).
 *
 * Subclasses give an eventKey(), the default channels, toMessage() for the in-app copy (title,
 * body and a link inside the business; see NotificationMessage) and, when mail is a channel,
 * toMail().
 */
abstract class BusinessNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public readonly int $tenantId;

    public function __construct()
    {
        $this->tenantId = app(TenantContext::class)->id();
        $this->onQueue('notifications');
        $this->afterCommit();
    }

    /**
     * A stable key for preferences, e.g. "orders.cod_unconfirmed".
     */
    abstract public function eventKey(): string;

    /**
     * Channels used when the user has no preference for this event.
     *
     * @return list<NotificationChannel>
     */
    public function defaultChannels(): array
    {
        return [NotificationChannel::Database];
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = array_map(fn (NotificationChannel $c) => $c->value, $this->defaultChannels());

        if ($notifiable instanceof User) {
            $preference = NotificationPreference::query()
                ->where('user_id', $notifiable->id)
                ->where('event_key', $this->eventKey())
                ->first();

            if ($preference !== null) {
                $known = array_map(fn (NotificationChannel $c) => $c->value, NotificationChannel::cases());
                $channels = array_values(array_intersect($preference->channels, $known));
            }
        }

        return $channels;
    }

    /**
     * Checked when each channel is delivered (for queued notifications, in the worker): only an
     * active member of the business receives it. Suspended members, people who left, and anyone
     * who was never a member get nothing, by any channel.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        $context = app(TenantContext::class);

        if (! $notifiable instanceof User || $context->idOrNull() !== $this->tenantId) {
            return false;
        }

        return TenantMembership::query()
            ->where('user_id', $notifiable->id)
            ->where('status', MembershipStatus::Active)
            ->exists();
    }

    /**
     * @return list<object>
     */
    public function middleware(object $notifiable, string $channel): array
    {
        return [new RestoreNotificationTenant($this->tenantId)];
    }

    /**
     * The in-app copy.
     */
    abstract public function toMessage(object $notifiable): NotificationMessage;

    /**
     * Stored as the in-app notification's data. Always the NotificationMessage shape, so every
     * notification can be listed the same way.
     *
     * @return array{title: string, body: string|null, path: string|null}
     */
    final public function toArray(object $notifiable): array
    {
        return $this->toMessage($notifiable)->toArray();
    }

    public function databaseType(object $notifiable): string
    {
        return $this->eventKey();
    }
}
