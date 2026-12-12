<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Test-only table (loaded by Tests\TestCase, never by the application): a tenant-owned record with
 * a status column, for the state machine, attachments and notifications tests.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixture_parcels', function (Blueprint $table) {
            $table->id();
            $table->tenantOwned();
            $table->string('reference', 32);
            $table->string('status', 32);
            $table->timestampsMs();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixture_parcels');
    }
};
