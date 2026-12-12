<?php

namespace App\Domain\Audit\Contracts;

/**
 * A model whose status columns change only through TransitionStatus. Implement it with the
 * HasStateMachine trait.
 */
interface StateMachineModel
{
    /**
     * @return list<string> the status columns, each cast to a StateMachineStatus enum
     */
    public function stateMachineFields(): array;

    /**
     * Saves the record as part of a status transition. Called only by TransitionStatus.
     */
    public function saveStatusTransition(): void;

    public function isSavingStatusTransition(): bool;
}
