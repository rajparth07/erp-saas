<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * invitations [T] (database design §3.1). Only the SHA-256 hash of the token is stored.
 * manufacturer_id is added in milestone 3.6 with manufacturers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->tenantOwned();
            $table->string('email', 255);
            $table->string('role_name', 100);
            $table->json('portal_access');
            $table->char('token_hash', 64)->unique();
            $table->foreignId('invited_by')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->dateTime('expires_at', 3);
            $table->dateTime('accepted_at', 3)->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->dateTime('revoked_at', 3)->nullable();
            $table->timestampsMs();

            $table->index(['tenant_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invitations');
    }
};
