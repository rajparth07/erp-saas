<?php

namespace App\Domain\Audit\Contracts;

use App\Domain\Audit\Exceptions\StatusChangedOutsideStateMachine;
use Illuminate\Database\Eloquent\Model;

/**
 * Implements StateMachineModel for models with status columns (system architecture §4). List
 * them in stateMachineFields();
 * an update that changes one of them is refused unless it comes from TransitionStatus, which
 * validates the move and writes status_transitions. The initial status is set on create.
 *
 * Bulk query updates (Model::query()->update([...])) don't fire model events; they must not
 * be used on status columns (code review).
 *
 * @phpstan-require-extends Model
 *
 * @phpstan-require-implements StateMachineModel
 */
trait HasStateMachine
{
    private bool $statusTransitionInProgress = false;

    public static function bootHasStateMachine(): void
    {
        static::updating(function (Model $model): void {
            if (! $model instanceof StateMachineModel || $model->isSavingStatusTransition()) {
                return;
            }

            foreach ($model->stateMachineFields() as $field) {
                if ($model->isDirty($field)) {
                    throw StatusChangedOutsideStateMachine::on($model, $field);
                }
            }
        });
    }

    public function isSavingStatusTransition(): bool
    {
        return $this->statusTransitionInProgress;
    }

    /**
     * Saves the record as part of a status transition. Called only by TransitionStatus.
     *
     * @internal
     */
    public function saveStatusTransition(): void
    {
        $this->statusTransitionInProgress = true;

        try {
            $this->save();
        } finally {
            $this->statusTransitionInProgress = false;
        }
    }
}
