<?php

namespace App\Domain\Tenancy\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\ForeignKeyDefinition;

/**
 * Blueprint macros that apply the tenancy conventions of database design §1:
 *
 *  - $table->tenantOwned()             tenant_id → tenants.id (RESTRICT) and UNIQUE(tenant_id, id),
 *                                      the target of every composite foreign key.
 *  - $table->tenantForeignId(c, t)     column c plus a composite FK (tenant_id, c) → t (tenant_id, id),
 *                                      RESTRICT on delete and update. Never SET NULL: it would null tenant_id.
 *  - $table->timestampsMs()            created_at / updated_at as DATETIME(3) (UTC).
 *  - $table->softDeletesMs()           deleted_at as DATETIME(3) NULL.
 */
final class TenantSchema
{
    public static function register(): void
    {
        Blueprint::macro('tenantOwned', function (): void {
            /** @var Blueprint $this */
            $this->foreignId('tenant_id')
                ->constrained('tenants')
                ->restrictOnDelete()
                ->restrictOnUpdate();

            $this->unique(['tenant_id', 'id'], TenantSchema::indexName('uq', $this->getTable(), 'tenant_id_id'));
        });

        Blueprint::macro('tenantForeignId', function (string $column, string $references, bool $nullable = false): ForeignKeyDefinition {
            /** @var Blueprint $this */
            $this->unsignedBigInteger($column)->nullable($nullable);

            return $this->foreign(['tenant_id', $column], TenantSchema::indexName('fk', $this->getTable(), $column))
                ->references(['tenant_id', 'id'])
                ->on($references)
                ->restrictOnDelete()
                ->restrictOnUpdate();
        });

        Blueprint::macro('timestampsMs', function (): void {
            /** @var Blueprint $this */
            $this->dateTime('created_at', 3)->useCurrent();
            $this->dateTime('updated_at', 3)->useCurrent()->useCurrentOnUpdate();
        });

        Blueprint::macro('softDeletesMs', function (): void {
            /** @var Blueprint $this */
            $this->dateTime('deleted_at', 3)->nullable();
        });
    }

    /**
     * Deterministic constraint name within MySQL's 64-character limit.
     */
    public static function indexName(string $prefix, string $table, string $suffix): string
    {
        $name = "{$prefix}_{$table}_{$suffix}";

        if (strlen($name) <= 64) {
            return $name;
        }

        return substr($name, 0, 55).'_'.substr(hash('sha256', $name), 0, 8);
    }
}
