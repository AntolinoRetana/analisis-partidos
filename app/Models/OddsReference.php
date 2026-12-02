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

    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }
}
