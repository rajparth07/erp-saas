<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
| Guards every migration, present and future (database design §1.1–§1.2): each table with a
| tenant_id column is tenant-owned, references tenants with RESTRICT, carries UNIQUE(tenant_id, id),
| and no foreign key anywhere in the schema uses SET NULL.
|
| Documented exceptions (owner approval, milestone 2.3, 2026-12-11), and nothing else:
| the permission package's link tables have no id column (their primary key starts with
| tenant_id instead), and keep the package's own cascade from a deleted role or permission to its
| link rows ("framework-owned pivots", database design §3.1).
|
| Owner approval, milestone 2.4 (2026-12-12): audit_logs.tenant_id is nullable, because platform
| events (sign-in attempts, platform admin actions) belong to no business. It still references
| tenants with RESTRICT and carries UNIQUE(tenant_id, id).
*/

/** Tenant-owned link tables without an id column: their primary key must start with tenant_id. */
const PIVOTS_WITHOUT_ID = ['model_has_permissions', 'model_has_roles'];

/** Tables whose tenant_id may be NULL: platform events with no business. */
const PLATFORM_EVENT_TABLES = ['audit_logs'];

/** Foreign keys on tenant-owned tables that may CASCADE on delete. */
const FRAMEWORK_CASCADES = [
    'fk_model_has_roles_role_id',
    'model_has_permissions_permission_id_foreign',
];

/**
 * @return list<string>
 */
function tenantOwnedTables(): array
{
    return collect(DB::select(
        "SELECT TABLE_NAME AS t FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'tenant_id'"
    ))->pluck('t')->sort()->values()->all();
}

it('finds the tenant-owned tables', function (): void {
    expect(tenantOwnedTables())->toContain('tenant_user', 'tenant_sequences', 'fixture_widgets', 'fixture_widget_parts', 'audit_logs', 'status_transitions', 'idempotency_keys', 'attachments', 'notifications', 'notification_preferences');
});

it('gives every tenant-owned table UNIQUE(tenant_id, id) for composite foreign keys', function (): void {
    foreach (array_diff(tenantOwnedTables(), PIVOTS_WITHOUT_ID) as $table) {
        $unique = collect(DB::select(
            'SELECT INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS cols
             FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND NON_UNIQUE = 0
             GROUP BY INDEX_NAME',
            [$table],
        ))->pluck('cols');

        expect($unique->contains('tenant_id,id'))->toBeTrue("{$table} lacks UNIQUE(tenant_id, id)");
    }
});

it('gives link tables without an id a primary key that starts with tenant_id', function (): void {
    foreach (PIVOTS_WITHOUT_ID as $table) {
        $first = DB::scalar(
            "SELECT COLUMN_NAME FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = 'PRIMARY' AND SEQ_IN_INDEX = 1",
            [$table],
        );

        expect($first)->toBe('tenant_id', "{$table} primary key must start with tenant_id");
    }
});

it('makes tenant_id NOT NULL and a RESTRICT foreign key to tenants', function (): void {
    foreach (tenantOwnedTables() as $table) {
        $nullable = DB::scalar(
            "SELECT IS_NULLABLE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'tenant_id'",
            [$table],
        );

        $fk = DB::selectOne(
            "SELECT rc.DELETE_RULE AS del, rc.UPDATE_RULE AS upd
             FROM information_schema.KEY_COLUMN_USAGE k
             JOIN information_schema.REFERENTIAL_CONSTRAINTS rc
               ON rc.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA AND rc.CONSTRAINT_NAME = k.CONSTRAINT_NAME
             WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = ? AND k.COLUMN_NAME = 'tenant_id'
               AND k.REFERENCED_TABLE_NAME = 'tenants'",
            [$table],
        );

        expect($nullable)->toBe(in_array($table, PLATFORM_EVENT_TABLES, true) ? 'YES' : 'NO', "{$table}.tenant_id nullability")
            ->and($fk)->not->toBeNull("{$table}.tenant_id has no foreign key to tenants")
            ->and($fk->del)->toBe('RESTRICT')
            ->and($fk->upd)->toBe('RESTRICT');
    }
});

it('never uses SET NULL, and cascades only where no tenant data is involved', function (): void {
    $rules = collect(DB::select(
        'SELECT rc.TABLE_NAME AS t, rc.CONSTRAINT_NAME AS c, rc.DELETE_RULE AS del, rc.UPDATE_RULE AS upd
         FROM information_schema.REFERENTIAL_CONSTRAINTS rc
         WHERE rc.CONSTRAINT_SCHEMA = DATABASE()'
    ));

    expect($rules->filter(fn ($r) => $r->del === 'SET NULL' || $r->upd === 'SET NULL')->pluck('c')->all())->toBe([]);

    $tenantTables = tenantOwnedTables();
    $cascading = $rules->filter(fn ($r) => in_array($r->t, $tenantTables, true)
        && ($r->upd === 'CASCADE' || ($r->del === 'CASCADE' && ! in_array($r->c, FRAMEWORK_CASCADES, true))));

    expect($cascading->pluck('c')->all())->toBe([]);
});

it('composite foreign keys reference (tenant_id, id) of the parent', function (): void {
    $columns = collect(DB::select(
        "SELECT COLUMN_NAME AS col, REFERENCED_COLUMN_NAME AS ref
         FROM information_schema.KEY_COLUMN_USAGE
         WHERE TABLE_SCHEMA = DATABASE() AND CONSTRAINT_NAME = 'fk_fixture_widget_parts_widget_id'
         ORDER BY ORDINAL_POSITION"
    ));

    expect($columns->map(fn ($c) => "{$c->col}->{$c->ref}")->all())->toBe(['tenant_id->tenant_id', 'widget_id->id']);
});
