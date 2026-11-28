<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agencies', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('parent_agency_id')->nullable();
            $table->string('bank_code')->nullable();
            $table->string('name');
            $table->decimal('latitud', 10, 7)->nullable();
            $table->decimal('longitud', 10, 7)->nullable();
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->unsignedBigInteger('updated_by_user_id')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->foreign('parent_agency_id', 'agencies_parent_fk')->references('id')->on('agencies')->restrictOnDelete();
            $table->index('created_by_user_id', 'agencies_created_by_idx');
            $table->index('updated_by_user_id', 'agencies_updated_by_idx');
            $table->index(['parent_agency_id', 'deleted_at'], 'agencies_parent_deleted_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agencies');
    }
};
