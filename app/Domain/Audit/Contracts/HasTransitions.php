<?php

namespace App\Domain\Audit\Contracts;

/**
 * Default implementations for StateMachineStatus enums.
 *
 * @phpstan-require-implements StateMachineStatus
 */
trait HasTransitions
{
    public function canTransitionTo(StateMachineStatus $to): bool
    {
        return $to !== $this && in_array($to, $this->allowedTransitions(), true);
    }

    public function isTerminal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    public function requiresReason(): bool
    {
        return false;
    }
}
