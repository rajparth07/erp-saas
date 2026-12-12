<?php

namespace App\Domain\Audit\Exceptions;

use Illuminate\Database\Eloquent\Model;
use LogicException;

final class StatusChangedOutsideStateMachine extends LogicException
{
    public static function on(Model $model, string $field): self
    {
        return new self("The {$field} of ".$model::class.' changes only through App\\Domain\\Audit\\Actions\\TransitionStatus.');
    }

    public static function unsupported(Model $model, string $field): self
    {
        return new self($model::class." must use HasStateMachine and list {$field} in stateMachineFields().");
    }

    public static function unsavedChanges(Model $model): self
    {
        return new self('Save or discard the other changes to '.$model::class.' before changing its status: the transition reloads the record and would lose them.');
    }
}
