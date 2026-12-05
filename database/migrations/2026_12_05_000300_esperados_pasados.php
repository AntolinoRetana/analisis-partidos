<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Lo que el modelo esperaba (córners, tarjetas, remates y al arco, total del partido) en partidos pasados sin
// pronóstico guardado, calculado solo con datos de antes. Solo para "Cómo llegan" del reporte: aparte de
// predictions y prediction_markets, y no la leen el historial, el fantasma, dinero_real ni la lista.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('esperados_pasados', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $t->string('model_version', 20);
            $t->float('corners')->nullable();
            $t->float('tarjetas')->nullable();
            $t->float('remates')->nullable();
            $t->float('remates_a_puerta')->nullable();
            // Corte usado (solo partidos anteriores a este momento) y cuándo se calculó
            $t->timestamp('datos_hasta');
            $t->timestamp('calculado_en');
            $t->unique(['fixture_id', 'model_version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('esperados_pasados');
    }
};
