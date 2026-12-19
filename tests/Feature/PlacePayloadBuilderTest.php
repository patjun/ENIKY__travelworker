<?php

namespace Tests\Feature;

use App\Enums\ClimateStatus;
use App\Enums\TravelSeason;
use App\Models\ClimateNormal;
use App\Models\Place;
use App\Models\PlaceTour;
use App\Services\PlacePayloadBuilder;
use App\Services\Tours\TourHtmlRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlacePayloadBuilderTest extends TestCase
{
    use RefreshDatabase;

    private function korfu(ClimateStatus $status = ClimateStatus::Ok, bool $withSea = true): Place
    {
        $place = Place::factory()->create([
            'key' => 'korfu',
            'name_de' => 'Korfu',
            'name_en' => 'Corfu',
            'timezone' => 'Europe/Athens',
            'land_lat' => 39.621735,
            'land_lon' => 19.918091,
            'sea_lat' => $withSea ? 39.6 : null,
            'sea_lon' => $withSea ? 19.95 : null,
            'viator_destination_id' => '1234',
            'viator_tags' => ['21972', 'abc'],
            'gyg_radius_km' => 20,
            'wp_category_slug' => 'korfu',
            'wp_category_slug_en' => 'corfu',
            'climate_status' => $status,
            'climate_notes' => [],
            'climate_computed_at' => '2027-01-10 08:00:00',
        ]);

        $place->months()->where('month', 10)->update(['rating_weather' => 'yellow', 'rating_swim' => 'yellow', 'crowds' => 'ruhig']);
        $place->events()->create(['date_start' => '2027-05-02', 'date_end' => '2027-05-02', 'title_de' => 'Orthodoxes Ostern', 'title_en' => null]);
        $place->climateNormals()->create([
            'period' => ClimateNormal::PERIOD_REFERENCE, 'month' => 1, 'year_from' => 1991, 'year_to' => 2020,
            'temp_max' => 11.7, 'temp_min' => 8.2, 'precip_mm' => 142.5, 'rain_days' => 13, 'sea_temp' => $withSea ? 15.9 : null, 'missing_years' => [],
        ]);
        $place->climateNormals()->create([
            'period' => ClimateNormal::PERIOD_RECENT, 'month' => 1, 'year_from' => 2022, 'year_to' => 2026,
            'temp_max' => 12.6, 'temp_min' => 9.0, 'precip_mm' => 184.2, 'rain_days' => 15, 'sea_temp' => $withSea ? 16.1 : null, 'missing_years' => [],
        ]);

        return $place;
    }

    public function test_payload_follows_the_data_contract(): void
    {
        $payload = app(PlacePayloadBuilder::class)->build($this->korfu(), 'de');

        $this->assertSame([
            'schema_version' => 1,
            'place' => [
                'key' => 'korfu',
                'name' => ['de' => 'Korfu', 'en' => 'Corfu'],
                'timezone' => 'Europe/Athens',
                'wp_category_slug' => 'korfu',
                'land' => ['lat' => 39.621735, 'lon' => 19.918091],
                'sea' => ['lat' => 39.6, 'lon' => 19.95],
            ],
            'climate' => [
                'source' => PlacePayloadBuilder::SOURCE,
                'attribution' => PlacePayloadBuilder::ATTRIBUTION,
                'rain_day_threshold_mm' => 1.0,
                'computed_at' => '2027-01-10T08:00:00Z',
                'periods' => [
                    '1991-2020' => [
                        ['month' => 1, 'year_from' => 1991, 'year_to' => 2020, 'temp_max' => 11.7, 'temp_min' => 8.2, 'precip_mm' => 142.5, 'rain_days' => 13, 'sea_temp' => 15.9, 'sunshine_h' => null],
                    ],
                    'recent' => [
                        ['month' => 1, 'year_from' => 2022, 'year_to' => 2026, 'temp_max' => 12.6, 'temp_min' => 9.0, 'precip_mm' => 184.2, 'rain_days' => 15, 'sea_temp' => 16.1, 'sunshine_h' => null],
                    ],
                ],
                'plausibility' => ['status' => 'ok', 'notes' => []],
            ],
            'months' => [
                ['month' => 10, 'rating_weather' => 'yellow', 'rating_swim' => 'yellow', 'crowds' => 'ruhig'],
            ],
            'events' => [
                ['date_start' => '2027-05-02', 'date_end' => '2027-05-02', 'title' => ['de' => 'Orthodoxes Ostern'], 'month' => 5],
            ],
            'providers' => [
                'stay22' => ['lat' => 39.621735, 'lon' => 19.918091],
            ],
            'tours' => [
                'overview' => null,
                'spring' => null,
                'summer' => null,
                'autumn' => null,
                'winter' => null,
            ],
        ], $payload);
    }

    public function test_climate_is_left_out_unless_ok_or_released(): void
    {
        $builder = app(PlacePayloadBuilder::class);

        $place = $this->korfu(ClimateStatus::Review);
        $this->assertArrayNotHasKey('climate', $builder->build($place, 'de'));

        $place->update(['climate_status' => ClimateStatus::None]);
        $this->assertArrayNotHasKey('climate', $builder->build($place, 'de'));

        $place->update(['climate_status' => ClimateStatus::Released]);
        $this->assertSame('released', $builder->build($place, 'de')['climate']['plausibility']['status']);
    }

    public function test_only_fully_rated_months_are_sent(): void
    {
        $place = $this->korfu();
        $place->months()->where('month', 11)->update(['rating_weather' => 'red', 'rating_swim' => null, 'crowds' => 'ruhig']);

        $months = app(PlacePayloadBuilder::class)->build($place->refresh(), 'de')['months'];

        $this->assertSame([10], array_column($months, 'month'));
    }

    public function test_place_without_sea_coordinate_has_null_sea_values(): void
    {
        $payload = app(PlacePayloadBuilder::class)->build($this->korfu(withSea: false), 'de');

        $this->assertNull($payload['place']['sea']);
        $this->assertNull($payload['climate']['periods']['recent'][0]['sea_temp']);
    }

    public function test_de_and_en_get_their_own_tour_html(): void
    {
        config(['services.tours.show_images' => false]);
        $place = $this->korfu();
        $content = fn (string $title): array => [
            'title' => $title, 'url' => 'https://www.viator.com/tours/Corfu/x/d958-1P1', 'rating' => null, 'review_count' => null,
            'price_from' => null, 'currency' => null, 'duration_from_minutes' => null, 'duration_to_minutes' => null, 'image_url' => null,
        ];
        PlaceTour::factory()->for($place)->on('summer')->create([
            'product_code' => '1P1', 'status_de' => 'unavailable', 'status_en' => 'active',
            'content' => ['de' => $content('Altstadt'), 'en' => $content('Old Town')],
        ]);
        PlaceTour::factory()->active()->for($place)->on('autumn')->create([
            'product_code' => '2P2',
            'content' => ['de' => $content('Bootstour'), 'en' => $content('Boat trip')],
        ]);
        $builder = app(PlacePayloadBuilder::class);
        $renderer = app(TourHtmlRenderer::class);

        $german = $builder->build($place->fresh(), 'de')['tours'];
        $english = $builder->build($place->fresh(), 'en')['tours'];

        $this->assertNull($german['summer']);
        $this->assertSame($renderer->render($place->fresh(), TravelSeason::Summer, 'en'), $english['summer']);
        $this->assertStringContainsString('Old Town', $english['summer']);
        $this->assertStringContainsString('Bootstour', $german['autumn']);
        $this->assertStringContainsString('Boat trip', $english['autumn']);
        $this->assertNull($german['overview']);
        $this->assertNull($english['winter']);
    }

    public function test_tours_and_their_slots_are_loaded_with_one_query_each(): void
    {
        $place = $this->korfu();
        foreach (['summer', 'autumn', 'winter'] as $season) {
            PlaceTour::factory()->active()->linkable()->for($place)->on($season)->on('overview', ['en'])->create();
        }
        $place = Place::query()->find($place->id);

        DB::enableQueryLog();
        app(PlacePayloadBuilder::class)->build($place, 'de');
        $tourQueries = array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'place_tours'));
        $slotQueries = array_filter(DB::getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'place_tour_slots'));

        $this->assertCount(1, $tourQueries);
        $this->assertCount(1, $slotQueries);
    }

    public function test_payload_carries_the_category_slug_of_the_target_language(): void
    {
        $place = $this->korfu();
        $builder = app(PlacePayloadBuilder::class);

        $this->assertSame('korfu', $builder->build($place, 'de')['place']['wp_category_slug']);
        $this->assertSame('corfu', $builder->build($place, 'en')['place']['wp_category_slug']);
    }
}
