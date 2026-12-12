<?php

namespace App\Domain\Audit\Models;

use App\Domain\Audit\Enums\ActorType;
use App\Domain\Audit\Exceptions\AuditLogIsAppendOnly;
use App\Domain\Audit\Support\AppendOnlyBuilder;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * An audit log entry: audit_logs [AO]. Append-only: updates and deletes are refused. tenant_id is
 * the business the event happened in, or NULL for platform events.
 *
 * Not tenant-scoped (platform events have no business): written only by RecordAudit and read only
 * through App\Domain\Audit\Support\AuditLogs, which filters by business (architecture test).
 *
 * @property int $id
 * @property int|null $tenant_id
 * @property ActorType $actor_type
 * @property int|null $actor_id
 * @property string $event
 * @property string|null $auditable_type
 * @property int|null $auditable_id
 * @property array<string, mixed>|null $old_values
 * @property array<string, mixed>|null $new_values
 * @property array<string, mixed>|null $metadata
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $request_id
 * @property CarbonInterface $created_at
 */
#[Table('audit_logs')]
#[DateFormat('Y-m-d H:i:s.v')]
class AuditLog extends Model
{
    public const null UPDATED_AT = null;

    protected $guarded = ['id'];

    /**
     * Bulk updates and deletes are refused too (AppendOnlyBuilder).
     *
     * @return AppendOnlyBuilder<AuditLog>
     */
    public function newEloquentBuilder($query): AppendOnlyBuilder
    {
        /** @var AppendOnlyBuilder<AuditLog> $builder */
        $builder = new AppendOnlyBuilder($query);

        return $builder;
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw AuditLogIsAppendOnly::make());
        static::deleting(fn () => throw AuditLogIsAppendOnly::make());
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'actor_type' => ActorType::class,
            'old_values' => 'array',
            'new_values' => 'array',
            'metadata' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
