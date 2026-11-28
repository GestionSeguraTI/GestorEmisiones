<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gen_occupations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('unidos_id')->unique();
            $table->string('description', 100);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        $createdAt = now();

        DB::table('gen_occupations')->insert([
            [
                'unidos_id'   => 1,
                'description' => 'AMA DE CASA',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 2,
                'description' => 'EMPLEADO PRIVADO',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 3,
                'description' => 'EMPLEADO PÚBLICO',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 4,
                'description' => 'ESTUDIANTE',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
            [
                'unidos_id'   => 5,
                'description' => 'JUBILADOS',
                'status'      => true,
                'created_at'  => $createdAt,
            ],
        ]);

    }

    public function down(): void
    {

        Schema::dropIfExists('gen_occupations');
    }
};
