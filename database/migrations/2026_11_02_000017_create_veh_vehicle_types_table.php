<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('veh_vehicle_types', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('unidos_id')->unique();
            $table->string('description', 50);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        DB::table('veh_vehicle_types')->insert([
            [
                'unidos_id'   => 1,
                'description' => 'PARTICULAR',
                'status'      => true,
                'created_at'  => now(),
            ],
            [
                'unidos_id'   => 2,
                'description' => 'COMERCIAL',
                'status'      => true,
                'created_at'  => now(),
            ],
            [
                'unidos_id'   => 3,
                'description' => 'PÚBLICO',
                'status'      => true,
                'created_at'  => now(),
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('veh_vehicle_types');
    }
};
