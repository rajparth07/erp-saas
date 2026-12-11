<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/*
| Guards every migration, present and future (database design §1.1–§1.2): each table with a
| tenant_id column is tenant-owned, references tenants with RESTRICT, carries UNIQUE(tenant_id, id),
| and no foreign key anywhere in the schema uses SET NULL.
*/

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
    expect(tenantOwnedTables())->toContain('tenant_user', 'tenant_sequences', 'fixture_widgets', 'fixture_widget_parts');
});

it('gives every tenant-owned table UNIQUE(tenant_id, id) for composite foreign keys', function (): void {
    foreach (tenantOwnedTables() as $table) {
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

        expect($nullable)->toBe('NO', "{$table}.tenant_id is nullable")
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
    $cascading = $rules->filter(fn ($r) => in_array($r->t, $tenantTables, true) && ($r->del === 'CASCADE' || $r->upd === 'CASCADE'));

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
