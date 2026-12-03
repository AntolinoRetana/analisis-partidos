<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Bajas marcadas a mano por el administrador, y el estado de la revisión de bajas de cada partido
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('absences', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $t->foreignId('team_id')->constrained();
            $t->string('player_name');
            // 'ataque' (atacante o mediocampista) o 'defensa' (defensa o portero)
            $t->string('position', 10);
            // 'bajo', 'medio' o 'alto'; vacío en un atacante de la tabla de goleadores (cuenta su parte)
            $t->string('impact', 10)->nullable();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['fixture_id', 'team_id', 'player_name']);
        });

        Schema::table('fixtures', function (Blueprint $t) {
            // "Bajas revisadas, sin novedades"
            $t->timestamp('absences_reviewed_at')->nullable();
        });

        Schema::table('predictions', function (Blueprint $t) {
            // 'sin_revisar', 'revisadas' o 'con_bajas'
            $t->string('absences', 12)->default('sin_revisar');
        });

        Schema::table('prediction_markets', function (Blueprint $t) {
            // Probabilidad sin el ajuste por bajas (solo en partidos con bajas que cambian el cálculo)
            $t->decimal('probability_base', 6, 5)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('prediction_markets', fn (Blueprint $t) => $t->dropColumn('probability_base'));
        Schema::table('predictions', fn (Blueprint $t) => $t->dropColumn('absences'));
        Schema::table('fixtures', fn (Blueprint $t) => $t->dropColumn('absences_reviewed_at'));
        Schema::dropIfExists('absences');
    }
};
