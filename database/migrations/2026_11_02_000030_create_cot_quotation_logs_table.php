<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cot_quotation_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')
                ->constrained('cot_quotations')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->uuid('user_uuid')->nullable();
            $table->string('event', 60);
            $table->string('description', 255);
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['quotation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cot_quotation_logs');
    }
};
