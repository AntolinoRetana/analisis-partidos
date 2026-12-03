<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Fixture extends Model
{
    // Estados de la API para un partido que ya terminó
    public const TERMINADO = ['FT', 'AET', 'PEN', 'AWD', 'WO'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'kickoff_at' => 'datetime',
            'absences_reviewed_at' => 'datetime',
        ];
    }

    // Ligas activas y todas las copas (las ligas extra solo dan datos al modelo cruzado)
    public function scopeDeCompeticionesSeguidas(Builder $q): void
    {
        $q->whereHas('season.competition', fn ($c) => $c->where('active', true)->orWhere('type', 'copa'));
    }

    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    public function homeTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'home_team_id');
    }

    public function awayTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'away_team_id');
    }

    public function predictions(): HasMany
    {
        return $this->hasMany(Prediction::class);
    }

    public function absences(): HasMany
    {
        return $this->hasMany(Absence::class);
    }

    public function stats(): HasMany
    {
        return $this->hasMany(FixtureStat::class);
    }
}
