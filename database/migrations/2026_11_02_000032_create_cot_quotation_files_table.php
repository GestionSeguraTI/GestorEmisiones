<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('cot_quotation_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quotation_id')->constrained('cot_quotations')->cascadeOnDelete();
            $table->foreignId('file_id')->constrained('files')->cascadeOnDelete();
            $table->uuid('user_uuid')->nullable();
            $table->string('document_type', 100);
            $table->boolean('is_current')->default(true);
            $table->timestamps();
            $table->index(['quotation_id', 'document_type', 'is_current'], 'cot_q_files_document_index');
            $table->unique(['quotation_id', 'file_id'], 'cot_q_files_quotation_file_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cot_quotation_files');
    }
};
