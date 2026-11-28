<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gen_payment_methods', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('unidos_id')->unique();
            $table->string('description', 100);
            $table->string('slug', 100)->nullable()->unique();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        DB::table('gen_payment_methods')->insert([
            [
                'unidos_id'   => 1,
                'description' => 'DEPÓSITO/TRANSFERENCIA',
                'status'      => true,
                'created_at'  => now(),
                'updated_at'  => now(),
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('gen_payment_methods');
    }
};
