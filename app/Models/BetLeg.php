<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Una pata de una apuesta: un partido con una o más condiciones (Crear apuesta de Bet365) y su cuota.
// La cuota solo sirve para medir la ganancia.
class BetLeg extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'odd' => 'float',
            'settled_odd' => 'float',
            'manual' => 'boolean',
        ];
    }

    // Cuota con la que se paga: la recalculada por Bet365 si una condición se anuló, si no la anotada
    public function cuotaPagada(): float
    {
        return $this->settled_odd ?? $this->odd;
    }

    public function bet(): BelongsTo
    {
        return $this->belongsTo(Bet::class);
    }

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }

    public function conditions(): HasMany
    {
        return $this->hasMany(BetSelection::class)->orderBy('id');
    }
}
