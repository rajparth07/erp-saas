<?php

use App\Domain\Tenancy\Support\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * spatie/laravel-permission tables in teams mode, team key = tenant_id, adapted to the tenancy
 * conventions (database design §1.2, §3.1; owner decision on milestone 2.3, 2026-12-11):
 *
 * - permissions [G]: the code-defined catalogue, shared by every business.
 * - roles [T]: tenant_id is required (no global roles), RESTRICT to tenants, UNIQUE(tenant_id, id).
 * - model_has_roles / model_has_permissions [T]: tenant_id required, RESTRICT to tenants. A role
 *   assignment references the role through (tenant_id, role_id), so it can't point at another
 *   business's role.
 * - The package's own cascades from roles/permissions to their link rows are kept: documented
 *   exception "framework-owned pivots", listed in tests/Feature/Tenancy/SchemaConventionsTest.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('guard_name', 32);
            $table->timestamps();

            $table->unique(['name', 'guard_name']);
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->tenantOwned();
            $table->string('name', 100);
            $table->string('guard_name', 32);
            $table->timestamps();

            $table->unique(['tenant_id', 'name', 'guard_name']);
        });

        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete()->restrictOnUpdate();
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type', 191);
            $table->unsignedBigInteger('model_id');

            $table->foreign('permission_id')->references('id')->on('permissions')->cascadeOnDelete();
            $table->primary(['tenant_id', 'permission_id', 'model_id', 'model_type'], 'model_has_permissions_primary');
            $table->index(['model_id', 'model_type'], 'model_has_permissions_model_index');
        });

        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->foreignId('tenant_id')->constrained('tenants')->restrictOnDelete()->restrictOnUpdate();
            $table->unsignedBigInteger('role_id');
            $table->string('model_type', 191);
            $table->unsignedBigInteger('model_id');

            $table->foreign(['tenant_id', 'role_id'], TenantSchema::indexName('fk', 'model_has_roles', 'role_id'))
                ->references(['tenant_id', 'id'])->on('roles')
                ->cascadeOnDelete()->restrictOnUpdate();
            $table->primary(['tenant_id', 'role_id', 'model_id', 'model_type'], 'model_has_roles_primary');
            $table->index(['model_id', 'model_type'], 'model_has_roles_model_index');
        });

        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');

            $table->foreign('permission_id')->references('id')->on('permissions')->cascadeOnDelete();
            $table->foreign('role_id')->references('id')->on('roles')->cascadeOnDelete();
            $table->primary(['permission_id', 'role_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('role_has_permissions');
        Schema::dropIfExists('model_has_roles');
        Schema::dropIfExists('model_has_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
    }
};
