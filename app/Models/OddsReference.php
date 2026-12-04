<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OddsReference extends Model
{
    protected $table = 'odds_reference';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'odd' => 'decimal:3',
        ];
    }

    // Condición SQL para leer una sola cuota por partido y mercado: la de antes del partido; si no está, la de cierre.
    // $t es el nombre (o alias) de esta tabla en la consulta.
    public static function preferida(string $t = 'odds_reference'): string
    {
        return "({$t}.moment = 'antes' OR NOT EXISTS (SELECT 1 FROM odds_reference a WHERE a.fixture_id = {$t}.fixture_id
            AND a.bookmaker = {$t}.bookmaker AND a.market = {$t}.market AND a.moment = 'antes'))";
    }

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }
}
