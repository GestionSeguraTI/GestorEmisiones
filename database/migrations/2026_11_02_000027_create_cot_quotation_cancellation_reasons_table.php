<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cot_quotation_cancellation_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('description');
            $table->string('slug')->unique();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        $now = now();

        DB::table('cot_quotation_cancellation_reasons')->insert([
            [
                'description' => 'Cambio de opinión del cliente con uso del servicio',
                'slug'        => 'cambio-opinion-cliente-con-uso-servicio',
                'sort_order'  => 2,
                'status'      => true,
                'created_at'  => $now,
                'updated_at'  => $now,
            ],
            [
                'description' => 'Cambio de opinión del cliente sin uso del servicio',
                'slug'        => 'cambio-opinion-cliente-sin-uso-servicio',
                'sort_order'  => 3,
                'status'      => true,
                'created_at'  => $now,
                'updated_at'  => $now,
            ],
            [
                'description' => 'Cancelada falta de pago',
                'slug'        => 'cancelada-falta-pago',
                'sort_order'  => 4,
                'status'      => true,
                'created_at'  => $now,
                'updated_at'  => $now,
            ],
            [
                'description' => 'Fin de vigencia',
                'slug'        => 'fin-vigencia',
                'sort_order'  => 5,
                'status'      => true,
                'created_at'  => $now,
                'updated_at'  => $now,
            ],
            [
                'description' => 'GS - Rechazo WS',
                'slug'        => 'gs-rechazo-ws',
                'sort_order'  => 6,
                'status'      => true,
                'created_at'  => $now,
                'updated_at'  => $now,
            ],
            [
                'description' => 'No posee cuenta/tarjeta activa',
                'slug'        => 'no-posee-cuenta-tarjeta-activa',
                'sort_order'  => 7,
                'status'      => true,
                'created_at'  => $now,
                'updated_at'  => $now,
            ],
            [
                'description' => 'Venta de prueba',
                'slug'        => 'venta-prueba',
                'sort_order'  => 8,
                'status'      => true,
                'created_at'  => $now,
                'updated_at'  => $now,
            ],
            [
                'description' => 'Venta rechazada por el banco',
                'slug'        => 'venta-rechazada-banco',
                'sort_order'  => 9,
                'status'      => true,
                'created_at'  => $now,
                'updated_at'  => $now,
            ],
        ]);

        DB::table('cot_quotation_cancellation_reasons')->insert([
            'description' => 'Rechazado por nuevo proceso',
            'slug' => 'rechazado-por-nuevo-proceso',
            'sort_order' => 2,
            'status' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('cot_quotation_cancellation_reasons');
    }
};
