<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Fase 5: apuestas de cada usuario (práctica y registro de las reales). Las cuotas anotadas viven solo aquí:
// el modelo nunca lee estas tablas (CuotasSeparadasTest).
// Práctica: 1 o 0.5 unidades, folds de hasta 5, con bloqueos. Real (registro): lo que de verdad se apostó, sin bloqueos;
// lo que pasa de las reglas queda marcado en 'warnings'.
return new class extends Migration
{
    public function up(): void
    {
        // Ajustes por usuario. Cada cambio es una fila nueva con la fecha desde la que vale (no se pisa la historia)
        Schema::create('bet_settings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->date('valid_from');
            $t->decimal('bankroll', 12, 2);
            $t->decimal('real_bankroll', 12, 2)->nullable();
            $t->decimal('stake_percent', 4, 2)->default(1);
            $t->decimal('daily_limit', 5, 2)->default(3);
            $t->decimal('weekly_limit', 5, 2)->default(6);
            $t->unsignedTinyInteger('fold_max')->default(3);
            $t->timestamps();
            $t->unique(['user_id', 'valid_from']);
        });

        // Una apuesta: sencilla (1 selección) o fold (2 o más)
        Schema::create('bets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('mode', 10);                     // practica | real (registro)
            $t->decimal('units', 8, 2);                 // práctica: 1 o 0.5; real: monto ÷ unidad
            $t->decimal('unit_value', 12, 2);           // valor de 1 unidad al anotar
            $t->decimal('stake', 12, 2);                // real: el monto que de verdad se apostó
            $t->decimal('odd', 10, 3);                  // cuota total (en un fold, el producto)
            $t->string('status', 10)->default('pendiente'); // pendiente | ganada | perdida | anulada
            $t->decimal('profit', 12, 2)->nullable();
            $t->json('warnings')->nullable();           // real: pasa_unidad, limite_dia, limite_semana, fold_grande, nivel_baja, sin_pronostico
            $t->timestamp('placed_at');
            $t->timestamp('settled_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'mode', 'placed_at']);
        });

        // Cada selección guarda la copia del pronóstico de ese momento. Apunta al pronóstico (fijo por partido y
        // versión), no a la fila del mercado: esa se vuelve a crear cada vez que se recalcula antes del inicio.
        // Sin pronóstico (solo en real): partido, pronóstico, mercado y copia quedan vacíos; se describe a mano y el
        // usuario marca el resultado.
        Schema::create('bet_selections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('bet_id')->constrained()->cascadeOnDelete();
            $t->foreignId('fixture_id')->nullable()->constrained();
            $t->foreignId('prediction_id')->nullable()->constrained();
            $t->string('market', 40)->nullable();
            $t->string('selection', 120)->nullable();
            $t->string('description', 200)->nullable();  // texto de la selección sin pronóstico
            $t->double('probability')->nullable();
            $t->string('confidence', 12)->nullable();
            $t->double('usual')->nullable();
            $t->string('model_version', 20)->nullable();
            $t->decimal('odd', 10, 3);
            $t->string('outcome', 10)->nullable();      // ganada | perdida | anulada (vacío: pendiente)
            $t->boolean('manual')->default(false);       // el resultado lo marcó el usuario
            $t->timestamps();
            $t->unique(['bet_id', 'fixture_id']);        // un fold, siempre partidos distintos
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bet_selections');
        Schema::dropIfExists('bets');
        Schema::dropIfExists('bet_settings');
    }
};
