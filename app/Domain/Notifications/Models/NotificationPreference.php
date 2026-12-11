<?php

namespace App\Domain\Notifications\Models;

use App\Domain\Tenancy\Support\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Which channels a user wants for one kind of notification in one business:
 * notification_preferences [T].
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $user_id
 * @property string $event_key
 * @property list<string> $channels
 */
#[Table('notification_preferences')]
#[DateFormat('Y-m-d H:i:s.v')]
class NotificationPreference extends Model
{
    use BelongsToTenant;

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['channels' => 'array'];
    }
}
