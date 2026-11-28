<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('veh_vehicle_states', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('unidos_id')->unique();
            $table->string('description', 100);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        DB::table('veh_vehicle_states')->insert([
            ['unidos_id' => 1, 'description' => 'NUEVO', 'status' => true, 'created_at' => now(), 'updated_at' => now()],
            ['unidos_id' => 2, 'description' => 'USADO', 'status' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        Schema::create('veh_annual_depreciations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_state_id')->constrained('veh_vehicle_states')->restrictOnDelete();
            $table->unsignedTinyInteger('year_number');
            $table->decimal('factor', 12, 8);
            $table->decimal('percentage', 8, 5);
            $table->boolean('status')->default(true);
            $table->timestamps();
            $table->unique(['vehicle_state_id', 'year_number']);
        });

        $factors = [
            1 => [1.00000000, 0], 2 => [0.88000000, 12], 3 => [0.83600000, 5],
            4 => [0.79420000, 5], 5 => [0.75449000, 5], 6 => [0.71676550, 5],
        ];
        $usedFactors = [
            1 => [1.00000000, 0], 2 => [0.95000000, 5], 3 => [0.90250000, 5],
            4 => [0.85737500, 5], 5 => [0.81450625, 5], 6 => [0.77378094, 5],
        ];

        foreach ([1 => $factors, 2 => $usedFactors] as $stateId => $rows) {
            foreach ($rows as $year => [$factor, $percentage]) {
                DB::table('veh_annual_depreciations')->insert([
                    'vehicle_state_id' => $stateId,
                    'year_number' => $year,
                    'factor' => $factor,
                    'percentage' => $percentage,
                    'status' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('veh_annual_depreciations');
        Schema::dropIfExists('veh_vehicle_states');
    }
};
