<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * notifications [T]: Laravel's database notifications table plus tenant_id (database design §3.1).
 * notification_preferences [T]: per user, business and event, the channels to use.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->tenantOwned();
            $table->string('type', 191);
            $table->string('notifiable_type', 96);
            $table->unsignedBigInteger('notifiable_id');
            $table->text('data');
            $table->dateTime('read_at', 3)->nullable();
            $table->timestampsMs();

            $table->index(['tenant_id', 'notifiable_type', 'notifiable_id', 'read_at'], 'ix_notifications_notifiable');
        });

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->tenantOwned();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->string('event_key', 96);
            $table->json('channels');
            $table->timestampsMs();

            $table->unique(['tenant_id', 'user_id', 'event_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notifications');
    }
};
