<?php

namespace Tests\Feature;

use App\Jobs\CheckPlaceTours;
use App\Models\Place;
use App\Models\PlaceTour;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CheckToursCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    public function test_command_dispatches_one_job_per_place_with_tours_and_language(): void
    {
        $korfu = Place::factory()->create(['key' => 'korfu']);
        $kreta = Place::factory()->create(['key' => 'kreta']);
        Place::factory()->create(['key' => 'rhodos']);
        PlaceTour::factory()->for($korfu)->create();
        PlaceTour::factory()->for($kreta)->create();

        $this->artisan('tours:check')->assertSuccessful();

        Queue::assertPushed(CheckPlaceTours::class, 4);
        foreach ([$korfu, $kreta] as $place) {
            foreach (['de', 'en'] as $language) {
                Queue::assertPushed(CheckPlaceTours::class, fn (CheckPlaceTours $job): bool => $job->place->is($place) && $job->language === $language);
            }
        }
    }

    public function test_place_option_limits_the_check_to_one_place(): void
    {
        $korfu = Place::factory()->create(['key' => 'korfu']);
        $kreta = Place::factory()->create(['key' => 'kreta']);
        PlaceTour::factory()->for($korfu)->create();
        PlaceTour::factory()->for($kreta)->create();

        $this->artisan('tours:check', ['--place' => 'korfu'])->assertSuccessful();

        Queue::assertPushed(CheckPlaceTours::class, 2);
        Queue::assertNotPushed(CheckPlaceTours::class, fn (CheckPlaceTours $job): bool => $job->place->is($kreta));
    }

    public function test_unknown_place_or_place_without_tours_fails(): void
    {
        Place::factory()->create(['key' => 'rhodos']);

        $this->artisan('tours:check', ['--place' => 'rhodos'])->assertFailed();
        $this->artisan('tours:check', ['--place' => 'atlantis'])->assertFailed();

        Queue::assertNothingPushed();
    }

    public function test_without_any_tours_the_nightly_run_succeeds(): void
    {
        $this->artisan('tours:check')->assertSuccessful();

        Queue::assertNothingPushed();
    }

    public function test_check_is_scheduled_nightly_without_overlapping(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains((string) $event->command, 'tours:check'));

        $this->assertNotNull($event);
        $this->assertSame('30 4 * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }
}
