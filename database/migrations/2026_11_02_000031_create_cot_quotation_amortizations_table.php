<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cot_quotation_amortizations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('quotation_id')->constrained('cot_quotations')->cascadeOnDelete();
            $table->unsignedTinyInteger('year_number');
            $table->unsignedTinyInteger('installment_number');
            $table->date('payment_date');
            $table->foreignId('depreciation_id')->nullable()->constrained('veh_annual_depreciations')->nullOnDelete();
            $table->decimal('depreciation_factor', 12, 8);
            $table->decimal('depreciation_percentage', 8, 5);
            $table->decimal('insured_amount', 14, 2);
            $table->decimal('net_rate', 8, 4);
            $table->decimal('base_net_premium', 14, 2);
            $table->decimal('net_premium', 14, 2);
            $table->decimal('farmer_insurance_amount', 14, 2);
            $table->decimal('superintendency_amount', 14, 2);
            // Logical Core reference, validated by the amortization service.
            $table->unsignedBigInteger('admission_right_id')->nullable()->index();
            $table->decimal('admission_right_amount', 14, 2);
            $table->decimal('subtotal_before_vat', 14, 2);
            $table->decimal('vat_rate', 8, 5);
            $table->decimal('vat_amount', 14, 2);
            $table->decimal('total_premium', 14, 2);
            $table->decimal('monthly_installment', 14, 2);
            $table->timestamps();
            $table->unique(['quotation_id', 'year_number', 'installment_number'], 'cot_amort_qtr_yr_inst_uniq');
            $table->index(['quotation_id', 'payment_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cot_quotation_amortizations');
    }
};
