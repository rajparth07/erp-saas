<?php

namespace Tests\Fixtures\Audit\Notifications;

use App\Domain\Notifications\Support\BusinessNotification;
use App\Domain\Notifications\Support\NotificationChannel;
use App\Domain\Notifications\Support\NotificationMessage;
use Illuminate\Notifications\Messages\MailMessage;

final class ParcelDelayed extends BusinessNotification
{
    public function __construct(public readonly string $reference, public readonly ?string $path = null)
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

    public function toMessage(object $notifiable): NotificationMessage
    {
        return new NotificationMessage(
            title: "Parcel {$this->reference} is delayed",
            body: 'A parcel is running late.',
            path: $this->path,
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject("Parcel {$this->reference} is delayed")->line('A parcel is running late.');
    }
}
