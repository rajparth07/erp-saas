<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * attachments [T] (database design §3.1, system architecture §10 "File uploads"): files kept on a
 * private disk under tenants/{ulid}/..., linked to any business record.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->tenantOwned();
            $table->ulid('ulid')->unique();
            $table->string('attachable_type', 96);
            $table->unsignedBigInteger('attachable_id');
            $table->string('category', 32);
            $table->string('disk', 32);
            $table->string('path', 512);
            $table->string('original_name', 255);
            $table->string('mime_type', 128);
            $table->unsignedBigInteger('size_bytes');
            $table->char('checksum_sha256', 64);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->restrictOnDelete()->restrictOnUpdate();
            $table->timestampsMs();

            $table->index(['tenant_id', 'attachable_type', 'attachable_id']);
            $table->unique(['disk', 'path']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
    }
};
