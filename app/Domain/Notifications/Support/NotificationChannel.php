<?php

namespace App\Domain\Notifications\Support;

/**
 * Channels a business notification can use. WhatsApp arrives with its integration (milestone 4.x).
 */
enum NotificationChannel: string
{
    case Database = 'database';
    case Mail = 'mail';
}
