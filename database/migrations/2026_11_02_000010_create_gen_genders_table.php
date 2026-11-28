<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gen_genders', function (Blueprint $table) {
            $table->id();
            $table->string('description', 50);
            $table->string('unidos_id', 1)->unique();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        $genders = [
            ['F', 'FEMENINO'],
            ['M', 'MASCULINO'],
        ];

        $createdAt = now();

        $records = collect($genders)
            ->map(function (array $gender) use ($createdAt): array {
                [$unidosId, $description] = $gender;

                return [
                    'unidos_id' => $unidosId,
                    'description' => $description,
                    'status' => true,
                    'created_at' => $createdAt,
                    'updated_at' => null,
                ];
            })
            ->all();

        DB::table('gen_genders')->insert($records);
    }

    public function down(): void
    {
        Schema::dropIfExists('gen_genders');
    }
};
