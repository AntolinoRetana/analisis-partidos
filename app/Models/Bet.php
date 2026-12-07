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

    // Dentro del sistema: todas sus condiciones tienen pronóstico de nivel Media o más (las líneas libres no tienen nivel)
    public function dentroDelSistema(): bool
    {
        return $this->selections->every(fn (BetSelection $s) => $s->prediction_id !== null && in_array($s->confidence, ['media', 'media_alta', 'alta'], true));
    }

    // Fold = más de una pata (un partido por pata)
    public function esFold(): bool
    {
        return $this->legs()->count() > 1;
    }

    // Alguna pata con más de una condición (Crear apuesta)
    public function esCrearApuesta(): bool
    {
        return $this->legs->contains(fn (BetLeg $l) => $l->conditions->count() > 1);
    }

    // Alguna condición con línea libre (sin nivel)
    public function conLineasLibres(): bool
    {
        return $this->selections->contains('free_line', true);
    }

    // Sencilla = 1 pata de 1 condición
    public function esSencilla(): bool
    {
        return $this->selections->count() === 1;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Todas las condiciones de todas las patas
    public function selections(): HasMany
    {
        return $this->hasMany(BetSelection::class)->orderBy('id');
    }

    public function legs(): HasMany
    {
        return $this->hasMany(BetLeg::class)->orderBy('id');
    }
}
