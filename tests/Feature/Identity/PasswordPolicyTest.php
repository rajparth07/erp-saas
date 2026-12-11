<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/*
| Password rules (milestone 2.3 review finding M6): at least 12 characters everywhere, plus the
| breached-password check in production. No composition rules.
*/

function passes(string $password): bool
{
    return Validator::make(['password' => $password], ['password' => Password::default()])->passes();
}

it('requires 12 characters and nothing else outside production', function (): void {
    expect(passes('elevenchars'))->toBeFalse()
        ->and(passes('twelvechars!'))->toBeTrue()
        ->and(passes('all lowercase words'))->toBeTrue();
});

it('accepts long passwords without mixed case or symbols in production, unless breached', function (): void {
    app()->detectEnvironment(fn () => 'production');

    $hash = strtoupper(sha1('correct horse battery staple'));
    Http::fake(['api.pwnedpasswords.com/range/'.substr($hash, 0, 5) => Http::response(substr($hash, 5).":42\r\n", 200)]);
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('', 200)]);

    expect(passes('all lowercase words'))->toBeTrue()
        ->and(passes('correct horse battery staple'))->toBeFalse()
        ->and(passes('short'))->toBeFalse();
});
