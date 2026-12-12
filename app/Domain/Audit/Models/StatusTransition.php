<?php

namespace App\Domain\Audit\Models;

use App\Domain\Audit\Enums\ActorType;
use App\Domain\Audit\Enums\TransitionSource;
use App\Domain\Audit\Exceptions\AuditLogIsAppendOnly;
use App\Domain\Audit\Support\AppendOnlyBuilder;
use App\Domain\Tenancy\Support\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * One status change of a record: status_transitions [T][AO]. Written only by TransitionStatus, in
 * the same transaction as the change. Append-only.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $subject_type
 * @property int $subject_id
 * @property string $field
 * @property string|null $from_status
 * @property string $to_status
 * @property string|null $reason
 * @property TransitionSource $source
 * @property ActorType $actor_type
 * @property int|null $actor_id
 * @property array<string, mixed>|null $metadata
 * @property string|null $request_id
 * @property CarbonInterface $occurred_at
 * @property CarbonInterface $created_at
 */
#[Table('status_transitions')]
#[DateFormat('Y-m-d H:i:s.v')]
class StatusTransition extends Model
{
    use BelongsToTenant;

    public const null UPDATED_AT = null;

    protected $guarded = ['id'];

    /**
     * Bulk updates and deletes are refused too (AppendOnlyBuilder).
     *
     * @return AppendOnlyBuilder<StatusTransition>
     */
    public function newEloquentBuilder($query): AppendOnlyBuilder
    {
        /** @var AppendOnlyBuilder<StatusTransition> $builder */
        $builder = new AppendOnlyBuilder($query);

        return $builder;
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw AuditLogIsAppendOnly::make('status_transitions'));
        static::deleting(fn () => throw AuditLogIsAppendOnly::make('status_transitions'));
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'source' => TransitionSource::class,
            'actor_type' => ActorType::class,
            'metadata' => 'array',
            'occurred_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
