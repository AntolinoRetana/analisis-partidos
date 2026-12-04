<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Fase 5, paso 6: práctica automática (el "apostador fantasma").
// 1. Las cuotas Bet365 guardan si son de antes del partido o de cierre (el CSV trae las dos).
// 2. Tabla propia del fantasma, aparte de las apuestas de los usuarios y de las tablas del examen.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odds_reference', function (Blueprint $t) {
            // 'antes' (la de antes del partido) o 'cierre'
            $t->string('moment', 10)->default('antes');
            $t->dropUnique(['fixture_id', 'bookmaker', 'market', 'selection']);
            $t->unique(['fixture_id', 'bookmaker', 'market', 'selection', 'moment']);
        });

        // Los archivos "new/" solo traen la de cierre: la de sus partidos ya jugados es de cierre
        // (la de los por jugar llegó con los próximos partidos y es de antes)
        DB::table('odds_reference')
            ->whereIn('fixture_id', DB::table('fixtures')
                ->join('seasons', 'seasons.id', '=', 'fixtures.season_id')
                ->join('competitions', 'competitions.id', '=', 'seasons.competition_id')
                ->where('competitions.csv_code', 'like', 'new/%')
                ->where('fixtures.status', 'FT')
                ->select('fixtures.id'))
            ->update(['moment' => 'cierre']);

        // Con la columna nueva, PostgreSQL necesita estadísticas al día para leer rápido la cuota preferida
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ANALYZE odds_reference');
        }

        Schema::create('practica_automatica', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            // El último pronóstico guardado antes del inicio
            $t->foreignId('prediction_id')->constrained()->cascadeOnDelete();
            $t->string('model_version', 20);
            // '1x2' (local, empate, visita) o 'goles' (mas_2.5, menos_2.5)
            $t->string('market', 10);
            $t->string('selection', 20);
            $t->string('confidence', 12);
            $t->decimal('probability', 6, 5);
            $t->decimal('usual', 6, 5)->nullable();
            // acierto, fallo o anulada (del historial de aciertos)
            $t->string('outcome', 10);
            // Siempre 1 unidad
            $t->decimal('units', 4, 2)->default(1);
            // Cuota Bet365 del CSV y cuál se usó ('antes' o 'cierre'); sin cuota, las dos vacías y sin ganancia
            $t->decimal('odd', 8, 3)->nullable();
            $t->string('odd_moment', 10)->nullable();
            $t->decimal('profit', 8, 3)->nullable();
            $t->timestamps();
            $t->unique(['fixture_id', 'market', 'selection']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('practica_automatica');

        // Sin la marca, las de cierre de las ligas con las dos se pierden (se recuperan con csv:importar)
        DB::table('odds_reference as c')->where('c.moment', 'cierre')
            ->whereExists(fn ($q) => $q->from('odds_reference as a')->where('a.moment', 'antes')->whereColumn('a.fixture_id', 'c.fixture_id')
                ->whereColumn('a.bookmaker', 'c.bookmaker')->whereColumn('a.market', 'c.market')->whereColumn('a.selection', 'c.selection'))
            ->delete();

        Schema::table('odds_reference', function (Blueprint $t) {
            $t->dropUnique(['fixture_id', 'bookmaker', 'market', 'selection', 'moment']);
            $t->unique(['fixture_id', 'bookmaker', 'market', 'selection']);
            $t->dropColumn('moment');
        });
    }
};
