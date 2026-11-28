<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agency_executive_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->constrained('agencies')->restrictOnDelete();
            $table->foreignId('executive_id')->constrained('executives')->restrictOnDelete();
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->unsignedBigInteger('updated_by_user_id')->nullable();
            $table->timestamps();

            $table->index(['executive_id', 'valid_from', 'valid_to'], 'agency_exec_period_idx');
            $table->index(['agency_id', 'valid_from', 'valid_to'], 'agency_exec_agency_period_idx');
            $table->index('created_by_user_id', 'agency_exec_created_by_idx');
            $table->index('updated_by_user_id', 'agency_exec_updated_by_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_executive_assignments');
    }
};
