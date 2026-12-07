<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Jugador en duda: solo se muestra (chip ámbar). No entra al cálculo ni cambia el pronóstico.
class AbsenceDoubt extends Model
{
    protected $guarded = ['id'];

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }

    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }
}
