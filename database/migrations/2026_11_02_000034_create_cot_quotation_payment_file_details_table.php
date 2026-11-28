<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cot_quotation_payment_file_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_file_id')
                ->constrained('cot_quotation_payment_files')
                ->cascadeOnDelete();
            $table->unsignedInteger('line_number');
            $table->foreignId('quotation_id')->nullable()->constrained('cot_quotations')->restrictOnDelete();
            $table->string('external_item_id', 100)->nullable();
            $table->string('identification', 30)->nullable();
            $table->string('account_type', 10)->nullable();
            $table->string('account_number', 40)->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->string('currency', 3)->nullable();
            $table->string('response_status', 100)->nullable();
            $table->text('response_message')->nullable();
            $table->string('row_result', 30)->default('unmatched');
            $table->json('raw_payload');
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['payment_file_id', 'line_number'], 'cot_pay_file_line_unique');
            $table->index(['quotation_id', 'row_result'], 'cot_pay_detail_quote_result_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cot_quotation_payment_file_details');
    }
};
