<?php

namespace App\Support\Enums;

/**
 * Colour families of status badges. Kept small so statuses read the same everywhere: neutral
 * (no attention needed), info (in progress), success (done or healthy), warning (needs
 * attention), danger (blocked or failed).
 */
#[ExportToTypeScript]
enum BadgeTone: string
{
    case Neutral = 'neutral';
    case Info = 'info';
    case Success = 'success';
    case Warning = 'warning';
    case Danger = 'danger';
}
