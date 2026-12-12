<?php

namespace App\Domain\Notifications\Models;

use App\Domain\Tenancy\Support\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Notifications\DatabaseNotification;

/**
 * An in-app notification (notifications [T]): Laravel's database notification with tenant_id.
 * A user sees only the notifications of the business they are working in.
 *
 * @property int $tenant_id
 */
#[DateFormat('Y-m-d H:i:s.v')]
class BusinessDatabaseNotification extends DatabaseNotification
{
    use BelongsToTenant;
}
