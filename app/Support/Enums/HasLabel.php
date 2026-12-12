<?php

namespace App\Support\Enums;

/**
 * An enum with a human-readable label per case.
 */
interface HasLabel
{
    public function label(): string;
}
