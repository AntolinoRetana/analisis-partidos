<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// "Si jugaran como en sus ligas" de un partido de copa: solo para ver (no es pronóstico)
class ReferenciaLigas extends Model
{
    protected $table = 'referencia_ligas';

    protected $guarded = ['id'];

    protected $casts = ['datos_hasta' => 'datetime', 'calculado_en' => 'datetime'];

    // Total esperado del partido para un dato, o null si falta un lado
    public function total(string $dato): ?float
    {
        $l = $this->{"{$dato}_local"};
        $v = $this->{"{$dato}_visita"};

        return $l === null || $v === null ? null : round($l + $v, 1);
    }

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }
}
