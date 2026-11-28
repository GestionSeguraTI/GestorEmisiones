<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('datamall_consultations', function (Blueprint $table) {
            $table->id();

            // Identificación consultada
            $table->string('cedula', 20)->index();

            // Respuesta completa del servicio (1 fila, TODO el JSON)
            $table->json('response_json')->nullable();

            // Estado de la consulta
            $table->boolean('ok')->default(false);
            $table->string('error_message')->nullable();

            // Fecha/hora exacta de la consulta
            $table->timestamp('consulted_at')->useCurrent();

            $table->timestamps();

            // Evita duplicados exactos innecesarios
            $table->index(['cedula', 'ok']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('datamall_consultations');
    }
};
