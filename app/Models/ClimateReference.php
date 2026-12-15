<?php

namespace App\Models;

use App\Enums\ClimateMetric;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Known monthly value for 1991–2020 that the computed climate normals are checked against.
 */
class ClimateReference extends Model
{
    protected $fillable = [
        'month',
        'metric',
        'value',
        'source',
    ];

    protected function casts(): array
    {
        return [
            'month' => 'integer',
            'metric' => ClimateMetric::class,
            'value' => 'float',
        ];
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }
}
