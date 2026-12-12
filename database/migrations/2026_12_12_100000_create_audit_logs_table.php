<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * audit_logs [AO] (database design §3.1, system architecture §10). Append-only: no updated_at, and
 * the application never updates or deletes rows. tenant_id is NULL for platform events (sign-in
 * attempts, platform admin actions, tenant-filter bypasses outside a business), so it is a simple
 * RESTRICT foreign key, not tenantOwned(): documented exception in SchemaConventionsTest.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->restrictOnDelete()->restrictOnUpdate();
            $table->string('actor_type', 16);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('event', 96);
            $table->string('auditable_type', 96)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->string('request_id', 128)->nullable();
            $table->dateTime('created_at', 3);

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'auditable_type', 'auditable_id']);
            $table->index(['tenant_id', 'event', 'created_at']);
            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
