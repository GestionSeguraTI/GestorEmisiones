<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('veh_vehicles', function (Blueprint $table) {
            $table->id();

            $table->foreignId('brand_id')
                ->constrained('veh_brands')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->foreignId('model_id')
                ->constrained('veh_models')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->foreignId('province_id')
                ->constrained('gen_provinces')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->foreignId('city_id')
                ->constrained('gen_cities')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->foreignId('color_id')
                ->constrained('veh_colors')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->foreignId('vehicle_type_id')
                ->constrained('veh_vehicle_types')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->foreignId('vehicle_use_id')
                ->constrained('veh_vehicle_uses')
                ->restrictOnDelete()
                ->cascadeOnUpdate();

            $table->string('chassis', 100);
            $table->string('cpn_ramv', 100);
            $table->string('engine', 100);
            $table->string('plate', 16)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->decimal('commercial_value', 15, 2);

            $table->boolean('is_new')->default(true);
            $table->foreignId('vehicle_state_id')->nullable()->constrained('veh_vehicle_states')->restrictOnDelete();
            $table->boolean('requires_device')->default(false);

            $table->string('reference')->nullable();

            $table->timestamps();

            $table->index('chassis');
            $table->index('cpn_ramv');
            $table->index('engine');
            $table->index('plate');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('veh_vehicles');
    }
};
