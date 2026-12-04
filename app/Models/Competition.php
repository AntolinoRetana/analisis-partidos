<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Competition extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'active' => 'boolean',
            'calibration' => 'boolean',
        ];
    }

    // Por id, por nombre o por "país nombre" (por ejemplo "Spain Super Cup")
    public static function buscar(string $texto): Collection
    {
        if (ctype_digit($texto)) {
            return self::whereKey((int) $texto)->get();
        }

        $texto = mb_strtolower($texto);

        return self::whereRaw('lower(name) = ?', [$texto])
            ->orWhereRaw("lower(country || ' ' || name) = ?", [$texto])
            ->get();
    }

    public function seasons(): HasMany
    {
        return $this->hasMany(Season::class);
    }
}
