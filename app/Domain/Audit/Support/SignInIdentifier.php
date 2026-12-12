<?php

namespace App\Domain\Audit\Support;

use Illuminate\Support\Str;

/**
 * What a failed sign-in may store about the identifier that was typed. A well-formed email
 * (at most 255 characters) is stored lower-cased; anything else may be a password typed into
 * the email field, so only a keyed hash is kept, which can match repeat attempts but can't be
 * read back.
 */
final class SignInIdentifier
{
    /**
     * @return array{email: string|null, identifier_hash?: string}
     */
    public static function describe(mixed $raw): array
    {
        if (! is_string($raw) || $raw === '') {
            return ['email' => null];
        }

        $email = Str::lower(trim($raw));

        if (strlen($email) <= 255 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            return ['email' => $email];
        }

        return ['email' => null, 'identifier_hash' => hash_hmac('sha256', $raw, (string) config('app.key'))];
    }

    public static function emailOrNull(mixed $raw): ?string
    {
        return self::describe($raw)['email'];
    }
}
