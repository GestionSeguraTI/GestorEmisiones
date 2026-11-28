<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cot_quotation_beneficiaries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cot_quotation_id')->constrained('cot_quotations')->cascadeOnDelete()->cascadeOnUpdate();
            $table->foreignId('client_id')->constrained('clients')->restrictOnDelete()->cascadeOnUpdate();
            $table->decimal('participation_percentage', 5, 2);
            $table->string('kinship', 100);
            $table->timestamps();
            $table->unique(['cot_quotation_id', 'client_id'], 'cot_q_beneficiary_client_unq');
        });

        Schema::create('cot_quotation_insurability_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cot_quotation_id')->constrained('cot_quotations')->cascadeOnDelete()->cascadeOnUpdate();
            $table->text('condition_description');
            $table->string('doctor_name', 255);
            $table->date('diagnosis_date');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cot_quotation_insurability_details');
        Schema::dropIfExists('cot_quotation_beneficiaries');
    }
};
