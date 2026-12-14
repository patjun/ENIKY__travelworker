<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Monthly climate values of a place for one period: 1991-2020 or recent.
 */
class ClimateNormal extends Model
{
    public const PERIOD_REFERENCE = '1991-2020';

    public const PERIOD_RECENT = 'recent';

    protected $fillable = [
        'place_id',
        'period',
        'month',
        'year_from',
        'year_to',
        'temp_max',
        'temp_min',
        'precip_mm',
        'rain_days',
        'sea_temp',
        'sunshine_h',
        'missing_years',
    ];

    protected function casts(): array
    {
        return [
            'month' => 'integer',
            'year_from' => 'integer',
            'year_to' => 'integer',
            'temp_max' => 'float',
            'temp_min' => 'float',
            'precip_mm' => 'float',
            'rain_days' => 'integer',
            'sea_temp' => 'float',
            'sunshine_h' => 'float',
            'missing_years' => 'array',
        ];
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }
}
