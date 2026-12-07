<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

class Fixture extends Model
{
    // Estados de la API para un partido que ya terminó
    public const TERMINADO = ['FT', 'AET', 'PEN', 'AWD', 'WO'];

    protected $guarded = ['id'];

    // Si cambia el inicio de un partido que ya tiene pronóstico, se anota (el historial solo cuenta lo guardado antes
    // del inicio: un inicio adelantado puede dejar un pronóstico "fuera de tiempo")
    protected static function booted(): void
    {
        static::updated(function (Fixture $f) {
            if (! $f->wasChanged('kickoff_at') || $f->getOriginal('kickoff_at') === null) {
                return;
            }

            $pronosticos = $f->predictions()->count();

            if ($pronosticos > 0) {
                DB::table('cambios_de_hora')->insert(['fixture_id' => $f->id, 'antes' => $f->getOriginal('kickoff_at'),
                    'despues' => $f->kickoff_at, 'estado' => $f->status, 'pronosticos' => $pronosticos, 'created_at' => now()]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'kickoff_at' => 'datetime',
            'absences_reviewed_at' => 'datetime',
        ];
    }

    // Ligas activas y todas las copas (las ligas extra solo dan datos al modelo cruzado)
    // "Final: 2-1" cuando ya terminó (marcador de los 90 minutos); null si no. $detalle: aclara prórroga, penales o mesa.
    public function textoFinal(bool $detalle = false): ?string
    {
        if (! in_array($this->status, self::TERMINADO, true) || $this->home_goals === null || $this->away_goals === null) {
            return null;
        }

        $nota = $detalle ? match ($this->status) {
            'AET' => ' a los 90 minutos (siguió en la prórroga)',
            'PEN' => ' a los 90 minutos (se definió en penales)',
            'AWD', 'WO' => ' (en la mesa)',
            default => '',
        } : '';

        return "Final: {$this->home_goals}-{$this->away_goals}{$nota}";
    }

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

    // Jugadores en duda: solo se muestran, el pronóstico no los lee
    public function absenceDoubts(): HasMany
    {
        return $this->hasMany(AbsenceDoubt::class);
    }

    // "Si jugaran como en sus ligas" (copas; solo presentación)
    public function referenciaLigas(): HasOne
    {
        return $this->hasOne(ReferenciaLigas::class);
    }

    public function stats(): HasMany
    {
        return $this->hasMany(FixtureStat::class);
    }
}
