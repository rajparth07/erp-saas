<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Test-only tables (loaded by Tests\TestCase, never by the application). They exercise the tenancy
 * conventions: a tenant-owned parent and a child with a required and an optional composite FK.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixture_widgets', function (Blueprint $table) {
            $table->id();
            $table->tenantOwned();
            $table->string('name', 64);
            $table->timestampsMs();

            $table->unique(['tenant_id', 'name']);
        });

        Schema::create('fixture_widget_parts', function (Blueprint $table) {
            $table->id();
            $table->tenantOwned();
            $table->tenantForeignId('widget_id', 'fixture_widgets');
            $table->tenantForeignId('spare_for_widget_id', 'fixture_widgets', nullable: true);
            $table->string('name', 64);
            $table->timestampsMs();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixture_widget_parts');
        Schema::dropIfExists('fixture_widgets');
    }
};
