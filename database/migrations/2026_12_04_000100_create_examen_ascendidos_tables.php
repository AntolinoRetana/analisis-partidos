<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Fase 4, paso 9: ascendidos con tipo de cambio, medido como variante (el modelo oficial no cambia).
// Solo goles esperados: los mercados se calculan al medir. Sin cuotas.
return new class extends Migration
{
    public function up(): void
    {
        // Equipos nuevos en una liga y temporada, de dónde vienen y su punto de partida en la variante
        Schema::create('examen_ascendidos_equipos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('temporada');
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            // abajo (de la división de abajo), arriba (descendido), otra o sin_datos
            $table->string('origen', 10);
            $table->foreignId('liga_anterior_id')->nullable()->constrained('competitions')->nullOnDelete();
            // Fuerza en su liga anterior al empezar la temporada, y el punto de partida convertido (solo "abajo")
            $table->double('ataque_anterior')->nullable();
            $table->double('defensa_anterior')->nullable();
            $table->double('centro_ataque')->nullable();
            $table->double('centro_defensa')->nullable();
            $table->unique(['competition_id', 'temporada', 'team_id']);
        });

        // Goles esperados de cada partido con el método oficial y con la variante
        Schema::create('examen_ascendidos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('competition_id')->constrained()->cascadeOnDelete();
            $table->string('periodo', 10);
            $table->unsignedSmallInteger('temporada');
            // Partido número N de cada equipo en esa temporada de liga
            $table->unsignedSmallInteger('jornada_local');
            $table->unsignedSmallInteger('jornada_visita');
            // origen de examen_ascendidos_equipos, o null si el equipo ya estaba
            $table->string('origen_local', 10)->nullable();
            $table->string('origen_visita', 10)->nullable();
            $table->double('oficial_local');
            $table->double('oficial_visita');
            $table->double('variante_local');
            $table->double('variante_visita');
            $table->unsignedTinyInteger('goles_local');
            $table->unsignedTinyInteger('goles_visita');
            $table->unique('fixture_id');
            $table->index(['competition_id', 'periodo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('examen_ascendidos');
        Schema::dropIfExists('examen_ascendidos_equipos');
    }
};
