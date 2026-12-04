<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// "Activa" (se pronostica y se muestra) y "de calibración" (sus partidos ajustan los parámetros) dejan de ser lo mismo.
// Cierre de la Fase 4: solo LaLiga y Premier son de calibración; Serie A, Bundesliga y Ligue 1 pasan a activas.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('competitions', function (Blueprint $table) {
            $table->boolean('calibration')->default(false)->after('active');
        });

        // Por código del CSV: el nombre solo no basta (hay dos "Serie A" y dos "Bundesliga")
        DB::table('competitions')->where('type', 'liga')->whereIn('csv_code', ['SP1', 'E0'])->update(['calibration' => true]);
        DB::table('competitions')->where('type', 'liga')->whereIn('csv_code', ['I1', 'D1', 'F1'])->update(['active' => true]);
    }

    public function down(): void
    {
        DB::table('competitions')->where('type', 'liga')->whereIn('csv_code', ['I1', 'D1', 'F1'])->update(['active' => false]);

        Schema::table('competitions', function (Blueprint $table) {
            $table->dropColumn('calibration');
        });
    }
};
