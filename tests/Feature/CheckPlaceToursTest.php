<?php

namespace Tests\Feature;

use App\Enums\TravelSeason;
use App\Jobs\CheckPlaceTours;
use App\Jobs\PushPlaceToWordPress;
use App\Models\Place;
use App\Models\PlaceTour;
use App\Models\User;
use App\Services\Tours\TourAlertService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use RuntimeException;
use Tests\TestCase;

class CheckPlaceToursTest extends TestCase
{
    use RefreshDatabase;

    private const VIATOR = 'https://api.sandbox.viator.com/partner';

    private const DATAFORSEO = 'https://api.dataforseo.test/v3/on_page/instant_pages';

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.viator.key' => 'viator-test-key',
            'services.viator.base_url' => self::VIATOR,
            'services.dataforseo.api_key' => 'login@example.test:dfs-secret',
            'services.dataforseo.base_url' => 'https://api.dataforseo.test',
        ]);

        Http::preventStrayRequests();
        Sleep::fake();
        Queue::fake([PushPlaceToWordPress::class]);
        $this->travelTo('2026-12-13 04:30:00');
        $this->editor = $this->createUserWithRole('editor');
    }

    public function test_replacement_moves_up_and_the_language_is_pushed(): void
    {
        $place = $this->korfu();
        $tours = collect(['T1', 'T2', 'T3', 'T4'])->map(fn (string $code, int $index): PlaceTour => $this->tour($place, $code, $index + 1, ['status_de' => 'active']));
        $this->fakeViator(unavailable: ['T1']);

        $this->runJob($place, 'de');

        $this->assertSame(['T2', 'T3', 'T4'], $place->fresh()->shownTours(TravelSeason::Summer, 'de')->pluck('product_code')->all());
        $this->assertSame(1, $tours[0]->fresh()->slotPosition(TravelSeason::Summer, 'de'));
        Queue::assertPushed(PushPlaceToWordPress::class, 1);
        Queue::assertPushed(PushPlaceToWordPress::class, fn (PushPlaceToWordPress $job): bool => $job->place->is($place)
            && $job->language === 'de'
            && $job->delay->equalTo(now()->addSeconds(30)));
    }

    public function test_a_failing_alert_update_still_dispatches_the_push_of_a_change(): void
    {
        $place = $this->korfu();
        collect(['T1', 'T2'])->each(fn (string $code, int $index): PlaceTour => $this->tour($place, $code, $index + 1, ['status_de' => 'active']));
        $this->fakeViator(unavailable: ['T1']);
        $this->mock(TourAlertService::class)->shouldReceive('update')->andThrow(new RuntimeException('alert failure'));

        try {
            $this->runJob($place, 'de');
            $this->fail('The alert failure should fail the job.');
        } catch (RuntimeException $exception) {
            $this->assertSame('alert failure', $exception->getMessage());
        }

        Queue::assertPushed(PushPlaceToWordPress::class, fn (PushPlaceToWordPress $job): bool => $job->place->is($place) && $job->language === 'de');
    }

    public function test_nothing_changed_dispatches_no_push(): void
    {
        $place = $this->korfu(['tour_alerts' => ['summer.de' => 'gap']]);
        $this->tour($place, 'T1', 1, ['status_de' => 'unavailable', 'unavailable_since_de' => '2026-12-01 04:30:00']);
        $this->fakeViator(unavailable: ['T1']);

        $this->runJob($place, 'de');

        Queue::assertNotPushed(PushPlaceToWordPress::class);
        $this->assertSame(0, $this->editor->notifications()->count());
    }

    public function test_a_failing_tour_does_not_stop_the_others(): void
    {
        Log::spy();
        $place = $this->korfu();
        $this->tour($place, 'BROKEN', 1);
        $second = $this->tour($place, 'T2', 2);
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'BROKEN')) {
                throw new RuntimeException('Unexpected answer');
            }

            return $this->viatorResponse($request, []);
        });

        $this->runJob($place, 'de');

        $this->assertSame('active', $second->fresh()->status_de->value);
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'BROKEN'));
    }

    public function test_manual_budget_checks_five_due_tours_oldest_first_with_pauses(): void
    {
        $place = $this->korfu();
        $attempts = [null, '2026-11-01', null, '2026-11-20', '2026-11-10', '2026-12-05', '2026-12-10'];
        $tours = collect($attempts)->map(fn (?string $attempt, int $index): PlaceTour => $this->manualTour($place, (string) (1000 + $index), $index + 1, $attempt));
        Http::fake([self::DATAFORSEO => Http::response(['status_code' => 50000, 'tasks' => []])]);

        $this->runJob($place, 'de');

        Http::assertSentCount(5);
        $checked = $tours->filter(fn (PlaceTour $tour): bool => $tour->fresh()->check_attempted_at_de?->equalTo(now()) ?? false);
        $this->assertSame(['1000', '1001', '1002', '1003', '1004'], $checked->pluck('product_code')->sort()->values()->all());
        $this->assertSame('2026-12-05', $tours[5]->fresh()->check_attempted_at_de->toDateString());
        Sleep::assertSequence(array_fill(0, 4, Sleep::for(2)->seconds()));
    }

    public function test_tours_without_a_slot_in_the_language_are_not_checked(): void
    {
        $place = $this->korfu();
        $this->tour($place, 'ONLYDE', 1, languages: ['de']);
        $english = $this->tour($place, 'BOTH', 2);
        PlaceTour::factory()->for($place)->create(['product_code' => 'NOWHERE']);
        $this->fakeViator();

        $this->runJob($place, 'en');

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'ONLYDE') || str_contains($request->url(), 'NOWHERE'));
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/products/BOTH'));
        $this->assertNotNull($english->fresh()->last_result_at_en);
    }

    public function test_the_nightly_check_never_changes_the_edited_descriptions(): void
    {
        $place = $this->korfu();
        $tour = $this->tour($place, 'T1', 1, ['description_de' => '<p>Eigener Text</p>']);
        $this->fakeViator();

        $this->runJob($place, 'de');

        $tour->refresh();
        $this->assertArrayHasKey('description', $tour->contentFor('de'));
        $this->assertSame('<p>Eigener Text</p>', $tour->description_de);
        $this->assertNull($tour->description_en);
    }

    public function test_the_manual_budget_goes_only_to_tours_with_a_slot_in_the_language(): void
    {
        $place = $this->korfu();
        $unplaced = $this->manualTour($place, '999', 0, null, languages: ['en']);
        $tours = collect(range(0, 4))->map(fn (int $index): PlaceTour => $this->manualTour($place, (string) (1000 + $index), $index + 1, '2026-11-0'.($index + 1)));
        Http::fake([self::DATAFORSEO => Http::response(['status_code' => 50000, 'tasks' => []])]);

        $this->runJob($place, 'de');

        Http::assertSentCount(5);
        $this->assertNull($unplaced->fresh()->check_attempted_at_de);
        $tours->each(fn (PlaceTour $tour) => $this->assertTrue($tour->fresh()->check_attempted_at_de->equalTo(now())));
    }

    public function test_alert_levels_count_only_the_tours_placed_on_the_page_in_the_language(): void
    {
        config(['services.viator.key' => '']);
        $place = $this->korfu();
        collect(range(1, 4))->each(fn (int $index): PlaceTour => $this->tour($place, "T{$index}", $index, [
            'status_de' => 'active',
            'status_en' => 'active',
        ], linkable: true, languages: $index === 4 ? ['de'] : ['de', 'en']));

        $this->runJob($place, 'de');
        $this->runJob($place, 'en');

        $this->assertSame(['summer.en' => 'no_spare'], $place->fresh()->tour_alerts);
    }

    public function test_manual_tours_without_url_in_the_language_are_not_counted(): void
    {
        $place = $this->korfu();
        $this->manualTour($place, '2000', 1, null, withEnglish: false);
        Http::fake([self::DATAFORSEO => Http::response(['status_code' => 50000, 'tasks' => []])]);

        $this->runJob($place, 'en');

        Http::assertNothingSent();
        Sleep::assertNeverSlept();
    }

    public function test_no_spare_and_gap_alerts_are_sent_once_per_level_change(): void
    {
        config(['services.viator.key' => '']);
        $place = $this->korfu();
        $tours = collect(range(1, 5))->map(fn (int $index): PlaceTour => $this->tour($place, "T{$index}", $index, [
            'status_de' => $index <= 3 ? 'active' : 'unavailable',
            'season' => 'autumn',
        ], linkable: true));

        $this->runJob($place, 'de');

        $this->assertSame(['autumn.de' => 'no_spare'], $place->fresh()->tour_alerts);
        $notification = $this->editor->notifications()->sole();
        $this->assertSame('Korfu · Herbst · DE: keine Ersatztour mehr', $notification->data['title']);
        $this->assertStringContainsString("places/{$place->id}/edit", $notification->data['actions'][0]['url']);

        $this->runJob($place, 'de');
        $this->assertSame(1, $this->editor->notifications()->count());

        $tours[2]->update(['status_de' => 'unavailable']);
        $this->runJob($place, 'de');

        $this->assertSame(['autumn.de' => 'gap'], $place->fresh()->tour_alerts);
        $this->assertSame(2, $this->editor->notifications()->count());
        $this->assertContains('Korfu · Herbst · DE: weniger als drei Touren', $this->editor->notifications()->get()->map(fn ($notification): string => $notification->data['title']));

        $tours->each(fn (PlaceTour $tour) => $tour->update(['status_de' => 'active']));
        $this->runJob($place, 'de');

        $this->assertSame([], $place->fresh()->tour_alerts);
        $this->assertSame(2, $this->editor->notifications()->count());
    }

    public function test_back_from_gap_to_no_spare_notifies_again(): void
    {
        config(['services.viator.key' => '']);
        $place = $this->korfu(['tour_alerts' => ['autumn.de' => 'gap']]);
        collect(range(1, 3))->each(fn (int $index): PlaceTour => $this->tour($place, "T{$index}", $index, ['status_de' => 'active', 'season' => 'autumn'], linkable: true));

        $this->runJob($place, 'de');

        $this->assertSame(['autumn.de' => 'no_spare'], $place->fresh()->tour_alerts);
        $this->assertSame(1, $this->editor->notifications()->count());
    }

    public function test_unknown_only_seasons_and_seasons_without_tours_are_ignored(): void
    {
        config(['services.viator.key' => '']);
        $place = $this->korfu();
        $this->tour($place, 'W1', 1, ['season' => 'winter']);
        $this->tour($place, 'W2', 2, ['season' => 'winter']);

        $this->runJob($place, 'de');

        $this->assertSame([], $place->fresh()->tour_alerts ?? []);
        $this->assertSame(0, $this->editor->notifications()->count());
    }

    public function test_alerts_are_kept_per_language(): void
    {
        config(['services.viator.key' => '']);
        $place = $this->korfu(['tour_alerts' => ['summer.de' => 'gap']]);
        collect(range(1, 4))->each(fn (int $index): PlaceTour => $this->tour($place, "T{$index}", $index, [
            'status_de' => 'unavailable',
            'status_en' => $index === 1 ? 'active' : 'unavailable',
        ]));

        $this->runJob($place, 'en');

        $this->assertSame(['summer.de' => 'gap', 'summer.en' => 'gap'], $place->fresh()->tour_alerts);
        $this->assertSame('Korfu · Sommer · EN: weniger als drei Touren', $this->editor->notifications()->sole()->data['title']);
    }

    public function test_blocked_gyg_checks_send_a_monthly_notice(): void
    {
        config(['services.dataforseo.api_key' => '']);
        $this->travelTo('2026-11-01 04:30:00');
        $place = $this->korfu();
        $this->manualTour($place, '3000', 1, null);
        $this->manualTour($place, '3001', 2, null);
        $this->travelTo('2026-12-13 04:30:00');
        PlaceTour::query()->update(['status_de' => 'unknown', 'check_attempted_at_de' => '2026-12-10 04:30:00', 'check_attempted_at_en' => '2026-12-11 04:30:00']);

        $this->runJob($place, 'de');

        $notification = $this->editor->notifications()->sole();
        $this->assertSame('Korfu: GYG-Links bitte von Hand prüfen', $notification->data['title']);
        $this->assertSame('2026-12-13', $place->fresh()->tour_alerts['gyg_manual_check']);

        $this->travelTo('2026-12-20 04:30:00');
        $this->runJob($place, 'en');
        $this->assertSame(1, $this->editor->notifications()->count());

        $this->travelTo('2027-01-14 04:30:00');
        $this->runJob($place, 'de');
        $this->assertSame(2, $this->editor->notifications()->count());
    }

    public function test_recent_definite_gyg_result_sends_no_notice(): void
    {
        config(['services.dataforseo.api_key' => '']);
        $this->travelTo('2026-11-01 04:30:00');
        $place = $this->korfu();
        $this->manualTour($place, '3000', 1, null);
        $this->manualTour($place, '3001', 2, null);
        $this->travelTo('2026-12-13 04:30:00');
        PlaceTour::query()->update(['status_de' => 'unknown', 'check_attempted_at_de' => '2026-12-10 04:30:00']);
        PlaceTour::query()->where('product_code', '3001')->update(['last_result_at_en' => '2026-12-01 04:30:00']);

        $this->runJob($place, 'de');

        $this->assertSame(0, $this->editor->notifications()->count());
        $this->assertArrayNotHasKey('gyg_manual_check', $place->fresh()->tour_alerts ?? []);
    }

    public function test_new_gyg_tours_send_no_notice_before_four_weeks(): void
    {
        config(['services.dataforseo.api_key' => '']);
        $this->travelTo('2026-12-01 04:30:00');
        $place = $this->korfu();
        $this->manualTour($place, '3000', 1, null);
        $this->travelTo('2026-12-13 04:30:00');
        PlaceTour::query()->update(['status_de' => 'unknown', 'check_attempted_at_de' => '2026-12-10 04:30:00']);

        $this->runJob($place, 'de');

        $this->assertSame(0, $this->editor->notifications()->count());
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function korfu(array $attributes = []): Place
    {
        return Place::factory()->create(['key' => 'korfu', 'name_de' => 'Korfu'] + $attributes);
    }

    private function runJob(Place $place, string $language): void
    {
        app()->call([new CheckPlaceTours($place->fresh(), $language), 'handle']);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $languages
     */
    private function tour(Place $place, string $code, int $position, array $attributes = [], bool $linkable = false, array $languages = ['de', 'en']): PlaceTour
    {
        $factory = $linkable ? PlaceTour::factory()->linkable() : PlaceTour::factory();
        $season = $attributes['season'] ?? 'summer';
        unset($attributes['season']);

        return $factory->for($place)->on($season, $languages, $position)->create(['product_code' => $code] + $attributes);
    }

    /**
     * @param  list<string>  $languages
     */
    private function manualTour(Place $place, string $code, int $position, ?string $attemptedAt, bool $withEnglish = true, array $languages = ['de', 'en']): PlaceTour
    {
        $content = ['de' => ['title' => "Tour {$code}", 'url' => "https://www.getyourguide.de/korfu-l1/tour-t{$code}/"]];

        if ($withEnglish) {
            $content['en'] = ['title' => "Tour {$code}", 'url' => "https://www.getyourguide.com/corfu-l1/tour-t{$code}/"];
        }

        return PlaceTour::factory()->manualGyg()->for($place)->on('summer', $languages, $position)->create([
            'product_code' => $code,
            'status_de' => 'active',
            'content' => $content,
            'check_attempted_at_de' => $attemptedAt === null ? null : Carbon::parse($attemptedAt),
        ]);
    }

    /**
     * @param  list<string>  $unavailable
     */
    private function fakeViator(array $unavailable = []): void
    {
        Http::fake(fn (Request $request) => $this->viatorResponse($request, $unavailable));
    }

    /**
     * @param  list<string>  $unavailable
     */
    private function viatorResponse(Request $request, array $unavailable): mixed
    {
        if (str_contains($request->url(), '/availability/schedules/')) {
            return Http::response($this->fixture('viator-schedule-active'));
        }

        foreach ($unavailable as $code) {
            if (str_contains($request->url(), "/products/{$code}")) {
                return Http::response($this->fixture('viator-product-unknown'), 404);
            }
        }

        return Http::response($this->fixture('viator-product-active-de'));
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(base_path("tests/fixtures/tours/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);
    }
}
