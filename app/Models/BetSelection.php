<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Una opción de una apuesta, con la copia del pronóstico al anotarla y la cuota que escribió el usuario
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
        ];
    }

    public function bet(): BelongsTo
    {
        return $this->belongsTo(Bet::class);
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
