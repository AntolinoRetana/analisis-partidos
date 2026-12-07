<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Una condición de una pata, con la copia del pronóstico al anotarla. Línea libre (Crear apuesta): sin nivel, con su
// esperado y su probabilidad de ese momento; se liquida con el número real (o el que corrigió el usuario).
class BetSelection extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'probability' => 'float',
            'usual' => 'float',
            'odd' => 'float',
            'manual' => 'boolean',
            'free_line' => 'boolean',
            'line' => 'float',
            'expected' => 'float',
            'actual' => 'integer',
            'actual_source' => 'integer',
            'corrected' => 'boolean',
        ];
    }

    public function bet(): BelongsTo
    {
        return $this->belongsTo(Bet::class);
    }

    public function leg(): BelongsTo
    {
        return $this->belongsTo(BetLeg::class, 'bet_leg_id');
    }

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }

    public function prediction(): BelongsTo
    {
        return $this->belongsTo(Prediction::class);
    }
}
