<?php

/*
| Tenant route registry for the isolation harness. Add one entry per application route that
| takes a {tenant} parameter, as modules land (milestone 2.3 onwards). Example:
|
|   TenantRoutes::register('/app/{tenant}/orders/{record}', fn () => Order::factory()->create(), ['GET', 'PUT']);
|
| Routes are matched by shape, so placeholder names don't need to match the route's own.
*/

use Tests\TenantIsolation\TenantRoutes;

TenantRoutes::markLoaded();
