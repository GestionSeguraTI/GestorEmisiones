<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cot_quotation_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('description');
            $table->string('slug')->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        $now = now();

        DB::table('cot_quotation_statuses')->insert([
            [
                'description' => 'Registro',
                'slug'        => 'registro',
                'sort_order'  => 1,
                'status'      => true,
                'created_at'  => $now,
                'updated_at'  => $now,
            ],
            [
                'description' => 'Pendiente respaldo',
                'slug'        => 'pendiente-respaldo',
                'sort_order'  => 2,
                'status'      => true,
                'created_at'  => $now,
                'updated_at'  => $now,
            ],
            [
                'description' => 'Pendiente',
                'slug'        => 'pendiente',
                'sort_order'  => 3,
                'status'      => true,
                'created_at'  => $now,
                'updated_at'  => $now,
            ],
            [
                'description' => 'Pendiente envío proveedor',
                'slug'        => 'pendiente-envio-proveedor',
                'sort_order'  => 4,
                'status'      => true,
                'created_at'  => $now,
                'updated_at'  => $now,
            ],
            [
                'description' => 'Pendiente tarjeta',
                'slug'        => 'pendiente-tarjeta',
                'sort_order'  => 5,
                'status'      => true,
                'created_at'  => $now,
                'updated_at'  => $now,
            ],
            [
                'description' => 'Finalizado',
                'slug'        => 'finalizado',
                'sort_order'  => 6,
                'status'      => true,
                'created_at'  => $now,
                'updated_at'  => $now,
            ],
            [
                'description' => 'Rechazado',
                'slug'        => 'rechazado',
                'sort_order'  => 7,
                'status'      => true,
                'created_at'  => $now,
                'updated_at'  => $now,
            ],
            [
                'description' => 'Cancelado',
                'slug'        => 'cancelado',
                'sort_order'  => 8,
                'status'      => true,
                'created_at'  => $now,
                'updated_at'  => $now,
            ],
            [
                'description' => 'Caducado por inacción',
                'slug'        => 'caducado-por-inaccion',
                'sort_order'  => 9,
                'status'      => true,
                'created_at'  => $now,
                'updated_at'  => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('cot_quotation_statuses');
    }
};
