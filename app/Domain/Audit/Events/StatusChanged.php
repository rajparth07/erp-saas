<?php

namespace App\Domain\Audit\Events;

use App\Domain\Audit\Models\StatusTransition;
use Illuminate\Database\Eloquent\Model;

/**
 * Dispatched after the transaction of a status change commits. Modules listen to recompute
 * derived statuses (e.g. RecalculateOrderSummary).
 */
final readonly class StatusChanged
{
    public function __construct(public Model $subject, public StatusTransition $transition) {}
}
