<?php

namespace App\Domain\Tenancy\Actions;

use App\Domain\Tenancy\Enums\SequenceKey;
use App\Domain\Tenancy\Models\TenantSequence;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Hands out the next document number for the current business, e.g. ORD-000123. The row is
 * locked FOR UPDATE, so concurrent callers never get the same number. Call it inside the
 * transaction that saves the numbered record, so a rolled-back record doesn't burn a number.
 */
final class NextSequenceNumber
{
    public function handle(SequenceKey $key): string
    {
        return DB::transaction(function () use ($key): string {
            $sequence = TenantSequence::query()
                ->where('sequence_key', $key->value)
                ->lockForUpdate()
                ->first()
                ?? throw new RuntimeException("Sequence [{$key->value}] does not exist for the current tenant.");

            $value = $sequence->next_value;

            $sequence->next_value = $value + 1;
            $sequence->save();

            return $sequence->prefix.str_pad((string) $value, $sequence->padding, '0', STR_PAD_LEFT);
        });
    }
}
