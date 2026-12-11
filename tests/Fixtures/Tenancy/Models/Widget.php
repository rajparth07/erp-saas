<?php

namespace Tests\Fixtures\Tenancy\Models;

use App\Domain\Tenancy\Support\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\DateFormat;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 */
#[Table('fixture_widgets')]
#[DateFormat('Y-m-d H:i:s.v')]
#[Fillable(['name', 'tenant_id'])]
class Widget extends Model
{
    use BelongsToTenant;
}
