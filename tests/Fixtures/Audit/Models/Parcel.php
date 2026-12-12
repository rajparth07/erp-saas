<?php

namespace Tests\Fixtures\Audit\Models;

use App\Domain\Audit\Contracts\HasStateMachine;
use App\Domain\Audit\Contracts\StateMachineModel;
use App\Domain\Tenancy\Support\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Tests\Fixtures\Audit\Enums\ParcelStatus;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $reference
 * @property ParcelStatus $status
 */
#[Table('fixture_parcels')]
#[DateFormat('Y-m-d H:i:s.v')]
#[Fillable(['reference', 'status'])]
class Parcel extends Model implements StateMachineModel
{
    use BelongsToTenant, HasStateMachine;

    public function stateMachineFields(): array
    {
        return ['status'];
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return ['status' => ParcelStatus::class];
    }
}
