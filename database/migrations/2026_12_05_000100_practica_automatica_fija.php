<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Lo que apuesta el fantasma queda fijo:
// 1. practica_automatica se vuelve a crear (estaba vacía) con la regla de cada fila y sin borrado en cascada: borrar el
//    partido o el pronóstico de una fila falla en vez de llevarse lo apostado.
// 2. practica_automatica_cambios: cada cambio de resultado o de cuota (fila, campo, antes, después, motivo, fecha).
// 3. practica_automatica_reglas: las reglas ya usadas, para notar si una vieja se editó o se quitó.
return new class extends Migration
{
    public function up(): void
    {
        // Solo se puede rehacer vacía: nunca se borra lo apostado
        if (DB::table('practica_automatica')->exists()) {
            throw new RuntimeException('practica_automatica tiene filas: no se puede rehacer sin borrarlas.');
        }

        Schema::drop('practica_automatica');

        Schema::create('practica_automatica', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixture_id')->constrained()->restrictOnDelete();
            // El pronóstico con el que se eligió (PronosticosEnVivo): no cambia nunca
            $t->foreignId('prediction_id')->constrained()->restrictOnDelete();
            $t->string('model_version', 20);
            // '1x2' (local, empate, visita) o 'goles' (mas_2.5, menos_2.5)
            $t->string('market', 10);
            $t->string('selection', 20);
            $t->string('confidence', 12);
            $t->decimal('probability', 6, 5);
            $t->decimal('usual', 6, 5)->nullable();
            // Regla con la que se eligió (desde, version_minima, niveles de config/apuestas.php)
            $t->json('regla');
            // acierto, fallo o anulada (del historial de aciertos). Puede cambiar si el historial lo corrige.
            $t->string('outcome', 10);
            // Siempre 1 unidad
            $t->decimal('units', 4, 2)->default(1);
            // Cuota Bet365 del CSV y cuál se usó ('antes' o 'cierre'); sin cuota, las dos vacías y sin ganancia.
            // Puede cambiar si llega la cuota que faltaba o la de antes en vez de la de cierre.
            $t->decimal('odd', 8, 3)->nullable();
            $t->string('odd_moment', 10)->nullable();
            $t->decimal('profit', 8, 3)->nullable();
            $t->timestamps();
            $t->unique(['fixture_id', 'market', 'selection']);
        });

        Schema::create('practica_automatica_cambios', function (Blueprint $t) {
            $t->id();
            $t->foreignId('practica_automatica_id')->constrained('practica_automatica')->restrictOnDelete();
            // outcome, odd, odd_moment o profit
            $t->string('campo', 20);
            $t->string('antes', 30)->nullable();
            $t->string('despues', 30)->nullable();
            // resultado_corregido, sin_datos, fuera_de_tiempo, opcion_quitada, llego_la_cuota o llego_la_de_antes
            $t->string('motivo', 30);
            $t->timestamp('created_at');
        });

        Schema::create('practica_automatica_reglas', function (Blueprint $t) {
            $t->id();
            // Día desde el que vale ('AAAA-MM-DD', hora de El Salvador) y la regla completa
            $t->string('desde', 10)->unique();
            $t->json('regla');
            // Cuándo la vio el fantasma por primera vez
            $t->timestamp('vista_en');
        });
    }

    public function down(): void
    {
        if (DB::table('practica_automatica')->exists()) {
            throw new RuntimeException('practica_automatica tiene filas: no se puede volver atrás sin borrarlas.');
        }

        Schema::drop('practica_automatica_reglas');
        Schema::drop('practica_automatica_cambios');
        Schema::drop('practica_automatica');

        Schema::create('practica_automatica', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $t->foreignId('prediction_id')->constrained()->cascadeOnDelete();
            $t->string('model_version', 20);
            $t->string('market', 10);
            $t->string('selection', 20);
            $t->string('confidence', 12);
            $t->decimal('probability', 6, 5);
            $t->decimal('usual', 6, 5)->nullable();
            $t->string('outcome', 10);
            $t->decimal('units', 4, 2)->default(1);
            $t->decimal('odd', 8, 3)->nullable();
            $t->string('odd_moment', 10)->nullable();
            $t->decimal('profit', 8, 3)->nullable();
            $t->timestamps();
            $t->unique(['fixture_id', 'market', 'selection']);
        });
    }
};
