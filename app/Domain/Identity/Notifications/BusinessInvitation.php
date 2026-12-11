<?php

namespace App\Domain\Identity\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The invitation email. Queued; it carries only display strings and the link, no models, so the
 * queued job never reads business data.
 */
final class BusinessInvitation extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $businessName,
        public readonly string $inviterName,
        public readonly string $roleLabel,
        public readonly string $url,
        public readonly string $expiresOn,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("You're invited to join {$this->businessName}")
            ->line("{$this->inviterName} has invited you to join {$this->businessName} as {$this->roleLabel}.")
            ->action('View invitation', $this->url)
            ->line("This invitation expires on {$this->expiresOn}. If you weren't expecting it, you can ignore this email.");
    }
}
