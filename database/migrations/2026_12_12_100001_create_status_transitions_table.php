<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * status_transitions [T][AO] (database design §3.1, §5): one row per status change of any record,
 * written in the same transaction as the change. Append-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('status_transitions', function (Blueprint $table) {
            $table->id();
            $table->tenantOwned();
            $table->string('subject_type', 96);
            $table->unsignedBigInteger('subject_id');
            $table->string('field', 32);
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->string('reason', 500)->nullable();
            $table->string('source', 16);
            $table->string('actor_type', 16);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->json('metadata')->nullable();
            $table->string('request_id', 128)->nullable();
            $table->dateTime('occurred_at', 3);
            $table->dateTime('created_at', 3);

            $table->index(['tenant_id', 'subject_type', 'subject_id', 'occurred_at'], 'ix_status_transitions_subject');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('status_transitions');
    }
};
