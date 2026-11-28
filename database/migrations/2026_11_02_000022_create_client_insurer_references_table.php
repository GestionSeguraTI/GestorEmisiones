<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('client_insurer_references', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained('clients')->cascadeOnDelete()->cascadeOnUpdate();
            // Logical reference to the insurer managed in Core; cross-database FK is intentionally omitted.
            $table->unsignedBigInteger('insurer_id');
            $table->string('remote_id', 100);
            $table->timestamps();

            $table->unique(['client_id', 'insurer_id'], 'client_insurer_ref_client_insurer_uq');
            $table->index('insurer_id', 'client_insurer_ref_insurer_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_insurer_references');
    }
};
