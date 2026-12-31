<?php

namespace App\Models;

use App\Enums\ClimateStatus;
use App\Enums\TravelSeason;
use App\Services\Tours\TourHtmlRenderer;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * A destination with its own travel season pages in WordPress, see docs/superpowers/specs/2026-12-09-reisezeit-design.md.
 */
class Place extends Model
{
    use HasFactory;

    protected $attributes = [
        'climate_status' => 'none',
    ];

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
        'wp_category_slug_en',
        'climate_status',
        'climate_notes',
        'climate_computed_at',
        'pushed_at_de',
        'push_hash_de',
        'pushed_at_en',
        'push_hash_en',
        'tour_alerts',
    ];

    /**
     * Every place starts with all twelve months, unrated.
     */
    protected static function booted(): void
    {
        static::created(function (Place $place): void {
            $place->months()->createMany(array_map(fn (int $month): array => ['month' => $month], range(1, 12)));
        });
    }

    protected function casts(): array
    {
        return [
            'land_lat' => 'float',
            'land_lon' => 'float',
            'sea_lat' => 'float',
            'sea_lon' => 'float',
            'viator_tags' => 'array',
            'gyg_radius_km' => 'integer',
            'climate_status' => ClimateStatus::class,
            'climate_notes' => 'array',
            'climate_computed_at' => 'datetime',
            'pushed_at_de' => 'datetime',
            'pushed_at_en' => 'datetime',
            'tour_alerts' => 'array',
        ];
    }

    /**
     * Slug of the place category on the WordPress site of the given language.
     */
    public function wpCategorySlug(string $language): ?string
    {
        return $language === 'en' ? $this->wp_category_slug_en : $this->wp_category_slug;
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

    public function climateImports(): HasMany
    {
        return $this->hasMany(ClimateImport::class);
    }

    public function climateDays(): HasMany
    {
        return $this->hasMany(ClimateDay::class);
    }

    public function climateNormals(): HasMany
    {
        return $this->hasMany(ClimateNormal::class);
    }

    public function tours(): HasMany
    {
        return $this->hasMany(PlaceTour::class)->orderBy('id');
    }

    /**
     * The tours shown on a season page, exactly as the tour renderer picks them.
     *
     * @return Collection<int, PlaceTour>
     */
    public function shownTours(TravelSeason $season, string $language): Collection
    {
        $this->loadMissing('tours.slots');

        return app(TourHtmlRenderer::class)->shownTours($this->tours, $season, $language);
    }
}
