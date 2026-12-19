<?php

namespace Tests\Feature;

use App\Enums\TourEntry;
use App\Enums\TourProvider;
use App\Enums\TourStatus;
use App\Enums\TravelSeason;
use App\Models\Place;
use App\Models\PlaceTour;
use App\Models\PlaceTourSlot;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlaceTourTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_tour_casts_its_columns(): void
    {
        $tour = PlaceTour::factory()->create([
            'provider' => 'viator',
            'entry' => 'api',
            'status_de' => 'active',
            'content' => ['de' => ['title' => 'Bootstour'], 'en' => ['title' => 'Boat tour']],
            'description_de' => '<p>Mit <strong>Badestopp</strong></p>',
            'checked_at_de' => '2026-12-13 03:00:00',
        ])->fresh();

        $this->assertSame(TourProvider::Viator, $tour->provider);
        $this->assertSame(TourEntry::Api, $tour->entry);
        $this->assertSame(TourStatus::Active, $tour->status_de);
        $this->assertSame(TourStatus::Unknown, $tour->status_en);
        $this->assertSame(0, $tour->missed_checks_de);
        $this->assertSame('2026-12-13 03:00:00', $tour->checked_at_de->format('Y-m-d H:i:s'));
        $this->assertNull($tour->checked_at_en);
        $this->assertSame(['title' => 'Bootstour'], $tour->contentFor('de'));
        $this->assertSame(['title' => 'Boat tour'], $tour->contentFor('en'));
        $this->assertSame('<p>Mit <strong>Badestopp</strong></p>', $tour->descriptionFor('de'));
        $this->assertNull($tour->descriptionFor('en'));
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

    public function test_the_same_product_cannot_be_added_twice_to_a_place(): void
    {
        $tour = PlaceTour::factory()->create(['provider' => 'gyg', 'product_code' => '1284996']);

        $this->expectException(QueryException::class);

        PlaceTour::factory()->create([
            'place_id' => $tour->place_id,
            'provider' => 'gyg',
            'product_code' => '1284996',
        ]);
    }

    public function test_the_same_product_may_belong_to_another_place_or_provider(): void
    {
        $tour = PlaceTour::factory()->create(['product_code' => '245539P11']);

        PlaceTour::factory()->create(['product_code' => '245539P11']);
        PlaceTour::factory()->create(['place_id' => $tour->place_id, 'provider' => 'gyg', 'product_code' => '245539P11']);

        $this->assertSame(3, PlaceTour::query()->count());
    }

    public function test_one_tour_is_placed_on_several_pages_and_languages(): void
    {
        $tour = PlaceTour::factory()->on('spring', ['de'])->on('summer')->create();

        $this->assertSame(
            ['spring.de', 'summer.de', 'summer.en'],
            $tour->slots()->get()->map(fn (PlaceTourSlot $slot): string => "{$slot->season->value}.{$slot->language}")->sort()->values()->all(),
        );
        $this->assertTrue($tour->isOn(TravelSeason::Spring, 'de'));
        $this->assertFalse($tour->isOn(TravelSeason::Spring, 'en'));
    }

    public function test_placing_appends_the_tour_at_the_end_of_the_page_in_that_language(): void
    {
        $place = Place::factory()->create();
        PlaceTour::factory()->for($place)->on('summer', ['de'], position: 4)->on('summer', ['en'], position: 9)->create();
        PlaceTour::factory()->on('summer', ['de'], position: 20)->create();
        $tour = PlaceTour::factory()->for($place)->create();

        $slot = $tour->placeOn(TravelSeason::Summer, 'de');

        $this->assertSame(5, $slot->position);
        $this->assertTrue($slot->wasRecentlyCreated);
        $this->assertSame(1, $tour->placeOn(TravelSeason::Autumn, 'en')->position);
    }

    public function test_placing_twice_keeps_the_existing_slot_and_position(): void
    {
        $tour = PlaceTour::factory()->on('summer', ['de'], position: 2)->create();

        $slot = $tour->placeOn(TravelSeason::Summer, 'de');

        $this->assertSame(2, $slot->position);
        $this->assertFalse($slot->wasRecentlyCreated);
        $this->assertSame(1, $tour->slots()->count());
    }

    public function test_removing_deletes_only_the_slot_of_that_page_and_language(): void
    {
        $tour = PlaceTour::factory()->on('summer')->create();

        $tour->removeFrom(TravelSeason::Summer, 'en');

        $this->assertModelExists($tour);
        $this->assertSame(['de'], $tour->slots()->pluck('language')->all());
    }

    public function test_slots_are_deleted_with_their_tour(): void
    {
        $tour = PlaceTour::factory()->on('summer')->create();

        $tour->delete();

        $this->assertSame(0, PlaceTourSlot::query()->count());
    }

    public function test_tours_are_deleted_with_their_place(): void
    {
        $tour = PlaceTour::factory()->create();

        $tour->place->delete();

        $this->assertSame(0, PlaceTour::query()->count());
    }

    public function test_a_place_lists_its_tours_by_id(): void
    {
        $place = Place::factory()->create();
        $first = PlaceTour::factory()->for($place)->on('summer', position: 2)->create(['product_code' => 'B']);
        PlaceTour::factory()->for($place)->on('summer', position: 1)->create(['product_code' => 'A']);

        $this->assertSame(['B', 'A'], $place->tours->pluck('product_code')->all());
        $this->assertSame($first->id, $place->tours->first()->id);
    }

    public function test_shown_tours_are_the_first_three_active_in_the_language_of_the_page(): void
    {
        $place = Place::factory()->create();
        $make = fn (string $code, int $position, string $statusDe, string $statusEn = 'active', string $season = 'autumn') => PlaceTour::factory()->linkable()->for($place)->on($season, position: $position)->create([
            'product_code' => $code,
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

    public function test_is_shown_tells_whether_a_tour_is_among_the_shown_ones_of_a_page(): void
    {
        $place = Place::factory()->create();
        $tours = collect(range(1, 4))->map(fn (int $position) => PlaceTour::factory()->linkable()->for($place)->on('spring', position: $position)->create([
            'status_de' => 'active',
        ]));

        $this->assertTrue($tours[2]->isShown(TravelSeason::Spring, 'de'));
        $this->assertFalse($tours[3]->isShown(TravelSeason::Spring, 'de'));
        $this->assertFalse($tours[0]->isShown(TravelSeason::Spring, 'en'));
        $this->assertFalse($tours[0]->isShown(TravelSeason::Summer, 'de'));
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
