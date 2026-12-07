<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Jugador de la plantilla de un equipo: solo nombre, posición (POR, DEF, MED, DEL), número y equipo
class SquadPlayer extends Model
{
    public const POSICIONES = ['POR' => 'Porteros', 'DEF' => 'Defensas', 'MED' => 'Mediocampistas', 'DEL' => 'Delanteros'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['fetched_at' => 'datetime'];
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
