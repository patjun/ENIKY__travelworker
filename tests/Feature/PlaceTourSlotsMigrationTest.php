<?php

namespace Tests\Feature;

use App\Models\Place;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Runs the data steps of the slot migration against temporary tables in the old shape. Temporary tables keep the
 * test transaction of RefreshDatabase intact on MySQL, which ordinary DDL would commit.
 */
class PlaceTourSlotsMigrationTest extends TestCase
{
    use RefreshDatabase;

    private const TOURS = 'legacy_place_tours';

    private const SLOTS = 'legacy_place_tour_slots';

    private Migration $migration;

    private int $placeId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migration = require database_path('migrations/2026_12_19_185156_move_place_tour_seasons_to_slots.php');
        $this->placeId = Place::factory()->create()->id;

        Schema::create(self::TOURS, function (Blueprint $table) {
            $table->temporary();
            $table->id();
            $table->unsignedBigInteger('place_id');
            $table->string('season', 16)->nullable();
            $table->string('provider', 16);
            $table->string('product_code', 64);
            $table->string('entry', 16)->default('api');
            $table->unsignedInteger('position')->nullable();
            $table->string('status_de', 16)->default('unknown');
            $table->string('status_en', 16)->default('unknown');
            $table->json('content')->nullable();
            $table->text('description_de')->nullable();
            $table->text('description_en')->nullable();
            $table->timestamp('checked_at_de')->nullable();
            $table->timestamp('checked_at_en')->nullable();
            $table->timestamps();
        });

        Schema::create(self::SLOTS, function (Blueprint $table) {
            $table->temporary();
            $table->id();
            $table->unsignedBigInteger('place_tour_id');
            $table->string('season', 16);
            $table->string('language', 2);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
            $table->unique(['place_tour_id', 'season', 'language']);
        });
    }

    public function test_duplicates_over_two_seasons_become_one_tour_with_four_slots(): void
    {
        $older = $this->legacyTour(['season' => 'spring', 'position' => 2, 'status_de' => 'unavailable', 'checked_at_de' => '2026-12-01 04:30:00']);
        $newer = $this->legacyTour(['season' => 'summer', 'position' => 5, 'status_de' => 'active', 'checked_at_en' => '2026-12-12 04:30:00']);

        $this->migration->mergeDuplicateTours(self::TOURS, self::SLOTS);

        $this->assertSame([$newer], DB::table(self::TOURS)->pluck('id')->all());
        $this->assertSame('active', DB::table(self::TOURS)->value('status_de'));
        $this->assertSame([
            "{$newer}|spring|de|2",
            "{$newer}|spring|en|2",
            "{$newer}|summer|de|5",
            "{$newer}|summer|en|5",
        ], $this->slots());
        $this->assertNull(DB::table(self::TOURS)->find($older));
    }

    public function test_a_single_tour_gets_one_slot_per_language(): void
    {
        $tour = $this->legacyTour(['season' => 'overview', 'position' => 3]);

        $this->migration->mergeDuplicateTours(self::TOURS, self::SLOTS);

        $this->assertSame(["{$tour}|overview|de|3", "{$tour}|overview|en|3"], $this->slots());
    }

    public function test_on_equal_check_times_the_smallest_id_wins(): void
    {
        $first = $this->legacyTour(['season' => 'spring']);
        $this->legacyTour(['season' => 'summer']);

        $this->migration->mergeDuplicateTours(self::TOURS, self::SLOTS);

        $this->assertSame([$first], DB::table(self::TOURS)->pluck('id')->all());
        $this->assertCount(4, $this->slots());
    }

    public function test_the_same_product_of_another_place_or_provider_is_not_merged(): void
    {
        $otherPlace = Place::factory()->create()->id;
        $this->legacyTour(['season' => 'spring']);
        $this->legacyTour(['season' => 'spring', 'place_id' => $otherPlace]);
        $this->legacyTour(['season' => 'spring', 'provider' => 'gyg']);

        $this->migration->mergeDuplicateTours(self::TOURS, self::SLOTS);

        $this->assertSame(3, DB::table(self::TOURS)->count());
        $this->assertCount(6, $this->slots());
    }

    public function test_discarded_differing_titles_of_manual_gyg_duplicates_are_logged(): void
    {
        Log::spy();
        $content = fn (string $title): string => json_encode(['de' => ['title' => $title, 'url' => 'https://www.getyourguide.de/x-t1/']]);
        $this->legacyTour(['season' => 'spring', 'provider' => 'gyg', 'entry' => 'manual', 'product_code' => '1', 'content' => $content('Bootstour'), 'checked_at_de' => '2026-12-12 04:30:00']);
        $this->legacyTour(['season' => 'summer', 'provider' => 'gyg', 'entry' => 'manual', 'product_code' => '1', 'content' => $content('Andere Bootstour')]);
        $this->legacyTour(['season' => 'autumn', 'provider' => 'gyg', 'entry' => 'manual', 'product_code' => '1', 'content' => $content('Bootstour')]);

        $this->migration->mergeDuplicateTours(self::TOURS, self::SLOTS);

        Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => ($context['discarded']['de']['title'] ?? null) === 'Andere Bootstour'
            && ($context['kept']['de']['title'] ?? null) === 'Bootstour');
    }

    public function test_rolling_back_writes_one_row_per_tour_and_season(): void
    {
        $tour = $this->legacyTour(['season' => null, 'position' => null, 'description_de' => '<p>weg</p>']);
        $withoutSlot = $this->legacyTour(['season' => null, 'position' => null, 'product_code' => 'NOSLOT']);
        $this->slot($tour, 'summer', 'de', 2);
        $this->slot($tour, 'summer', 'en', 7);
        $this->slot($tour, 'winter', 'en', 4);

        $this->migration->restoreSeasonRows(self::TOURS, self::SLOTS);

        $rows = DB::table(self::TOURS)->orderBy('season')->get()
            ->map(fn (object $row): string => "{$row->product_code}|{$row->season}|{$row->position}")
            ->sort()->values()->all();

        $this->assertSame(['NOSLOT|overview|0', 'P1|summer|2', 'P1|winter|4'], $rows);
        $this->assertSame('summer', DB::table(self::TOURS)->where('id', $tour)->value('season'));
        $this->assertSame('overview', DB::table(self::TOURS)->where('id', $withoutSlot)->value('season'));
    }

    public function test_the_migrated_schema_has_slots_and_no_season_on_tours(): void
    {
        $this->assertTrue(Schema::hasTable('place_tour_slots'));
        $this->assertTrue(Schema::hasColumns('place_tours', ['description_de', 'description_en']));
        $this->assertFalse(Schema::hasColumn('place_tours', 'season'));
        $this->assertFalse(Schema::hasColumn('place_tours', 'position'));
        $this->assertContains('place_tours_place_id_provider_product_code_unique', array_column(Schema::getIndexes('place_tours'), 'name'));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function legacyTour(array $attributes = []): int
    {
        return DB::table(self::TOURS)->insertGetId($attributes + [
            'place_id' => $this->placeId,
            'season' => 'summer',
            'provider' => 'viator',
            'product_code' => 'P1',
            'position' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function slot(int $tourId, string $season, string $language, int $position): void
    {
        DB::table(self::SLOTS)->insert(['place_tour_id' => $tourId, 'season' => $season, 'language' => $language, 'position' => $position]);
    }

    /**
     * @return list<string>
     */
    private function slots(): array
    {
        return DB::table(self::SLOTS)->get()
            ->map(fn (object $slot): string => "{$slot->place_tour_id}|{$slot->season}|{$slot->language}|{$slot->position}")
            ->sort()->values()->all();
    }
}
