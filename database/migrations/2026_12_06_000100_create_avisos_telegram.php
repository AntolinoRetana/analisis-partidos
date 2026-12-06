<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Avisos ya enviados por Telegram: nada se manda dos veces (tipo + clave únicos)
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('avisos_telegram', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 30);     // dia | resultado | fallo_copia | copia_vieja | fallo_tarea
            $t->string('clave', 120);   // el día, la apuesta o la tarea y el día
            $t->timestamp('enviado_at');
            $t->unique(['tipo', 'clave']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('avisos_telegram');
    }
};
