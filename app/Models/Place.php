<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A destination with its own travel season pages in WordPress, see docs/superpowers/specs/2026-12-09-reisezeit-design.md.
 */
class Place extends Model
{
    use HasFactory;

    protected $fillable = [
        'key',
        'name_de',
        'name_en',
        'country_id',
        'timezone',
        'land_lat',
        'land_lon',
        'sea_lat',
        'sea_lon',
        'viator_destination_id',
        'viator_tags',
        'gyg_radius_km',
        'wp_category_slug',
    ];

    protected function casts(): array
    {
        return [
            'land_lat' => 'float',
            'land_lon' => 'float',
            'sea_lat' => 'float',
            'sea_lon' => 'float',
            'viator_tags' => 'array',
            'gyg_radius_km' => 'integer',
        ];
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    public function months(): HasMany
    {
        return $this->hasMany(PlaceMonth::class)->orderBy('month');
    }

    public function events(): HasMany
    {
        return $this->hasMany(PlaceEvent::class)->orderBy('date_start');
    }

    public function climateReferences(): HasMany
    {
        return $this->hasMany(ClimateReference::class);
    }
}
