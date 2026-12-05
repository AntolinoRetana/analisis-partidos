<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Lo que esperaba el modelo en un partido pasado sin pronóstico guardado (solo para "Cómo llegan")
class EsperadoPasado extends Model
{
    public $timestamps = false;

    protected $table = 'esperados_pasados';

    protected $guarded = ['id'];

    protected $casts = ['datos_hasta' => 'datetime', 'calculado_en' => 'datetime'];
}
