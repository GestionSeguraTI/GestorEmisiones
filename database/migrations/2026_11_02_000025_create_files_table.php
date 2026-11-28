<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('files', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->ulid('public_id')->unique();
            $table->string('domain_slug', 50);
            $table->string('owner_uuid', 64);
            $table->string('disk', 50);
            $table->string('path', 255);
            $table->string('original_name', 255)->nullable();
            $table->string('stored_name', 255);
            $table->string('mime', 150)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->char('checksum_sha256', 64)->nullable();
            $table->json('metadata')->nullable();
            $table->uuid('created_by_user_uuid')->nullable();
            $table->timestamps();
            $table->index(['domain_slug', 'owner_uuid']);
            $table->unique(['disk', 'path']);
            $table->engine = 'InnoDB';
        });
    }

    public function down(): void { Schema::dropIfExists('files'); }
};
