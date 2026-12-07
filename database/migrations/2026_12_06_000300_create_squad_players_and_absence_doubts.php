<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Plantillas de los equipos (football-data.org, una vez por semana) y jugadores en duda.
// De cada jugador solo se guardan nombre, posición, número y equipo.
// Las dudas son solo visuales: van aparte de las bajas y el pronóstico nunca las lee.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('squad_players', function (Blueprint $t) {
            $t->id();
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('source_id')->unique();     // id del jugador en football-data.org (el mismo de scorers)
            $t->string('name');
            $t->string('position', 3)->nullable();           // POR, DEF, MED, DEL
            $t->unsignedSmallInteger('shirt_number')->nullable();
            $t->dateTime('fetched_at');
            $t->timestamps();
            $t->index('team_id');
        });

        Schema::create('absence_doubts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $t->foreignId('team_id')->constrained();
            $t->string('player_name');
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->timestamps();
            $t->unique(['fixture_id', 'team_id', 'player_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('absence_doubts');
        Schema::dropIfExists('squad_players');
    }
};
