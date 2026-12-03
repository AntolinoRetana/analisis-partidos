<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Confianza de cada opción: nivel, señales y motivos
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prediction_markets', function (Blueprint $t) {
            // 'alta', 'media_alta', 'media' o 'baja'; vacío en marcador exacto y doblete
            $t->string('confidence', 12)->nullable();
            // Por señal: [pasaron, partidos, 'favor' | 'neutral' | 'contra' | null]
            $t->json('signals')->nullable();
            // Por qué bajó: 'en_contra:h2h', 'sin_muestra', 'tope:copa'...
            $t->json('reasons')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('prediction_markets', function (Blueprint $t) {
            $t->dropColumn(['confidence', 'signals', 'reasons']);
        });
    }
};
