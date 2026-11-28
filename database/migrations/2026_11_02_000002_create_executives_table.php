<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('executives', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('cedula')->unique();
            $table->string('email')->nullable();
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->unsignedBigInteger('updated_by_user_id')->nullable();
            $table->timestamps();

            $table->index('created_by_user_id', 'executives_created_by_idx');
            $table->index('updated_by_user_id', 'executives_updated_by_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('executives');
    }
};
