<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('agency_product_goal_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('agency_id')->constrained('agencies')->restrictOnDelete();
            $table->unsignedSmallInteger('effective_year');
            $table->unsignedTinyInteger('effective_month');
            $table->date('valid_to')->nullable();
            $table->unsignedBigInteger('created_by_user_id')->nullable();
            $table->unsignedBigInteger('updated_by_user_id')->nullable();
            $table->timestamps();

            $table->unique(['agency_id', 'effective_year', 'effective_month'], 'agency_goal_version_period_unique');
            $table->index(['agency_id', 'valid_to'], 'agency_goal_version_current_idx');
            $table->index('created_by_user_id', 'agency_goal_version_created_by_idx');
            $table->index('updated_by_user_id', 'agency_goal_version_updated_by_idx');
        });

        Schema::create('agency_product_goal_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('version_id')->constrained('agency_product_goal_versions')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->comment('Referencia lógica a core.products.id');
            $table->unsignedInteger('target_units');
            $table->timestamps();

            $table->unique(['version_id', 'product_id'], 'agency_goal_item_product_unique');
            $table->index('product_id', 'agency_goal_item_product_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agency_product_goal_items');
        Schema::dropIfExists('agency_product_goal_versions');
    }
};
