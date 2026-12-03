<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Lo normal en la liga para cada opción (cuántas veces pasa en un partido cualquiera)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prediction_markets', function (Blueprint $t) {
            // Vacío si no se puede calcular (goleador, pocos partidos con el dato)
            $t->decimal('usual', 6, 5)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('prediction_markets', function (Blueprint $t) {
            $t->dropColumn('usual');
        });
    }
};
