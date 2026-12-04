<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Fase 4, paso 7: las señales de patrones de cada opción del examen (55 % o más), recontadas para medirlas.
// Solo medición: no la lee el modelo.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('examen_senales', function (Blueprint $table) {
            $table->unsignedBigInteger('examen_opcion_id')->primary();
            $table->unsignedBigInteger('fixture_id')->index();
            // Una letra por señal, en el orden de SenalesDelExamen::CLAVES: F a favor, C en contra, N neutral, - sin muestra
            $table->string('lecturas', 5);
            $table->unsignedTinyInteger('favor');
            $table->unsignedTinyInteger('contra');
            // Nivel que dan solo las señales y si el nivel guardado con señales es el menor entre el oficial y este
            $table->string('nivel_senal', 12);
            $table->boolean('coincide');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('examen_senales');
    }
};
