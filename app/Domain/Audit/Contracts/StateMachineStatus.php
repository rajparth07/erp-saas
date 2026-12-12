<?php

namespace App\Domain\Audit\Contracts;

use BackedEnum;

/**
 * A status enum with an explicit transition map (system architecture §4, database design §5).
 * Status columns change only through App\Domain\Audit\Actions\TransitionStatus.
 *
 * Implement on a string-backed enum and use the HasTransitions trait.
 */
interface StateMachineStatus extends BackedEnum
{
    /**
     * The statuses this one may move to. Empty for a terminal status.
     *
     * @return list<static>
     */
    public function allowedTransitions(): array;

    /**
     * Whether moving into this status needs a reason (e.g. cancelled, on_hold, short_closed).
     */
    public function requiresReason(): bool;

    public function canTransitionTo(self $to): bool;

    public function isTerminal(): bool;
}
