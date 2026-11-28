<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('veh_vehicle_uses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('unidos_id')->unique();
            $table->string('description', 50);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        $createdAt = now();

        DB::table('veh_vehicle_uses')->insert([
            [
                'unidos_id'   => 1,
                'description' => 'AUTO',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 2,
                'description' => 'BAÑERA',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 3,
                'description' => 'BUS',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 4,
                'description' => 'BUSETA',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 5,
                'description' => 'CABEZAL',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 6,
                'description' => 'CAMIÓN',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 7,
                'description' => 'CAMIONETA',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 8,
                'description' => 'FURGÓN',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 9,
                'description' => 'FURGONETA',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 10,
                'description' => 'JEEP / SUV',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 11,
                'description' => 'MOTO',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 12,
                'description' => 'PESADO',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 13,
                'description' => 'PICK UP',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 14,
                'description' => 'PLATAFORMA',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 15,
                'description' => 'RETROEXCAVADORA',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 16,
                'description' => 'SEMI PESADO',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 17,
                'description' => 'TRÁILER',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 18,
                'description' => 'VAN',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 19,
                'description' => 'VOLQUETA',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('veh_vehicle_uses');
    }
};
