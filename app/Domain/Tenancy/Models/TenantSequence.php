<?php

namespace App\Domain\Tenancy\Models;

use App\Domain\Tenancy\Support\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * A per-business document number counter: tenant_sequences [T]. Read and advanced only through
 * App\Domain\Tenancy\Actions\NextSequenceNumber, under a row lock.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $sequence_key
 * @property string $prefix
 * @property int $next_value
 * @property int $padding
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
#[Table('tenant_sequences')]
#[DateFormat('Y-m-d H:i:s.v')]
#[Fillable(['sequence_key', 'prefix', 'next_value', 'padding'])]
class TenantSequence extends Model
{
    use BelongsToTenant;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'next_value' => 'integer',
            'padding' => 'integer',
        ];
    }
}
