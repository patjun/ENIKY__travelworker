<?php

namespace App\Services;

use App\Enums\TravelSeason;
use App\Models\ClimateNormal;
use App\Models\Place;
use App\Models\PlaceEvent;
use App\Models\PlaceMonth;
use App\Services\Tours\TourHtmlRenderer;

/**
 * Builds the JSON for the WordPress plugin according to the data contract (spec "Datenvertrag", review R4 and R11).
 */
class PlacePayloadBuilder
{
    public const SCHEMA_VERSION = 1;

    public const SOURCE = 'Copernicus ERA5-Land hourly time-series (reanalysis-era5-land-timeseries) für Luft und Niederschlag, ERA5 hourly time-series (reanalysis-era5-single-levels-timeseries) für die Wassertemperatur';

    public const ATTRIBUTION = 'Enthält veränderte Informationen des Copernicus Climate Change Service. Weder die Europäische Kommission noch das ECMWF sind für die Nutzung dieser Informationen verantwortlich.';

    private const RAIN_DAY_THRESHOLD_MM = 1.0;

    private const NORMAL_FIELDS = ['month', 'year_from', 'year_to', 'temp_max', 'temp_min', 'precip_mm', 'rain_days', 'sea_temp', 'sunshine_h'];

    public function __construct(private TourHtmlRenderer $tourRenderer) {}

    /**
     * Payload for the WordPress site of one language; only the category slug differs between languages.
     *
     * @return array<string, mixed>
     */
    public function build(Place $place, string $language): array
    {
        $place->loadMissing(['months', 'events', 'climateNormals', 'tours.slots']);

        $payload = [
            'schema_version' => self::SCHEMA_VERSION,
            'place' => [
                'key' => $place->key,
                'name' => ['de' => $place->name_de, 'en' => $place->name_en],
                'timezone' => $place->timezone,
                'wp_category_slug' => $place->wpCategorySlug($language),
                'land' => ['lat' => $place->land_lat, 'lon' => $place->land_lon],
                'sea' => $place->sea_lat !== null && $place->sea_lon !== null
                    ? ['lat' => $place->sea_lat, 'lon' => $place->sea_lon]
                    : null,
            ],
        ];

        if ($place->climate_status->isPublishable()) {
            $payload['climate'] = $this->climate($place);
        }

        return $payload + [
            'months' => $place->months->filter(fn (PlaceMonth $month): bool => $month->isRated())->map(fn (PlaceMonth $month): array => [
                'month' => $month->month,
                'rating_weather' => $month->rating_weather->value,
                'rating_swim' => $month->rating_swim->value,
                'crowds' => $month->crowds->value,
            ])->values()->all(),
            'events' => $place->events->map(fn (PlaceEvent $event): array => [
                'date_start' => $event->date_start->toDateString(),
                'date_end' => $event->date_end->toDateString(),
                'title' => array_filter(['de' => $event->title_de, 'en' => $event->title_en], fn (?string $title): bool => filled($title)),
                'month' => $event->month(),
            ])->values()->all(),
            'providers' => [
                'stay22' => ['lat' => $place->land_lat, 'lon' => $place->land_lon],
            ],
            'tours' => $this->tours($place, $language),
        ];
    }

    /**
     * Tour cards per season in the payload's language; null drops the block on that page (C6).
     *
     * @return array<string, ?string>
     */
    private function tours(Place $place, string $language): array
    {
        $tours = [];

        foreach (TravelSeason::cases() as $season) {
            $tours[$season->value] = $this->tourRenderer->render($place, $season, $language);
        }

        return $tours;
    }

    /**
     * @return array<string, mixed>
     */
    private function climate(Place $place): array
    {
        $periods = [ClimateNormal::PERIOD_REFERENCE => [], ClimateNormal::PERIOD_RECENT => []];

        foreach ($place->climateNormals->sortBy('month') as $normal) {
            $periods[$normal->period][] = $normal->only(self::NORMAL_FIELDS);
        }

        return [
            'source' => self::SOURCE,
            'attribution' => self::ATTRIBUTION,
            'rain_day_threshold_mm' => self::RAIN_DAY_THRESHOLD_MM,
            'computed_at' => $place->climate_computed_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            'periods' => $periods,
            'plausibility' => ['status' => $place->climate_status->value, 'notes' => $place->climate_notes ?? []],
        ];
    }
}
