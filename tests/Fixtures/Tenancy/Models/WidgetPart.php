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
 * @property int $widget_id
 * @property int|null $spare_for_widget_id
 * @property string $name
 */
#[Table('fixture_widget_parts')]
#[DateFormat('Y-m-d H:i:s.v')]
#[Fillable(['widget_id', 'spare_for_widget_id', 'name'])]
class WidgetPart extends Model
{
    use BelongsToTenant;
}
