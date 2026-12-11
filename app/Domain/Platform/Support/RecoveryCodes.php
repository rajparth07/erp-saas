<?php

namespace App\Domain\Platform\Support;

use Illuminate\Support\Str;

final class RecoveryCodes
{
    /**
     * @return list<string>
     */
    public static function generate(int $count = 8): array
    {
        return array_map(fn () => Str::lower(Str::random(10).'-'.Str::random(10)), range(1, $count));
    }
}
