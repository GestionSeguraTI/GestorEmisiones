<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gen_marital_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('description', 50);
            $table->unsignedInteger('unidos_id')->unique();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        $now = now();

        DB::table('gen_marital_statuses')->insert([
            [
                'description' => 'SOLTERO',
                'unidos_id' => 1,
                'status' => 1,
                'created_at' => $now,
            ],
            [
                'description' => 'CASADO',
                'unidos_id' => 2,
                'status' => 1,
                'created_at' => $now,
            ],
            [
                'description' => 'UNION DE HECHO',
                'unidos_id' => 3,
                'status' => 1,
                'created_at' => $now,
            ],
            [
                'description' => 'DIVORCIADO',
                'unidos_id' => 4,
                'status' => 1,
                'created_at' => $now,
            ],
            [
                'description' => 'VIUDO',
                'unidos_id' => 5,
                'status' => 1,
                'created_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('gen_marital_statuses');
    }
};
