<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Goles esperados
        Schema::table('fixture_stats', fn (Blueprint $t) => $t->decimal('xg', 5, 2)->nullable());

        // Id del partido en football-data.org
        Schema::table('fixtures', fn (Blueprint $t) => $t->unsignedInteger('fdo_id')->nullable()->unique());

        // Cómo se llama cada equipo en cada fuente
        Schema::create('team_aliases', function (Blueprint $t) {
            $t->id();
            $t->string('source', 20);
            $t->string('external_id', 150);
            $t->string('name');
            $t->foreignId('team_id')->constrained()->cascadeOnDelete();
            // 'auto' (emparejado), 'nuevo' (por revisar) o 'manual' (revisado)
            $t->string('status', 10);
            $t->timestamps();
            $t->unique(['source', 'external_id']);
        });

        Schema::create('scorers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('season_id')->constrained()->cascadeOnDelete();
            $t->foreignId('team_id')->constrained();
            $t->unsignedInteger('player_id');
            $t->string('player_name');
            $t->unsignedSmallInteger('goals');
            $t->unsignedSmallInteger('penalties')->nullable();
            $t->unsignedSmallInteger('played')->nullable();
            $t->dateTime('fetched_at');
            $t->timestamps();
            $t->unique(['season_id', 'player_id', 'team_id']);
        });

        Schema::create('injuries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $t->foreignId('team_id')->constrained();
            $t->unsignedInteger('player_id');
            $t->string('player_name');
            $t->string('type')->nullable();
            $t->string('reason')->nullable();
            $t->timestamps();
            $t->unique(['fixture_id', 'player_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('injuries');
        Schema::dropIfExists('scorers');
        Schema::dropIfExists('team_aliases');
        Schema::table('fixtures', fn (Blueprint $t) => $t->dropColumn('fdo_id'));
        Schema::table('fixture_stats', fn (Blueprint $t) => $t->dropColumn('xg'));
    }
};
