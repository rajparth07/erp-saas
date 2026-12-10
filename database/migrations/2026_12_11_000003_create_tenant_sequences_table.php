<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * tenant_sequences [T]: per-business document numbers such as ORD-000123, handed out
 * under a row lock (database design §1.3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_sequences', function (Blueprint $table) {
            $table->id();
            $table->tenantOwned();
            $table->string('sequence_key', 32);
            $table->string('prefix', 16);
            $table->unsignedBigInteger('next_value')->default(1);
            $table->unsignedTinyInteger('padding')->default(6);
            $table->timestampsMs();

            $table->unique(['tenant_id', 'sequence_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_sequences');
    }
};
