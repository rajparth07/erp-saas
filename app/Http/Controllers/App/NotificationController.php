<?php

namespace App\Http\Controllers\App;

use App\Domain\Tenancy\Enums\Portal;
use App\Http\Controllers\Controller;
use App\Http\Support\ManagesNotifications;

/**
 * In-app notifications of the signed-in user in this business, in the Owner/Admin portal.
 */
final class NotificationController extends Controller
{
    use ManagesNotifications;

    protected function portal(): Portal
    {
        return Portal::App;
    }
}
