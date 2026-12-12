<?php

namespace App\Domain\Identity\Support;

/**
 * The code-defined permission catalogue (system architecture §6.2). Permissions are global; roles
 * are per business. A change here is a reviewed code change and is synced to the permissions table
 * by SyncPermissionCatalogue.
 *
 * Staff-only permissions can never be held by a manufacturer membership. The six named in §6.2
 * are joined by the permissions that would expose customer PII or let a member manage the
 * business itself, which manufacturers must never have either (§5.4, §10).
 */
final class PermissionCatalogue
{
    public const string GUARD = 'web';

    /**
     * @var array<string, array{label: string, group: string, staff_only: bool}>
     */
    private const array PERMISSIONS = [
        // Business administration
        'team.view' => ['label' => 'View team members', 'group' => 'Team & settings', 'staff_only' => true],
        'team.invite' => ['label' => 'Invite team members', 'group' => 'Team & settings', 'staff_only' => true],
        'team.manage' => ['label' => 'Change roles, portal access and suspend members', 'group' => 'Team & settings', 'staff_only' => true],
        'roles.view' => ['label' => 'View roles and permissions', 'group' => 'Team & settings', 'staff_only' => true],
        'settings.manage' => ['label' => 'Manage business settings', 'group' => 'Team & settings', 'staff_only' => true],
        'billing.manage' => ['label' => 'Manage subscription and billing', 'group' => 'Team & settings', 'staff_only' => true],
        'integrations.manage' => ['label' => 'Manage integrations and credentials', 'group' => 'Team & settings', 'staff_only' => true],
        'audit.view' => ['label' => 'View the activity log', 'group' => 'Team & settings', 'staff_only' => true],

        // Orders, customers, catalog
        'orders.view' => ['label' => 'View orders', 'group' => 'Orders & customers', 'staff_only' => false],
        'orders.manage' => ['label' => 'Add notes, holds and manual orders', 'group' => 'Orders & customers', 'staff_only' => false],
        'orders.cancel' => ['label' => 'Cancel or reduce orders', 'group' => 'Orders & customers', 'staff_only' => true],
        'customers.view' => ['label' => 'View customers (masked contact details)', 'group' => 'Orders & customers', 'staff_only' => false],
        'customers.view_pii' => ['label' => 'View customer contact details', 'group' => 'Orders & customers', 'staff_only' => true],
        'customers.manage' => ['label' => 'Edit customers', 'group' => 'Orders & customers', 'staff_only' => true],
        'catalog.view' => ['label' => 'View catalog', 'group' => 'Catalog', 'staff_only' => false],
        'catalog.manage' => ['label' => 'Manage catalog and fulfilment settings', 'group' => 'Catalog', 'staff_only' => true],

        // Production
        'production.view' => ['label' => 'View production', 'group' => 'Production', 'staff_only' => false],
        'production.sheets.manage' => ['label' => 'Generate and edit production sheets', 'group' => 'Production', 'staff_only' => true],
        'production.sheets.approve' => ['label' => 'Approve production sheets', 'group' => 'Production', 'staff_only' => true],
        'production.batches.manage' => ['label' => 'Manage batches and assignments', 'group' => 'Production', 'staff_only' => true],
        'production.batches.view_assigned' => ['label' => 'View batches assigned to own manufacturer', 'group' => 'Production', 'staff_only' => false],
        'production.stages.submit' => ['label' => 'Submit stage progress and quantities', 'group' => 'Production', 'staff_only' => false],
        'production.qc.submit' => ['label' => 'Submit quality checks', 'group' => 'Production', 'staff_only' => false],
        'production.qc.approve' => ['label' => 'Approve quality-gate stages', 'group' => 'Production', 'staff_only' => true],
        'production.impacts.view' => ['label' => 'View RTO/return production impacts', 'group' => 'Production', 'staff_only' => false],
        'production.impacts.view_assigned' => ['label' => 'View impacts on own batches', 'group' => 'Production', 'staff_only' => false],
        'production.impacts.acknowledge' => ['label' => 'Acknowledge impacts on own batches', 'group' => 'Production', 'staff_only' => false],
        'production.impacts.decide' => ['label' => 'Decide RTO/return production impacts', 'group' => 'Production', 'staff_only' => true],
        'production.reallocation.approve' => ['label' => 'Approve released-work reallocation', 'group' => 'Production', 'staff_only' => true],
        'manufacturers.view' => ['label' => 'View manufacturers', 'group' => 'Production', 'staff_only' => true],
        'manufacturers.manage' => ['label' => 'Manage manufacturers', 'group' => 'Production', 'staff_only' => true],

        // Returned stock
        'returned_stock.view' => ['label' => 'View returned-stock lots', 'group' => 'Returned stock', 'staff_only' => false],
        'returned_stock.view_assigned' => ['label' => 'View returned-stock lots matching own batch items', 'group' => 'Returned stock', 'staff_only' => false],
        'returned_stock.apply' => ['label' => 'Apply returned stock on production sheets', 'group' => 'Returned stock', 'staff_only' => true],

        // Inventory and warehouse
        'inventory.view' => ['label' => 'View inventory', 'group' => 'Inventory & warehouse', 'staff_only' => false],
        'inventory.manage' => ['label' => 'Manage stock items, vendors and purchase orders', 'group' => 'Inventory & warehouse', 'staff_only' => true],
        'inventory.adjust.request' => ['label' => 'Request stock adjustments', 'group' => 'Inventory & warehouse', 'staff_only' => true],
        'inventory.adjust.approve' => ['label' => 'Approve stock adjustments', 'group' => 'Inventory & warehouse', 'staff_only' => true],
        'warehouse.receive' => ['label' => 'Receive goods', 'group' => 'Inventory & warehouse', 'staff_only' => true],
        'warehouse.putaway' => ['label' => 'Put away stock', 'group' => 'Inventory & warehouse', 'staff_only' => true],
        'warehouse.pick' => ['label' => 'Pick orders', 'group' => 'Inventory & warehouse', 'staff_only' => true],
        'warehouse.pack' => ['label' => 'Pack orders', 'group' => 'Inventory & warehouse', 'staff_only' => true],
        'warehouse.dispatch' => ['label' => 'Print labels and hand over to courier', 'group' => 'Inventory & warehouse', 'staff_only' => true],
        'warehouse.inspect' => ['label' => 'Receive and inspect RTO and returns', 'group' => 'Inventory & warehouse', 'staff_only' => true],
        'warehouse.stock_count' => ['label' => 'Run stock counts', 'group' => 'Inventory & warehouse', 'staff_only' => true],
        'warehouse.staff.manage' => ['label' => 'Assign warehouse staff', 'group' => 'Inventory & warehouse', 'staff_only' => true],

        // Shipping, RTO and returns
        'shipping.view' => ['label' => 'View shipments and tracking', 'group' => 'Shipping & returns', 'staff_only' => true],
        'shipping.manage' => ['label' => 'Manage shipments, couriers and NDR', 'group' => 'Shipping & returns', 'staff_only' => true],
        'rto.manage' => ['label' => 'Manage RTO', 'group' => 'Shipping & returns', 'staff_only' => true],
        'returns.view' => ['label' => 'View returns', 'group' => 'Shipping & returns', 'staff_only' => true],
        'returns.create' => ['label' => 'Create returns', 'group' => 'Shipping & returns', 'staff_only' => true],
        'returns.manage' => ['label' => 'Approve and process returns', 'group' => 'Shipping & returns', 'staff_only' => true],

        // Finance
        'payments.view' => ['label' => 'View payments', 'group' => 'Finance', 'staff_only' => true],
        'refunds.request' => ['label' => 'Request refunds', 'group' => 'Finance', 'staff_only' => true],
        'refunds.approve' => ['label' => 'Approve refunds', 'group' => 'Finance', 'staff_only' => true],
        'settlements.view' => ['label' => 'View settlements', 'group' => 'Finance', 'staff_only' => true],
        'cod.manage' => ['label' => 'Manage COD collection and remittance', 'group' => 'Finance', 'staff_only' => true],
        'bank_statements.import' => ['label' => 'Import bank statements', 'group' => 'Finance', 'staff_only' => true],
        'reconciliation.manual_match' => ['label' => 'Match payments manually', 'group' => 'Finance', 'staff_only' => true],

        // Reports
        'reports.view' => ['label' => 'View operational reports', 'group' => 'Reports', 'staff_only' => false],
        'reports.financial' => ['label' => 'View financial reports', 'group' => 'Reports', 'staff_only' => true],
    ];

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::PERMISSIONS);
    }

    public static function exists(string $permission): bool
    {
        return array_key_exists($permission, self::PERMISSIONS);
    }

    public static function isStaffOnly(string $permission): bool
    {
        return self::PERMISSIONS[$permission]['staff_only'] ?? true;
    }

    /**
     * @return list<string>
     */
    public static function staffOnly(): array
    {
        return array_keys(array_filter(self::PERMISSIONS, fn (array $p) => $p['staff_only']));
    }

    public static function label(string $permission): string
    {
        return self::PERMISSIONS[$permission]['label'] ?? $permission;
    }

    public static function group(string $permission): string
    {
        return self::PERMISSIONS[$permission]['group'] ?? 'Other';
    }
}
