<?php

namespace App\Domain\Audit\Enums;

/**
 * Where a status change came from (status_transitions.source).
 */
enum TransitionSource: string
{
    case Ui = 'ui';
    case Api = 'api';
    case Webhook = 'webhook';
    case Job = 'job';
    case System = 'system';
}
