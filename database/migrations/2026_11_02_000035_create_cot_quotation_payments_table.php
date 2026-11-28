<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cot_quotation_payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quotation_id')->constrained('cot_quotations')->restrictOnDelete();
            $table->foreignId('payment_file_id')->constrained('cot_quotation_payment_files')->restrictOnDelete();
            $table->foreignId('payment_file_detail_id')
                ->constrained('cot_quotation_payment_file_details')
                ->restrictOnDelete();
            $table->date('due_date');
            $table->decimal('amount', 12, 2);
            $table->string('account_type', 10);
            $table->string('account_number', 40);
            $table->string('external_item_id', 100)->nullable();
            $table->timestamps();

            $table->unique(['quotation_id', 'due_date'], 'cot_payment_quote_due_unique');
            $table->unique('payment_file_detail_id', 'cot_payment_detail_unique');
            $table->index(['payment_file_id', 'due_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cot_quotation_payments');
    }
};
