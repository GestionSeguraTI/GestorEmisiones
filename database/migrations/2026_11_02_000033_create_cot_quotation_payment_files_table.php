<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cot_quotation_payment_files', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();
            // Logical Core product reference; validated by the collection service.
            $table->unsignedBigInteger('pro_product_id');
            $table->date('due_date');
            $table->foreignId('outbound_file_id')->nullable()->constrained('files')->restrictOnDelete();
            $table->foreignId('response_file_id')->nullable()->constrained('files')->restrictOnDelete();
            $table->string('processing_status', 30)->default('generated');
            $table->unsignedInteger('total_lines')->default(0);
            $table->unsignedInteger('success_count')->default(0);
            $table->unsignedInteger('error_count')->default(0);
            $table->unsignedInteger('unmatched_count')->default(0);
            $table->uuid('created_by_user_uuid')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['pro_product_id', 'due_date']);
            $table->index(['processing_status', 'created_at']);
            $table->unique(['pro_product_id', 'due_date'], 'cot_pay_file_product_due_uq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cot_quotation_payment_files');
    }
};
