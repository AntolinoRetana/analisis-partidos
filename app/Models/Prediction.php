<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Prediction extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'data_until' => 'datetime',
            'expected_home' => 'float',
            'expected_away' => 'float',
            'missing' => 'array',
            'details' => 'array',
        ];
    }

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }

    public function markets(): HasMany
    {
        return $this->hasMany(PredictionMarket::class);
    }

    // Probabilidad de una opción, o null si no se calculó (por ejemplo, córners sin datos)
    public function probabilidad(string $mercado, string $opcion): ?float
    {
        $fila = $this->markets->first(fn (PredictionMarket $m) => $m->market === $mercado && $m->selection === $opcion);

        return $fila?->probability;
    }
}
