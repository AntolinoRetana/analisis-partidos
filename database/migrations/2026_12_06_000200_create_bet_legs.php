<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Patas: cada apuesta tiene una o más patas (un partido cada una) y cada pata una o más condiciones.
// Las selecciones de antes pasan a ser su propia pata, con su cuota y su resultado: no se pierde nada.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bet_legs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('bet_id')->constrained()->cascadeOnDelete();
            $t->foreignId('fixture_id')->nullable()->constrained();
            $t->decimal('odd', 10, 3);                       // la cuota de la pata que anotó el usuario
            $t->decimal('settled_odd', 10, 3)->nullable();   // cuota recalculada por Bet365 (una condición anulada)
            $t->string('outcome', 10)->nullable();           // ganada | perdida | anulada (vacío: pendiente)
            $t->boolean('manual')->default(false);           // el resultado lo marcó el usuario
            $t->timestamps();
            $t->unique(['bet_id', 'fixture_id']);            // un boleto, siempre partidos distintos
        });

        Schema::table('bet_selections', function (Blueprint $t) {
            $t->foreignId('bet_leg_id')->nullable()->after('bet_id')->constrained()->cascadeOnDelete();
            $t->boolean('free_line')->default(false);        // línea libre (Crear apuesta), sin nivel
            $t->string('dato', 20)->nullable();              // goles, corners, tarjetas, remates, remates_a_puerta
            $t->string('side', 5)->nullable();               // mas | menos
            $t->decimal('line', 5, 1)->nullable();
            $t->double('expected')->nullable();              // total esperado al anotar
            $t->smallInteger('actual')->nullable();          // número con el que se liquidó (corregido, si se corrigió)
            $t->smallInteger('actual_source')->nullable();   // número que trajo la fuente
            $t->boolean('corrected')->default(false);        // el usuario corrigió el número (lo que dijo Bet365)
            $t->dropUnique(['bet_id', 'fixture_id']);        // ahora una pata puede tener varias condiciones
        });

        Schema::table('bet_selections', function (Blueprint $t) {
            $t->decimal('odd', 10, 3)->nullable()->change(); // la cuota va en la pata
        });

        // Cada selección vieja = una pata con su cuota, su resultado y si se marcó a mano
        DB::transaction(function () {
            foreach (DB::table('bet_selections')->orderBy('id')->get() as $s) {
                $pata = DB::table('bet_legs')->insertGetId([
                    'bet_id' => $s->bet_id,
                    'fixture_id' => $s->fixture_id,
                    'odd' => $s->odd,
                    'outcome' => $s->outcome,
                    'manual' => $s->manual,
                    'created_at' => $s->created_at,
                    'updated_at' => $s->updated_at,
                ]);
                DB::table('bet_selections')->where('id', $s->id)->update(['bet_leg_id' => $pata]);
            }
        });
    }

    public function down(): void
    {
        // Solo se puede volver si cada pata tiene una sola condición
        $varias = DB::table('bet_selections')->select('bet_leg_id')->groupBy('bet_leg_id')->havingRaw('count(*) > 1')->exists();
        if ($varias || DB::table('bet_selections')->whereNull('odd')->exists()) {
            throw new RuntimeException('Hay patas con varias condiciones: no se puede deshacer sin perder datos.');
        }

        Schema::table('bet_selections', function (Blueprint $t) {
            $t->dropConstrainedForeignId('bet_leg_id');
            $t->dropColumn(['free_line', 'dato', 'side', 'line', 'expected', 'actual', 'actual_source', 'corrected']);
            $t->unique(['bet_id', 'fixture_id']);
        });
        Schema::table('bet_selections', function (Blueprint $t) {
            $t->decimal('odd', 10, 3)->nullable(false)->change();
        });
        Schema::dropIfExists('bet_legs');
    }
};
