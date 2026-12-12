<?php

namespace App\Domain\Tenancy\Enums;

use App\Support\Enums\ExportToTypeScript;
use App\Support\Enums\HasLabel;

/**
 * The three tenant portals (owner decision A1). Which ones a member may use is stored on the
 * membership (tenant_user.portal_access) and enforced per portal from milestone 2.3.
 */
#[ExportToTypeScript]
enum Portal: string implements HasLabel
{
    case App = 'app';
    case Manufacturer = 'manufacturer';
    case Warehouse = 'warehouse';

    public function label(): string
    {
        return match ($this) {
            self::App => 'Owner/Admin',
            self::Manufacturer => 'Manufacturer',
            self::Warehouse => 'Warehouse/Dispatch',
        };
    }

    /**
     * The portal's home page in a business.
     */
    public function homeRoute(): string
    {
        return match ($this) {
            self::App => 'app.dashboard',
            self::Manufacturer => 'portal.dashboard',
            self::Warehouse => 'warehouse.dashboard',
        };
    }

    /**
     * The first segment of the portal's URLs (/app/{tenant}, /portal/{tenant}, /warehouse/{tenant}).
     */
    public function urlPrefix(): string
    {
        return match ($this) {
            self::App => 'app',
            self::Manufacturer => 'portal',
            self::Warehouse => 'warehouse',
        };
    }
}
