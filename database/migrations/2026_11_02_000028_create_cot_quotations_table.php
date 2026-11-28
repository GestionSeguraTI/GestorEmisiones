<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cot_quotations', function (Blueprint $table): void {
            $table->id();
            $table->ulid('public_id')->unique();

            // Product, plan, insurance type and insured range belong to Core and are service-validated references.
            $table->unsignedBigInteger('pro_product_id')->index();
            $table->unsignedBigInteger('insurance_type_id')->nullable()->index();
            $table->unsignedBigInteger('plan_id')->nullable()->index();
            $table->unsignedBigInteger('insured_amount_range_id')->nullable()->index();

            $table->foreignId('status_id')->constrained('cot_quotation_statuses')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('owner_id')->constrained('clients')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('payer_id')->constrained('clients')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('agency_id')->constrained('agencies')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('payment_method_id')->constrained('gen_payment_methods')->restrictOnDelete()->cascadeOnUpdate();
            $table->string('payment_account_type', 3)->nullable();
            $table->string('payment_account_number', 30)->nullable();

            $table->foreignId('vehicle_id')->nullable()->constrained('veh_vehicles')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('vehicle_state_id')->nullable()->constrained('veh_vehicle_states')->restrictOnDelete();
            $table->foreignId('concessionaire_id')->nullable()->constrained('veh_concessionaires')->restrictOnDelete()->cascadeOnUpdate();
            $table->unsignedTinyInteger('credit_term_years')->nullable();
            $table->boolean('requires_inspection')->default(false);
            $table->foreignId('credit_province_id')->nullable()->constrained('gen_provinces')->restrictOnDelete()->cascadeOnUpdate();
            $table->foreignId('credit_city_id')->nullable()->constrained('gen_cities')->restrictOnDelete()->cascadeOnUpdate();
            $table->boolean('includes_insurance')->default(false);
            $table->boolean('includes_loss_of_profit')->default(false);
            $table->date('credit_date')->nullable();
            $table->date('first_payment_date')->nullable();
            $table->date('credit_end_date')->nullable();
            $table->string('operation_number', 100)->nullable();

            $table->decimal('initial_insured_amount', 14, 2)->nullable();
            $table->decimal('net_rate', 8, 4)->nullable();
            $table->decimal('farmer_insurance_rate', 8, 5)->nullable();
            $table->decimal('superintendency_rate', 8, 5)->nullable();
            $table->decimal('vat_rate', 8, 5)->nullable();
            $table->decimal('loss_of_profit_amount', 14, 2)->nullable();
            $table->string('calculation_mode', 20)->nullable();
            $table->timestamp('calculated_at')->nullable();

            $table->boolean('has_insurability_conditions')->default(false);
            $table->uuid('created_by_user_uuid');
            $table->uuid('cancelled_by_user_uuid')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancellation_reason_id')->nullable()->constrained('cot_quotation_cancellation_reasons')->restrictOnDelete()->cascadeOnUpdate();
            $table->text('cancellation_note')->nullable();
            $table->timestamp('last_activity_at')->nullable()->index();

            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cot_quotations');
    }
};
