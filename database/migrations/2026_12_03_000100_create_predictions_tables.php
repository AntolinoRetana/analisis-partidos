<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Pronósticos guardados: uno por partido y versión del modelo, con una fila por mercado
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('predictions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $t->string('model_version', 20);
            // Resumen de los parámetros usados: cambia si se cambia config/modelo.php
            $t->string('fingerprint', 12);
            // 'liga' o 'cruzado'
            $t->string('model', 10);
            // Solo se usaron partidos anteriores a este momento
            $t->timestamp('data_until');
            $t->decimal('expected_home', 5, 3);
            $t->decimal('expected_away', 5, 3);
            // Códigos de los datos que faltaron (ver config/modelo.php, 'faltan')
            $t->json('missing');
            // Números para el reporte: fuerzas, medias de córners, goleadores...
            $t->json('details');
            $t->timestamps();
            $t->unique(['fixture_id', 'model_version']);
        });

        Schema::create('prediction_markets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('prediction_id')->constrained()->cascadeOnDelete();
            // Por ejemplo: '1x2' / 'local', 'goles' / 'mas_2.5', 'goleador_local' / 'Mbappé'
            $t->string('market', 40);
            $t->string('selection', 120);
            $t->decimal('probability', 6, 5);
            $t->index(['prediction_id', 'market']);
            $t->index('market');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prediction_markets');
        Schema::dropIfExists('predictions');
    }
};
