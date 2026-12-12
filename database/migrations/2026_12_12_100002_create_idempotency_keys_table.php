<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * idempotency_keys [T] (database design §3.1, system architecture §7): the Idempotency-Key header
 * of POST requests. Kept 24 hours, then pruned (`idempotency:prune`, daily).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->tenantOwned();
            $table->string('scope', 96);
            $table->string('idem_key', 128);
            $table->char('request_hash', 64);
            $table->string('status', 16);
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->string('response_content_type', 128)->nullable();
            $table->mediumText('response_body')->nullable();
            $table->string('response_location', 2048)->nullable();
            $table->dateTime('expires_at', 3);
            $table->timestampsMs();

            $table->unique(['tenant_id', 'scope', 'idem_key']);
            $table->index(['tenant_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
