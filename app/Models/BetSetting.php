<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Ajustes de apuestas de un usuario desde una fecha (banca, porcentaje, límites, máximo del fold)
class BetSetting extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        // valid_from queda como texto 'AAAA-MM-DD' (hora de El Salvador): así se compara igual en PostgreSQL y SQLite
        return [
            'bankroll' => 'float',
            'real_bankroll' => 'float',
            'stake_percent' => 'float',
            'daily_limit' => 'float',
            'weekly_limit' => 'float',
            'fold_max' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
