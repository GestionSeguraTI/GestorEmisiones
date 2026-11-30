<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cot_quotations', function (Blueprint $table): void {
            $table->string('payment_financial_entity', 150)->nullable()->after('payment_account_number');
        });
    }

    public function down(): void
    {
        Schema::table('cot_quotations', function (Blueprint $table): void {
            $table->dropColumn('payment_financial_entity');
        });
    }
};
