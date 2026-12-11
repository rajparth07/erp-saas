<?php

namespace App\Domain\Identity\Exceptions;

use Illuminate\Validation\ValidationException;

/**
 * A team change that would break an access rule (staff-only permissions, manufacturer-only
 * portal access, last owner). Reported to the user as a validation error on the given field.
 */
final class AccessRuleViolation
{
    public static function on(string $field, string $message): ValidationException
    {
        return ValidationException::withMessages([$field => $message]);
    }
}
