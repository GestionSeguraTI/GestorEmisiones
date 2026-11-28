<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gen_person_types', function (Blueprint $table) {
            $table->id();
            $table->string('description', 50);
            $table->unsignedInteger('unidos_id')->unique();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        $personTypes = [
            [1, 'NATURAL'],
            [2, 'JURIDICA'],
        ];

        $createdAt = now();

        $records = collect($personTypes)
            ->map(function (array $personType) use ($createdAt): array {
                [$unidosId, $description] = $personType;

                return [
                    'unidos_id' => $unidosId,
                    'description' => $description,
                    'status' => true,
                    'created_at' => $createdAt,
                    'updated_at' => null,
                ];
            })
            ->all();

        DB::table('gen_person_types')->insert($records);
    }

    public function down(): void
    {
        Schema::dropIfExists('gen_person_types');
    }
};
