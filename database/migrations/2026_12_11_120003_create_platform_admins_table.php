<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * platform_admins [G]: SaaS operator accounts, separate from users (system architecture §5.3).
 * Two-factor authentication is mandatory; the secret and recovery codes are stored encrypted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_admins', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('email', 255)->unique();
            $table->string('password');
            $table->text('two_factor_secret');
            $table->text('two_factor_recovery_codes');
            $table->dateTime('two_factor_confirmed_at', 3)->nullable();
            $table->string('status', 16)->default('active');
            $table->dateTime('last_login_at', 3)->nullable();
            $table->rememberToken();
            $table->timestampsMs();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_admins');
    }
};
