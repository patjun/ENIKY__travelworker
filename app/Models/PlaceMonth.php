<?php

namespace App\Models;

use App\Enums\Crowds;
use App\Enums\TrafficLight;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Editorial rating of one month of a place: weather, swimming and crowds.
 */
class PlaceMonth extends Model
{
    protected $fillable = [
        'month',
        'rating_weather',
        'rating_swim',
        'crowds',
    ];

    protected function casts(): array
    {
        return [
            'month' => 'integer',
            'rating_weather' => TrafficLight::class,
            'rating_swim' => TrafficLight::class,
            'crowds' => Crowds::class,
        ];
    }

    /**
     * Weather, swimming and crowds are all set.
     */
    public function isRated(): bool
    {
        return $this->rating_weather !== null && $this->rating_swim !== null && $this->crowds !== null;
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }
}
