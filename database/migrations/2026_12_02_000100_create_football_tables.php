<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('competitions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('api_football_id')->nullable()->unique();
            // Código en football-data.co.uk (por ejemplo, SP1 o E0)
            $table->string('csv_code', 10)->nullable()->unique();
            $table->string('name');
            $table->string('country')->nullable();
            // 'liga' o 'copa'
            $table->string('type', 20);
            $table->boolean('active')->default(false);
            $table->timestamps();
        });

        Schema::create('seasons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('competition_id')->constrained()->cascadeOnDelete();
            // Año en que empieza: 2026 es la 2026/27
            $table->unsignedSmallInteger('year');
            $table->date('starts_on')->nullable();
            $table->date('ends_on')->nullable();
            $table->boolean('current')->default(false);
            $table->timestamps();
            $table->unique(['competition_id', 'year']);
        });

        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('api_football_id')->nullable()->unique();
            $table->string('name');
            // Nombre del mismo equipo en los CSV
            $table->string('csv_name')->nullable()->index();
            $table->string('country')->nullable();
            $table->string('logo_url')->nullable();
            $table->timestamps();
        });

        Schema::create('fixtures', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('api_football_id')->nullable()->unique();
            $table->foreignId('season_id')->constrained()->cascadeOnDelete();
            $table->foreignId('home_team_id')->constrained('teams');
            $table->foreignId('away_team_id')->constrained('teams');
            // Siempre en UTC
            $table->dateTime('kickoff_at')->index();
            $table->string('status', 10)->default('NS');
            $table->string('round')->nullable();
            $table->string('referee')->nullable();
            // Goles a los 90 minutos, sin prórroga ni penales
            $table->unsignedTinyInteger('home_goals')->nullable();
            $table->unsignedTinyInteger('away_goals')->nullable();
            $table->unsignedTinyInteger('home_goals_ht')->nullable();
            $table->unsignedTinyInteger('away_goals_ht')->nullable();
            $table->timestamps();
            $table->index(['home_team_id', 'kickoff_at']);
            $table->index(['away_team_id', 'kickoff_at']);
        });

        Schema::create('fixture_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained();
            foreach (['shots', 'shots_on_target', 'corners', 'fouls', 'yellow_cards', 'red_cards'] as $columna) {
                $table->unsignedSmallInteger($columna)->nullable();
            }
            $table->timestamps();
            $table->unique(['fixture_id', 'team_id']);
        });

        Schema::create('standings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('season_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_id')->constrained();
            $table->string('group_name')->default('');
            $table->unsignedSmallInteger('rank');
            $table->smallInteger('points');
            foreach (['played', 'wins', 'draws', 'losses', 'goals_for', 'goals_against'] as $columna) {
                $table->unsignedSmallInteger($columna)->default(0);
            }
            $table->string('form', 20)->nullable();
            // Lo que se juega: Europa, descenso, etc.
            $table->string('description')->nullable();
            $table->dateTime('fetched_at');
            $table->timestamps();
            $table->unique(['season_id', 'team_id', 'group_name']);
        });

        Schema::create('api_usage', function (Blueprint $table) {
            $table->id();
            $table->string('api', 30);
            // Día en UTC, que es cuando se reinicia la cuota
            $table->date('date');
            $table->unsignedInteger('requests')->default(0);
            $table->timestamps();
            $table->unique(['api', 'date']);
        });

        // Solo para mostrar: el modelo nunca lee esta tabla
        Schema::create('odds_reference', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixture_id')->constrained()->cascadeOnDelete();
            $table->string('bookmaker', 30)->default('Bet365');
            $table->string('market', 40);
            $table->string('selection', 40);
            $table->decimal('odd', 8, 3);
            // 'api' o 'csv'
            $table->string('source', 10);
            $table->timestamps();
            $table->unique(['fixture_id', 'bookmaker', 'market', 'selection']);
        });
    }

    public function down(): void
    {
        foreach (['odds_reference', 'api_usage', 'standings', 'fixture_stats', 'fixtures', 'teams', 'seasons', 'competitions'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }
};
