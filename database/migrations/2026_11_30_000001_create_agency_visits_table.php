<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agency_visits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->constrained('agencies')->restrictOnDelete();
            $table->foreignId('executive_id')->constrained('executives')->restrictOnDelete();
            $table->date('scheduled_date');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->string('modality', 1)->default('P');
            $table->string('target_team')->nullable();
            $table->string('status', 40)->default('scheduled');
            $table->text('notes')->nullable();
            $table->timestamp('justified_at')->nullable();
            $table->unsignedBigInteger('justified_by')->nullable();
            $table->text('justification_note')->nullable();
            $table->boolean('is_modified')->default(false);
            $table->timestamp('modified_at')->nullable();
            $table->unsignedBigInteger('modified_by')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(
                ['agency_id', 'executive_id', 'scheduled_date'],
                'agency_visits_agency_executive_date_unique'
            );
            $table->index('scheduled_date', 'agency_visits_scheduled_date_idx');
            $table->index('justified_at', 'agency_visits_justified_at_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agency_visits');
    }
};
