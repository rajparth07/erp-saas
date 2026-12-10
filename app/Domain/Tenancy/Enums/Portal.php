<?php

namespace App\Domain\Tenancy\Enums;

/**
 * The three tenant portals (owner decision A1). Which ones a member may use is stored on the
 * membership (tenant_user.portal_access) and enforced per portal from milestone 2.3.
 */
enum Portal: string
{
    case App = 'app';
    case Manufacturer = 'manufacturer';
    case Warehouse = 'warehouse';
}
