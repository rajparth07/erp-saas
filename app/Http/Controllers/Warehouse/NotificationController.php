<?php

namespace App\Http\Controllers\Warehouse;

use App\Domain\Tenancy\Enums\Portal;
use App\Http\Controllers\Controller;
use App\Http\Support\ManagesNotifications;

/**
 * In-app notifications of the signed-in user in this business, in the Warehouse/Dispatch portal.
 */
final class NotificationController extends Controller
{
    use ManagesNotifications;

    protected function portal(): Portal
    {
        return Portal::Warehouse;
    }
}
