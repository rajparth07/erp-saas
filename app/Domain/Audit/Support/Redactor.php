<?php

namespace App\Domain\Audit\Support;

/**
 * Removes secrets from values before they are stored in the audit log, at any depth.
 *
 * A key is split into words (snake_case, kebab-case, dots, spaces and camelCase), and it is
 * redacted when one of its words names a secret (password, token, secret, pin, otp …) or two
 * neighbouring words do (api key, card number, account number, recovery codes …). Matching whole
 * words keeps keys such as "passport_country" or "bypass_reason" readable. The model's hidden
 * fields are redacted too. Values are not scanned: callers must not put secrets in free text.
 */
final class Redactor
{
    public const string REDACTED = '[redacted]';

    private const array SECRET_WORDS = [
        'password', 'passwords', 'passwd', 'pwd', 'pass', 'passcode', 'passphrase',
        'secret', 'secrets', 'token', 'tokens', 'credential', 'credentials', 'signature',
        'otp', 'totp', 'pin', 'cvv', 'cvc', 'authorization', 'bearer', 'cookie', 'cookies', 'session', 'apikey',
    ];

    private const array SECRET_PAIRS = [
        'api key', 'private key', 'access key', 'secret key', 'signing key', 'encryption key',
        'recovery code', 'recovery codes', 'card number', 'account number', 'remember token',
    ];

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
            if (is_string($key) && (self::isSecret($key) || in_array(strtolower($key), $hidden, true))) {
                $clean[$key] = self::REDACTED;

                continue;
            }

            $clean[$key] = is_array($value) ? self::clean($value, $alsoHidden) : $value;
        }

        return $clean;
    }

    public static function isSecret(string $key): bool
    {
        $spaced = (string) preg_replace('/([a-z0-9])([A-Z])/', '$1 $2', $key);
        $words = preg_split('/[^a-z0-9]+/', strtolower($spaced), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (array_intersect($words, self::SECRET_WORDS) !== []) {
            return true;
        }

        $joined = ' '.implode(' ', $words).' ';

        foreach (self::SECRET_PAIRS as $pair) {
            if (str_contains($joined, " {$pair} ")) {
                return true;
            }
        }

        return false;
    }
}
