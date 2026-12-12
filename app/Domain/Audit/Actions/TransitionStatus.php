<?php

namespace App\Domain\Audit\Actions;

use App\Domain\Audit\Contracts\StateMachineModel;
use App\Domain\Audit\Contracts\StateMachineStatus;
use App\Domain\Audit\Enums\TransitionSource;
use App\Domain\Audit\Events\StatusChanged;
use App\Domain\Audit\Exceptions\IllegalStatusTransition;
use App\Domain\Audit\Exceptions\StatusChangedOutsideStateMachine;
use App\Domain\Audit\Models\StatusTransition;
use App\Domain\Audit\Support\Actor;
use App\Domain\Tenancy\Exceptions\TenantMismatch;
use App\Domain\Tenancy\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The only way to change a status column (system architecture §4). In one transaction: lock the
 * record, check the move against the status enum's transition map, save, and write
 * status_transitions. StatusChanged is dispatched after commit. Illegal moves are refused
 * (IllegalStatusTransition) and logged; nothing is written.
 */
final class TransitionStatus
{
    public const int MAX_REASON_LENGTH = 500;

    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  array<string, mixed>  $metadata
     *
     * @throws IllegalStatusTransition
     */
    public function handle(
        Model $subject,
        string $field,
        StateMachineStatus $to,
        TransitionSource $source,
        ?string $reason = null,
        array $metadata = [],
        ?Actor $actor = null,
    ): StatusTransition {
        $tenantId = $this->context->id();

        if ((int) $subject->getAttribute('tenant_id') !== $tenantId) {
            throw TenantMismatch::onCreate(StatusTransition::class, (int) $subject->getAttribute('tenant_id'), $tenantId);
        }

        if (! $subject instanceof StateMachineModel || ! in_array($field, $subject->stateMachineFields(), true)) {
            throw StatusChangedOutsideStateMachine::unsupported($subject, $field);
        }

        // The record is reloaded under a lock; other unsaved changes on the caller's copy would
        // be lost without notice.
        if ($subject->isDirty()) {
            throw StatusChangedOutsideStateMachine::unsavedChanges($subject);
        }

        $actor ??= Actor::current();
        $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;

        if ($reason !== null && mb_strlen($reason) > self::MAX_REASON_LENGTH) {
            throw IllegalStatusTransition::reasonTooLong(self::MAX_REASON_LENGTH);
        }

        $transition = DB::transaction(function () use ($subject, $field, $to, $source, $reason, $metadata, $actor): StatusTransition {
            /** @var Model&StateMachineModel $locked */
            $locked = $subject->newQuery()->whereKey($subject->getKey())->lockForUpdate()->firstOrFail();
            $current = $locked->getAttribute($field);
            $from = $current instanceof StateMachineStatus ? $current : ($current === null ? null : $to::tryFrom($current));

            $this->assertAllowed($subject, $field, $from, $to, $reason);

            $locked->setAttribute($field, $to);
            $locked->saveStatusTransition();

            $transition = StatusTransition::query()->create([
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->getKey(),
                'field' => $field,
                'from_status' => $from?->value,
                'to_status' => $to->value,
                'reason' => $reason,
                'source' => $source,
                'actor_type' => $actor->type,
                'actor_id' => $actor->id,
                'metadata' => $metadata === [] ? null : $metadata,
                'request_id' => Context::get('request_id'),
                'occurred_at' => now(),
                'created_at' => now(),
            ]);

            $subject->setRawAttributes($locked->getAttributes(), sync: true);

            DB::afterCommit(fn () => event(new StatusChanged($subject, $transition)));

            return $transition;
        });

        return $transition;
    }

    private function assertAllowed(Model $subject, string $field, ?StateMachineStatus $from, StateMachineStatus $to, ?string $reason): void
    {
        $error = match (true) {
            $from === null => IllegalStatusTransition::notAllowed($field, null, (string) $to->value),
            $from === $to => IllegalStatusTransition::unchanged($field, (string) $to->value),
            ! $from->canTransitionTo($to) => IllegalStatusTransition::notAllowed($field, (string) $from->value, (string) $to->value),
            $to->requiresReason() && $reason === null => IllegalStatusTransition::reasonRequired($field, (string) $to->value),
            default => null,
        };

        if ($error !== null) {
            Log::warning('status.transition_refused', [
                'subject' => $subject->getMorphClass().'#'.$subject->getKey(),
                'field' => $field,
                'from' => $from?->value,
                'to' => $to->value,
                'reason' => $error->getMessage(),
            ]);

            throw $error;
        }
    }
}
