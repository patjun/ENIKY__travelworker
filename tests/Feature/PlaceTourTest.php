<?php

namespace Tests\Feature;

use App\Enums\TourEntry;
use App\Enums\TourProvider;
use App\Enums\TourStatus;
use App\Enums\TravelSeason;
use App\Models\Place;
use App\Models\PlaceTour;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlaceTourTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_tour_casts_its_columns(): void
    {
        $tour = PlaceTour::factory()->create([
            'season' => 'summer',
            'provider' => 'viator',
            'entry' => 'api',
            'status_de' => 'active',
            'content' => ['de' => ['title' => 'Bootstour'], 'en' => ['title' => 'Boat tour']],
            'checked_at_de' => '2026-12-13 03:00:00',
        ])->fresh();

        $this->assertSame(TravelSeason::Summer, $tour->season);
        $this->assertSame(TourProvider::Viator, $tour->provider);
        $this->assertSame(TourEntry::Api, $tour->entry);
        $this->assertSame(TourStatus::Active, $tour->status_de);
        $this->assertSame(TourStatus::Unknown, $tour->status_en);
        $this->assertSame(0, $tour->missed_checks_de);
        $this->assertSame('2026-12-13 03:00:00', $tour->checked_at_de->format('Y-m-d H:i:s'));
        $this->assertNull($tour->checked_at_en);
        $this->assertSame(['title' => 'Bootstour'], $tour->contentFor('de'));
        $this->assertSame(['title' => 'Boat tour'], $tour->contentFor('en'));
    }

    public function test_content_for_a_language_without_content_is_empty(): void
    {
        $tour = PlaceTour::factory()->create(['content' => ['de' => ['title' => 'Bootstour']]]);

        $this->assertSame([], $tour->contentFor('en'));
    }

    public function test_status_and_dates_are_read_per_language(): void
    {
        $tour = PlaceTour::factory()->create([
            'status_de' => 'unavailable',
            'status_en' => 'active',
            'unavailable_since_de' => '2026-12-01 03:00:00',
        ])->fresh();

        $this->assertSame(TourStatus::Unavailable, $tour->statusFor('de'));
        $this->assertSame(TourStatus::Active, $tour->statusFor('en'));
        $this->assertSame('2026-12-01', $tour->unavailableSinceFor('de')?->format('Y-m-d'));
        $this->assertNull($tour->unavailableSinceFor('en'));
    }

    public function test_the_same_product_cannot_be_chosen_twice_for_a_season(): void
    {
        $tour = PlaceTour::factory()->create(['season' => 'spring', 'provider' => 'gyg', 'product_code' => '1284996']);

        $this->expectException(QueryException::class);

        PlaceTour::factory()->create([
            'place_id' => $tour->place_id,
            'season' => 'spring',
            'provider' => 'gyg',
            'product_code' => '1284996',
        ]);
    }

    public function test_the_same_product_may_appear_in_another_season(): void
    {
        $tour = PlaceTour::factory()->create(['season' => 'spring', 'product_code' => '245539P11']);

        PlaceTour::factory()->create(['place_id' => $tour->place_id, 'season' => 'summer', 'product_code' => '245539P11']);

        $this->assertSame(2, PlaceTour::query()->count());
    }

    public function test_tours_are_deleted_with_their_place(): void
    {
        $tour = PlaceTour::factory()->create();

        $tour->place->delete();

        $this->assertSame(0, PlaceTour::query()->count());
    }

    public function test_a_place_lists_its_tours_by_position(): void
    {
        $place = Place::factory()->create();
        PlaceTour::factory()->for($place)->create(['position' => 2, 'product_code' => 'B']);
        PlaceTour::factory()->for($place)->create(['position' => 1, 'product_code' => 'A']);

        $this->assertSame(['A', 'B'], $place->tours->pluck('product_code')->all());
    }

    public function test_shown_tours_are_the_first_three_active_in_the_language_of_the_season(): void
    {
        $place = Place::factory()->create();
        $make = fn (string $code, int $position, string $statusDe, string $statusEn = 'active', string $season = 'autumn') => PlaceTour::factory()->linkable()->for($place)->create([
            'product_code' => $code,
            'position' => $position,
            'season' => $season,
            'status_de' => $statusDe,
            'status_en' => $statusEn,
        ]);

        $make('E', 5, 'active');
        $make('A', 1, 'active');
        $make('B', 2, 'unavailable');
        $make('C', 3, 'unknown');
        $make('D', 4, 'active');
        $make('F', 6, 'active');
        $make('G', 7, 'active', 'active', 'winter');

        $this->assertSame(['A', 'D', 'E'], $place->shownTours(TravelSeason::Autumn, 'de')->pluck('product_code')->all());
        $this->assertSame(['A', 'B', 'C'], $place->shownTours(TravelSeason::Autumn, 'en')->pluck('product_code')->all());
        $this->assertSame(['G'], $place->shownTours(TravelSeason::Winter, 'de')->pluck('product_code')->all());
        $this->assertSame([], $place->shownTours(TravelSeason::Spring, 'de')->all());
    }

    public function test_is_shown_tells_whether_a_tour_is_among_the_shown_ones(): void
    {
        $place = Place::factory()->create();
        $tours = collect(range(1, 4))->map(fn (int $position) => PlaceTour::factory()->linkable()->for($place)->create([
            'season' => 'spring',
            'position' => $position,
            'status_de' => 'active',
        ]));

        $this->assertTrue($tours[2]->isShown('de'));
        $this->assertFalse($tours[3]->isShown('de'));
        $this->assertFalse($tours[0]->isShown('en'));
    }

    public function test_a_place_keeps_its_tour_alerts(): void
    {
        $place = Place::factory()->create(['tour_alerts' => ['autumn.de' => 'no_spare']])->fresh();

        $this->assertSame(['autumn.de' => 'no_spare'], $place->tour_alerts);
    }

    public function test_the_travel_season_lists_the_five_pages_in_page_order(): void
    {
        $this->assertSame(['overview', 'spring', 'summer', 'autumn', 'winter'], TravelSeason::values());
    }
}
