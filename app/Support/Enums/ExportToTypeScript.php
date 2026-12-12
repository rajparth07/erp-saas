<?php

namespace App\Support\Enums;

use Attribute;

/**
 * Marks a PHP enum for `php artisan enums:typescript`, which writes its values (and labels and
 * badge tones, when it has them) to resources/js/types/generated/enums.ts. The front end then
 * never repeats enum values by hand (system architecture §11.1).
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class ExportToTypeScript {}
