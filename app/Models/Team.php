<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class Team extends Model
{
    protected $guarded = ['id'];

    // Equipos con ese id o ese nombre (el de la base o el del CSV), sin importar mayúsculas
    public static function porNombre(string $nombre): Collection
    {
        if (ctype_digit($nombre)) {
            return self::whereKey((int) $nombre)->get();
        }

        return self::whereRaw('lower(name) = ?', [mb_strtolower($nombre)])
            ->orWhereRaw('lower(csv_name) = ?', [mb_strtolower($nombre)])
            ->get();
    }
}
