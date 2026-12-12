<?php

namespace Tests\Fixtures\Audit\Notifications;

use App\Domain\Notifications\Support\BusinessNotification;
use App\Domain\Notifications\Support\NotificationChannel;
use Illuminate\Notifications\Messages\MailMessage;

final class ParcelDelayed extends BusinessNotification
{
    public function __construct(public readonly string $reference)
    {
        parent::__construct();
    }

    public function eventKey(): string
    {
        return 'fixture.parcel_delayed';
    }

    public function defaultChannels(): array
    {
        return [NotificationChannel::Database, NotificationChannel::Mail];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return ['reference' => $this->reference];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject("Parcel {$this->reference} is delayed")->line('A parcel is running late.');
    }
}
