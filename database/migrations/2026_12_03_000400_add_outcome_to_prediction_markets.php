<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Historial de aciertos: cómo terminó cada opción del pronóstico fijo
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prediction_markets', function (Blueprint $t) {
            // 'acierto', 'fallo', 'anulada' (no se jugó) o 'sin_datos'. Vacío: pendiente.
            $t->string('outcome', 10)->nullable();
            $t->timestamp('settled_at')->nullable();
            $t->index('outcome');
        });
    }

    public function down(): void
    {
        Schema::table('prediction_markets', function (Blueprint $t) {
            $t->dropIndex(['outcome']);
            $t->dropColumn(['outcome', 'settled_at']);
        });
    }
};
