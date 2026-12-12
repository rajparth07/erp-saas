<?php

namespace App\Support\Enums;

/**
 * An enum shown as a status badge: the single source of each case's label and colour
 * (StatusBadge on the front end reads both from the generated file).
 */
interface HasBadge extends HasLabel
{
    public function tone(): BadgeTone;
}
