<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * tenant_user [T]: a user's membership of a business (database design §3.1).
 * users is a global table, so user_id is a simple foreign key. manufacturer_id is added in
 * milestone 3.6, together with the manufacturers table it references.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_user', function (Blueprint $table) {
            $table->id();
            $table->tenantOwned();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->string('status', 16);
            $table->json('portal_access');
            $table->dateTime('joined_at', 3)->nullable();
            $table->timestampsMs();

            $table->unique(['tenant_id', 'user_id']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_user');
    }
};
