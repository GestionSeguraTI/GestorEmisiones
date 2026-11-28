<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('veh_vehicle_accessories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')
                ->constrained('veh_vehicles')
                ->cascadeOnDelete()
                ->cascadeOnUpdate();
            $table->string('description');
            $table->decimal('value', 15, 2);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('veh_vehicle_accessories');
    }
};
