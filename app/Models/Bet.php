<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Apuesta de un usuario: de práctica o registro de una real. Su cuota solo sirve para medir la ganancia.
class Bet extends Model
{
    public const PRACTICA = 'practica';

    public const REAL = 'real';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'units' => 'float',
            'unit_value' => 'float',
            'stake' => 'float',
            'odd' => 'float',
            'profit' => 'float',
            'warnings' => 'array',
            'placed_at' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }

    // Cada usuario ve solo sus apuestas
    public function scopeDe(Builder $q, User $usuario): void
    {
        $q->where('user_id', $usuario->id);
    }

    // Dentro del sistema: todas sus selecciones tienen pronóstico de nivel Media o más
    public function dentroDelSistema(): bool
    {
        return $this->selections->every(fn (BetSelection $s) => $s->prediction_id !== null && in_array($s->confidence, ['media', 'media_alta', 'alta'], true));
    }

    public function esFold(): bool
    {
        return $this->selections()->count() > 1;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function selections(): HasMany
    {
        return $this->hasMany(BetSelection::class);
    }
}
