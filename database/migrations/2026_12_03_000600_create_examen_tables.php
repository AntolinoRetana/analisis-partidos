<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Fase 4: lo que dijo el modelo congelado en cada partido del estudio y de los exámenes, y si pasó.
// Sin cuotas: la comparación con Bet365 las lee aparte, al final.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('examen_opciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('competition_id')->constrained()->cascadeOnDelete();
            // estudio, examen_1 o examen_2
            $table->string('periodo', 10);
            // ajuste, control, otras_europeas, america o copas (config/examenes.php)
            $table->string('grupo', 20);
            // liga o cruzado
            $table->string('modelo', 10);
            // oficial (el modelo congelado) o una variante que se prueba (sin_arbitro, ascendidos...)
            $table->string('variante', 15)->default('oficial');
            $table->string('mercado', 40);
            $table->string('opcion', 40);
            $table->double('probabilidad');
            // Nivel oficial (probabilidad y topes) y el que daría la escala con señales (paso 7)
            $table->string('nivel', 12);
            $table->string('nivel_senales', 12)->nullable();
            // Lo que pasa en un partido cualquiera de la liga (null si no se sabe)
            $table->double('lo_normal')->nullable();
            // null: falta el dato para saberlo
            $table->boolean('paso')->nullable();
            $table->index(['periodo', 'grupo', 'variante']);
            $table->index('fixture_id');
        });

        // Qué se corrió: una fila por competición (null = copas) y periodo
        Schema::create('examen_corridas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('periodo', 10);
            $table->string('version', 20);
            $table->string('huella', 12);
            $table->unsignedInteger('partidos');
            $table->unsignedInteger('opciones');
            $table->unsignedInteger('segundos');
            $table->timestamps();
            $table->unique(['competition_id', 'periodo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('examen_corridas');
        Schema::dropIfExists('examen_opciones');
    }
};
