<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// "Si jugaran como en sus ligas" (partidos de copa): una referencia sin ajuste por fuerza de liga, solo para ver y
// revisar en enero si sirve. Aparte de predictions: no la leen el modelo, el historial, el fantasma, dinero_real,
// Telegram ni las apuestas. Lo que pasó se guarda solo si hay datos reales.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('referencia_ligas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixture_id')->unique()->constrained()->cascadeOnDelete();
            // Esperado de cada equipo (el total es la suma)
            foreach (['goles', 'corners', 'remates', 'remates_a_puerta', 'tarjetas'] as $dato) {
                $t->float("{$dato}_local")->nullable();
                $t->float("{$dato}_visita")->nullable();
            }
            // Partidos usados: el local en casa y la visita fuera, en sus ligas
            $t->unsignedSmallInteger('partidos_local')->default(0);
            $t->unsignedSmallInteger('partidos_visita')->default(0);
            // Lo que pasó (total del partido, a los 90 minutos); null si no hay dato real
            foreach (['goles', 'corners', 'remates', 'remates_a_puerta', 'tarjetas'] as $dato) {
                $t->unsignedSmallInteger("real_{$dato}")->nullable();
            }
            // Corte usado (solo partidos anteriores a este momento) y cuándo se calculó
            $t->timestamp('datos_hasta');
            $t->timestamp('calculado_en');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referencia_ligas');
    }
};
