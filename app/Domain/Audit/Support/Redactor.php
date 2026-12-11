<?php

namespace App\Domain\Audit\Support;

/**
 * Removes secrets from values before they are stored in the audit log: any key that names a
 * password, token, secret, key or credential, at any depth, plus fields a model declares hidden.
 */
final class Redactor
{
    public const string REDACTED = '[redacted]';

    private const string SENSITIVE = '/pass(word|code|phrase)?|secret|token|api[_-]?key|private[_-]?key|credential|signature|recovery[_-]?codes?|remember|authorization|cookie|otp|cvv|card[_-]?number/i';

    /**
     * @param  array<array-key, mixed>  $values
     * @param  array<string>  $alsoHidden  extra keys to remove (e.g. a model's $hidden)
     * @return array<array-key, mixed>
     */
    public static function clean(array $values, array $alsoHidden = []): array
    {
        $hidden = array_map('strtolower', $alsoHidden);
        $clean = [];

        foreach ($values as $key => $value) {
            if (is_string($key) && (preg_match(self::SENSITIVE, $key) === 1 || in_array(strtolower($key), $hidden, true))) {
                $clean[$key] = self::REDACTED;

                continue;
            }

            $clean[$key] = is_array($value) ? self::clean($value, $alsoHidden) : $value;
        }

        return $clean;
    }
}
