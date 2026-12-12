<?php

namespace App\Domain\Identity\Enums;

use App\Domain\Identity\Support\PermissionCatalogue;
use App\Domain\Tenancy\Enums\Portal;
use App\Support\Enums\ExportToTypeScript;
use App\Support\Enums\HasLabel;

/**
 * The default roles seeded for every business (system architecture §6.2). The role's `name` in
 * the roles table is the case value; businesses can't rename or delete these in 2.3.
 */
#[ExportToTypeScript]
enum SystemRole: string implements HasLabel
{
    case BusinessOwner = 'business_owner';
    case BusinessAdmin = 'business_admin';
    case ProductionManager = 'production_manager';
    case QcInspector = 'qc_inspector';
    case Manufacturer = 'manufacturer';
    case WarehouseManager = 'warehouse_manager';
    case WarehouseStaff = 'warehouse_staff';
    case LogisticsManager = 'logistics_manager';
    case FinanceManager = 'finance_manager';
    case CustomerSupport = 'customer_support';

    public function label(): string
    {
        return match ($this) {
            self::BusinessOwner => 'Business Owner',
            self::BusinessAdmin => 'Business Admin',
            self::ProductionManager => 'Production Manager',
            self::QcInspector => 'QC Inspector',
            self::Manufacturer => 'Manufacturer',
            self::WarehouseManager => 'Warehouse Manager',
            self::WarehouseStaff => 'Warehouse/Dispatch Staff',
            self::LogisticsManager => 'Logistics Manager',
            self::FinanceManager => 'Finance Manager',
            self::CustomerSupport => 'Customer Support Executive',
        };
    }

    /**
     * Portal access a new member with this role gets by default.
     *
     * @return list<Portal>
     */
    public function defaultPortals(): array
    {
        return match ($this) {
            self::Manufacturer => [Portal::Manufacturer],
            self::WarehouseManager => [Portal::Warehouse, Portal::App],
            self::WarehouseStaff => [Portal::Warehouse],
            default => [Portal::App],
        };
    }

    /**
     * @return list<string>
     */
    public function permissions(): array
    {
        $all = PermissionCatalogue::names();

        return match ($this) {
            self::BusinessOwner => $all,
            self::BusinessAdmin => array_values(array_diff($all, ['billing.manage'])),
            self::ProductionManager => [
                'orders.view', 'catalog.view', 'production.view', 'production.sheets.manage',
                'production.sheets.approve', 'production.batches.manage', 'production.impacts.view',
                'production.impacts.decide', 'manufacturers.view', 'manufacturers.manage',
                'returned_stock.view', 'returned_stock.apply', 'inventory.view', 'reports.view',
            ],
            self::QcInspector => ['production.view', 'production.qc.approve', 'catalog.view'],
            self::Manufacturer => [
                'production.batches.view_assigned', 'production.stages.submit', 'production.qc.submit',
                'production.impacts.view_assigned', 'production.impacts.acknowledge',
                'returned_stock.view_assigned',
            ],
            self::WarehouseManager => [
                'orders.view', 'catalog.view', 'inventory.view', 'inventory.adjust.request',
                'warehouse.receive', 'warehouse.putaway', 'warehouse.pick', 'warehouse.pack',
                'warehouse.dispatch', 'warehouse.inspect', 'warehouse.stock_count',
                'warehouse.staff.manage', 'returned_stock.view', 'shipping.view', 'reports.view',
            ],
            self::WarehouseStaff => [
                'warehouse.receive', 'warehouse.pick', 'warehouse.pack', 'warehouse.dispatch',
                'warehouse.stock_count',
            ],
            self::LogisticsManager => [
                'orders.view', 'shipping.view', 'shipping.manage', 'rto.manage', 'returns.view',
                'production.impacts.view', 'reports.view',
            ],
            self::FinanceManager => [
                'orders.view', 'customers.view', 'payments.view', 'refunds.request', 'refunds.approve',
                'settlements.view', 'cod.manage', 'bank_statements.import',
                'reconciliation.manual_match', 'reports.view', 'reports.financial',
            ],
            self::CustomerSupport => [
                'orders.view', 'orders.manage', 'customers.view', 'returns.view', 'returns.create',
                'shipping.view',
            ],
        };
    }
}
