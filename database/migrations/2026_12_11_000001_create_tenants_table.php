<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * tenants [G][SD]: one row per business using the SaaS (database design §3.1).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->char('ulid', 26)->unique();
            $table->string('name', 160);
            $table->string('slug', 64)->unique();
            $table->string('legal_name', 200)->nullable();
            $table->string('gstin', 15)->nullable();
            $table->char('country_code', 2)->default('IN');
            $table->char('currency', 3)->default('INR');
            $table->string('timezone', 64)->default('Asia/Kolkata');
            $table->string('status', 32);
            $table->json('settings');
            $table->dateTime('onboarded_at', 3)->nullable();
            $table->dateTime('suspended_at', 3)->nullable();
            $table->timestampsMs();
            $table->softDeletesMs();

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
