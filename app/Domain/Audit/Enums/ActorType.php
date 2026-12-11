<?php

namespace App\Domain\Audit\Enums;

/**
 * Who did something: a business user, a platform admin, or the system (jobs, console, webhooks).
 */
enum ActorType: string
{
    case User = 'user';
    case PlatformAdmin = 'platform_admin';
    case System = 'system';
}
