<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// El historial con su propio candado:
// 1. prediction_markets.outcome admite 'fuera_de_tiempo' (opciones de un pronóstico guardado desde el inicio).
// 2. cambios_de_hora: cada cambio del inicio de un partido que ya tiene pronóstico.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prediction_markets', function (Blueprint $t) {
            $t->string('outcome', 20)->nullable()->change();
        });

        Schema::create('cambios_de_hora', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            // Inicio de antes y de después (UTC)
            $t->timestamp('antes');
            $t->timestamp('despues');
            // Estado del partido en ese momento y cuántos pronósticos tenía
            $t->string('estado', 10)->nullable();
            $t->unsignedSmallInteger('pronosticos');
            $t->timestamp('created_at');
            $t->index('fixture_id');
        });
    }

    public function down(): void
    {
        Schema::drop('cambios_de_hora');

        Schema::table('prediction_markets', function (Blueprint $t) {
            $t->string('outcome', 10)->nullable()->change();
        });
    }
};
