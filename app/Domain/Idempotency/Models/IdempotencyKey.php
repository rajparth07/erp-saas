<?php

namespace App\Domain\Idempotency\Models;

use App\Domain\Tenancy\Support\BelongsToTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * A stored Idempotency-Key and the response it produced: idempotency_keys [T].
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $scope
 * @property string $idem_key
 * @property string $request_hash
 * @property string $status processing|completed
 * @property int|null $response_status
 * @property string|null $response_content_type
 * @property string|null $response_body
 * @property string|null $response_location
 * @property CarbonInterface $expires_at
 * @property CarbonInterface $updated_at
 */
#[Table('idempotency_keys')]
#[DateFormat('Y-m-d H:i:s.v')]
class IdempotencyKey extends Model
{
    use BelongsToTenant;

    public const string PROCESSING = 'processing';

    public const string COMPLETED = 'completed';

    protected $guarded = ['id'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime', 'response_status' => 'integer'];
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }
}
