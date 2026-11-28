<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('identification_type_id')->nullable()->constrained('gen_document_types')->restrictOnDelete();
            $table->foreignId('person_type_id')->nullable()->constrained('gen_person_types')->restrictOnDelete();
            $table->string('identification', 20)->unique();
            $table->string('name')->nullable();
            $table->string('first_name', 100)->nullable();
            $table->string('middle_name', 100)->nullable();
            $table->string('first_surname', 100)->nullable();
            $table->string('second_surname', 100)->nullable();
            $table->string('account')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 30)->nullable();
            $table->date('birth_date')->nullable();
            $table->foreignId('gender_id')->nullable()->constrained('gen_genders')->restrictOnDelete();
            $table->foreignId('marital_status_id')->nullable()->constrained('gen_marital_statuses')->restrictOnDelete();
            $table->foreignId('occupation_id')->nullable()->constrained('gen_occupations')->restrictOnDelete();
            $table->decimal('income', 15, 2)->nullable();
            $table->string('residence_phone', 30)->nullable();
            $table->string('residence_address', 255)->nullable();
            $table->string('office_phone', 30)->nullable();
            $table->string('office_address', 255)->nullable();
            $table->foreignId('residence_province_id')->nullable()->constrained('gen_provinces')->restrictOnDelete();
            $table->foreignId('residence_city_id')->nullable()->constrained('gen_cities')->restrictOnDelete();
            $table->string('nationality')->nullable();
            $table->foreignId('birth_country_id')->nullable()->constrained('gen_countries')->restrictOnDelete();
            $table->foreignId('birth_province_id')->nullable()->constrained('gen_provinces')->restrictOnDelete();
            $table->foreignId('birth_city_id')->nullable()->constrained('gen_cities')->restrictOnDelete();
            $table->boolean('status')->default(true)->index();
            $table->timestamps();
            $table->index('birth_date');
            $table->index('nationality');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clients');
    }
};
