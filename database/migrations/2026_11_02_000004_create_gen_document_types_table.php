<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gen_document_types', function (Blueprint $table) {
            $table->id();
            $table->string('description', 100);
            $table->unsignedInteger('unidos_id')->unique();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        $now = now();

        DB::table('gen_document_types')->insert([
            [
                'description' => 'CEDULA',
                'unidos_id' => 1,
                'status' => 1,
                'created_at' => $now,
            ],
            [
                'description' => 'PASAPORTE',
                'unidos_id' => 2,
                'status' => 1,
                'created_at' => $now,
            ],
            [
                'description' => 'REGISTRO UNICO CONTRIBUYENTE (RUC)',
                'unidos_id' => 5,
                'status' => 1,
                'created_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('gen_document_types');
    }
};
