<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Daily values of a place in its local time zone.
 */
class ClimateDay extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'place_id',
        'date',
        'temp_max',
        'temp_min',
        'precip_mm',
        'sea_temp',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'temp_max' => 'float',
            'temp_min' => 'float',
            'precip_mm' => 'float',
            'sea_temp' => 'float',
        ];
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }
}
