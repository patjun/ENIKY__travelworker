<?php

namespace Tests\Feature;

use App\Enums\TourStatus;
use App\Models\PlaceTour;
use App\Services\Tours\TourCheckService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class TourCheckServiceTest extends TestCase
{
    use RefreshDatabase;

    private const VIATOR = 'https://api.sandbox.viator.com/partner';

    private const DATAFORSEO = 'https://api.dataforseo.test/v3/on_page/instant_pages';

    private const GYG_URL_DE = 'https://www.getyourguide.de/berlin-l17/berlin-bootstour-spreefahrt-mit-ausblicken-auf-sehenswurdigkeiten-t1284996/';

    private const GYG_URL_EN = 'https://www.getyourguide.com/berlin-l17/berlin-boat-tour-spree-river-cruise-with-sightseeing-views-t1284996/';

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
        $this->travelTo('2026-12-13 04:30:00');
    }

    public function test_active_api_tour_replaces_content_and_sets_status_and_date(): void
    {
        $this->fakeViator('viator-product-active-de');
        $tour = $this->viatorTour([
            'status_de' => 'unavailable',
            'unavailable_since_de' => '2026-12-01 04:30:00',
            'content' => ['de' => ['title' => 'Alt', 'old_key' => 'x'], 'en' => ['title' => 'Old']],
        ]);

        $changed = $this->service()->check($tour, 'de');

        $tour->refresh();
        $this->assertTrue($changed);
        $this->assertSame(TourStatus::Active, $tour->status_de);
        $this->assertSame('Korfu-Stadt: Dunkle Mythen und Legenden-Tour', $tour->contentFor('de')['title']);
        $this->assertArrayNotHasKey('old_key', $tour->contentFor('de'));
        $this->assertSame('2026-12-13 04:30:00', $tour->checked_at_de->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-13 04:30:00', $tour->last_result_at_de->format('Y-m-d H:i:s'));
        $this->assertNull($tour->unavailable_since_de);
        $this->assertSame(0, $tour->missed_checks_de);
    }

    public function test_same_active_result_again_is_no_change(): void
    {
        $this->fakeViator('viator-product-active-de');
        $tour = $this->viatorTour();
        $this->service()->check($tour, 'de');

        $this->travelTo('2026-12-14 04:30:00');

        $this->assertFalse($this->service()->check($tour->fresh(), 'de'));
        $this->assertSame('2026-12-14 04:30:00', $tour->fresh()->checked_at_de->format('Y-m-d H:i:s'));
    }

    public function test_each_check_stores_the_raw_viator_description_but_never_touches_the_edited_one(): void
    {
        $this->fakeViator('viator-product-active-de');
        $tour = $this->viatorTour(['description_de' => '<p>Eigener Text</p>', 'description_en' => null]);

        $this->service()->check($tour, 'de');

        $tour->refresh();
        $this->assertStringStartsWith("Tauchen Sie ein in die alten Mythen und faszinierenden lokalen Legenden Korfus.\n", $tour->contentFor('de')['description']);
        $this->assertSame('<p>Eigener Text</p>', $tour->description_de);
        $this->assertNull($tour->description_en);
    }

    public function test_a_changed_viator_description_alone_is_no_visible_change(): void
    {
        $this->fakeViator('viator-product-active-de');
        $tour = $this->viatorTour();
        $this->service()->check($tour, 'de');
        $tour->refresh();
        $tour->update(['content' => ['de' => ['description' => 'Alter Text'] + $tour->contentFor('de')]]);

        $this->assertFalse($this->service()->check($tour->fresh(), 'de'));
        $this->assertNotSame('Alter Text', $tour->fresh()->contentFor('de')['description']);
    }

    public function test_the_first_check_with_a_description_after_the_deploy_is_no_visible_change(): void
    {
        $this->fakeViator('viator-product-active-de');
        $tour = $this->viatorTour();
        $this->service()->check($tour, 'de');
        $content = $tour->fresh()->contentFor('de');
        unset($content['description']);
        $tour->update(['content' => ['de' => $content]]);

        $this->assertFalse($this->service()->check($tour->fresh(), 'de'));
        $this->assertArrayHasKey('description', $tour->fresh()->contentFor('de'));
    }

    public function test_german_result_does_not_touch_english_columns(): void
    {
        $this->fakeViator('viator-product-active-de');
        $tour = $this->viatorTour(['content' => ['en' => ['title' => 'Old']]]);

        $this->service()->check($tour, 'de');

        $tour->refresh();
        $this->assertSame(TourStatus::Unknown, $tour->status_en);
        $this->assertSame(['title' => 'Old'], $tour->contentFor('en'));
        $this->assertNull($tour->checked_at_en);
        $this->assertNull($tour->last_result_at_en);
    }

    public function test_not_found_api_tour_turns_unavailable_and_keeps_the_first_date(): void
    {
        Http::fake([self::VIATOR.'/products/*' => Http::response($this->fixture('viator-product-unknown'), 404)]);
        $tour = $this->viatorTour(['status_de' => 'active', 'content' => ['de' => ['title' => 'Bootstour']]]);

        $this->assertTrue($this->service()->check($tour, 'de'));

        $tour->refresh();
        $this->assertSame(TourStatus::Unavailable, $tour->status_de);
        $this->assertSame('2026-12-13 04:30:00', $tour->unavailable_since_de->format('Y-m-d H:i:s'));
        $this->assertSame(['title' => 'Bootstour'], $tour->contentFor('de'));

        $this->travelTo('2026-12-14 04:30:00');

        $this->assertFalse($this->service()->check($tour, 'de'));

        $tour->refresh();
        $this->assertSame('2026-12-13 04:30:00', $tour->unavailable_since_de->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-14 04:30:00', $tour->last_result_at_de->format('Y-m-d H:i:s'));
    }

    public function test_server_error_leaves_the_api_tour_unchanged(): void
    {
        Http::fake([self::VIATOR.'/products/*' => Http::response($this->fixture('viator-error-500'), 500)]);
        $tour = $this->viatorTour(['status_de' => 'active', 'content' => ['de' => ['title' => 'Bootstour']]]);
        $before = $tour->fresh()->getAttributes();

        $this->assertFalse($this->service()->check($tour, 'de'));

        $this->assertSame($before, $tour->fresh()->getAttributes());
    }

    public function test_timeout_leaves_the_api_tour_unchanged(): void
    {
        Http::fake(fn () => throw new ConnectionException('Operation timed out'));
        $tour = $this->viatorTour(['status_de' => 'active']);
        $before = $tour->fresh()->getAttributes();

        $this->assertFalse($this->service()->check($tour, 'de'));

        $this->assertSame($before, $tour->fresh()->getAttributes());
    }

    public function test_disabled_client_leaves_the_api_tour_unchanged_without_request(): void
    {
        config(['services.viator.key' => '']);
        $tour = $this->viatorTour(['status_de' => 'active']);
        $before = $tour->fresh()->getAttributes();

        $this->assertFalse($this->service()->check($tour, 'de'));

        $this->assertSame($before, $tour->fresh()->getAttributes());
        Http::assertNothingSent();
    }

    public function test_manual_tour_that_is_not_due_sends_no_request(): void
    {
        $tour = $this->manualTour(['status_de' => 'active', 'check_attempted_at_de' => '2026-12-10 04:30:00']);

        $this->assertFalse($this->service()->isDue($tour, 'de'));
        $this->assertFalse($this->service()->check($tour, 'de'));

        Http::assertNothingSent();
        $this->assertSame('2026-12-10 04:30:00', $tour->fresh()->check_attempted_at_de->format('Y-m-d H:i:s'));
    }

    public function test_forced_manual_check_runs_although_not_due(): void
    {
        $this->fakeDataForSeo('dataforseo-gyg-live-de');
        $tour = $this->manualTour(['check_attempted_at_de' => '2026-12-10 04:30:00']);

        $this->assertTrue($this->service()->check($tour, 'de', force: true));

        $this->assertSame(TourStatus::Active, $tour->fresh()->status_de);
    }

    public function test_due_manual_tour_active_keeps_the_hand_entered_content(): void
    {
        $this->fakeDataForSeo('dataforseo-gyg-live-de');
        $tour = $this->manualTour(['missed_checks_de' => 1, 'check_attempted_at_de' => '2026-12-05 04:30:00']);

        $this->assertTrue($this->service()->check($tour, 'de'));

        $tour->refresh();
        $this->assertSame(TourStatus::Active, $tour->status_de);
        $this->assertSame(0, $tour->missed_checks_de);
        $this->assertEquals(['title' => 'Bootstour', 'url' => self::GYG_URL_DE], $tour->contentFor('de'));
        $this->assertSame('2026-12-13 04:30:00', $tour->check_attempted_at_de->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-13 04:30:00', $tour->checked_at_de->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-13 04:30:00', $tour->last_result_at_de->format('Y-m-d H:i:s'));
        $this->assertNull($tour->unavailable_since_de);
    }

    public function test_one_miss_keeps_the_manual_tour_active_two_misses_make_it_unavailable(): void
    {
        $this->fakeDataForSeo('dataforseo-gyg-404', 200);
        $tour = $this->manualTour(['status_de' => 'active']);

        $this->assertFalse($this->service()->check($tour, 'de'));

        $tour->refresh();
        $this->assertSame(TourStatus::Active, $tour->status_de);
        $this->assertSame(1, $tour->missed_checks_de);
        $this->assertNull($tour->unavailable_since_de);
        $this->assertSame('2026-12-13 04:30:00', $tour->last_result_at_de->format('Y-m-d H:i:s'));

        $this->travelTo('2026-12-21 04:30:00');

        $this->assertTrue($this->service()->check($tour, 'de'));

        $tour->refresh();
        $this->assertSame(TourStatus::Unavailable, $tour->status_de);
        $this->assertSame(2, $tour->missed_checks_de);
        $this->assertSame('2026-12-21 04:30:00', $tour->unavailable_since_de->format('Y-m-d H:i:s'));
        $this->assertEquals(['title' => 'Bootstour', 'url' => self::GYG_URL_DE], $tour->contentFor('de'));
    }

    public function test_unknown_manual_result_only_sets_the_attempt_date(): void
    {
        Http::fake([self::DATAFORSEO => Http::response(['status_code' => 40000, 'tasks' => []])]);
        $tour = $this->manualTour(['status_de' => 'active', 'missed_checks_de' => 1]);

        $this->assertFalse($this->service()->check($tour, 'de'));

        $tour->refresh();
        $this->assertSame(TourStatus::Active, $tour->status_de);
        $this->assertSame(1, $tour->missed_checks_de);
        $this->assertNull($tour->checked_at_de);
        $this->assertNull($tour->last_result_at_de);
        $this->assertSame('2026-12-13 04:30:00', $tour->check_attempted_at_de->format('Y-m-d H:i:s'));
    }

    public function test_manual_tour_without_english_url_is_skipped_in_english(): void
    {
        $tour = $this->manualTour(['content' => ['de' => ['title' => 'Bootstour', 'url' => self::GYG_URL_DE]]]);

        $this->assertFalse($this->service()->isDue($tour, 'en'));
        $this->assertFalse($this->service()->check($tour, 'en', force: true));

        Http::assertNothingSent();
        $tour->refresh();
        $this->assertSame(TourStatus::Unknown, $tour->status_en);
        $this->assertNull($tour->check_attempted_at_en);
    }

    public function test_manual_tour_without_dataforseo_credentials_is_skipped(): void
    {
        config(['services.dataforseo.api_key' => '']);
        $tour = $this->manualTour();

        $this->assertFalse($this->service()->check($tour, 'de'));

        Http::assertNothingSent();
        $this->assertNull($tour->fresh()->check_attempted_at_de);
    }

    public function test_confirming_a_manual_tour_as_still_offered_makes_it_active_in_languages_with_url(): void
    {
        $tour = $this->manualTour([
            'status_de' => 'unavailable',
            'unavailable_since_de' => '2026-12-01 04:30:00',
            'missed_checks_de' => 2,
            'content' => ['de' => ['title' => 'Bootstour', 'url' => self::GYG_URL_DE]],
        ]);

        $this->service()->confirmManual($tour, true);

        $tour->refresh();
        $this->assertSame(TourStatus::Active, $tour->status_de);
        $this->assertSame('2026-12-13 04:30:00', $tour->checked_at_de->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-13 04:30:00', $tour->last_result_at_de->format('Y-m-d H:i:s'));
        $this->assertNull($tour->unavailable_since_de);
        $this->assertSame(0, $tour->missed_checks_de);
        $this->assertSame(TourStatus::Unknown, $tour->status_en);
        $this->assertNull($tour->checked_at_en);
        $this->assertEquals(['title' => 'Bootstour', 'url' => self::GYG_URL_DE], $tour->contentFor('de'));
        Http::assertNothingSent();
    }

    public function test_confirming_a_manual_tour_as_gone_makes_it_unavailable_and_keeps_an_earlier_since_date(): void
    {
        $tour = $this->manualTour([
            'status_de' => 'active',
            'status_en' => 'unavailable',
            'unavailable_since_en' => '2026-12-01 04:30:00',
        ]);

        $this->service()->confirmManual($tour, false);

        $tour->refresh();
        $this->assertSame(TourStatus::Unavailable, $tour->status_de);
        $this->assertSame(TourStatus::Unavailable, $tour->status_en);
        $this->assertSame('2026-12-13 04:30:00', $tour->unavailable_since_de->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-01 04:30:00', $tour->unavailable_since_en->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-13 04:30:00', $tour->last_result_at_de->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-13 04:30:00', $tour->last_result_at_en->format('Y-m-d H:i:s'));
    }

    public function test_confirming_as_gone_leaves_a_language_without_url_unknown(): void
    {
        $tour = $this->manualTour(['content' => ['de' => ['title' => 'Bootstour', 'url' => self::GYG_URL_DE]]]);

        $this->service()->confirmManual($tour, false);

        $tour->refresh();
        $this->assertSame(TourStatus::Unavailable, $tour->status_de);
        $this->assertSame(TourStatus::Unknown, $tour->status_en);
        $this->assertNull($tour->unavailable_since_en);
    }

    private function service(): TourCheckService
    {
        return app(TourCheckService::class);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function viatorTour(array $attributes = []): PlaceTour
    {
        return PlaceTour::factory()->create(['product_code' => '245539P11'] + $attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function manualTour(array $attributes = []): PlaceTour
    {
        return PlaceTour::factory()->manualGyg()->create($attributes + [
            'product_code' => '1284996',
            'content' => [
                'de' => ['title' => 'Bootstour', 'url' => self::GYG_URL_DE],
                'en' => ['title' => 'Boat tour', 'url' => self::GYG_URL_EN],
            ],
        ]);
    }

    private function fakeViator(string $product): void
    {
        Http::fake([
            self::VIATOR.'/products/*' => Http::response($this->fixture($product)),
            self::VIATOR.'/availability/schedules/*' => Http::response($this->fixture('viator-schedule-active')),
        ]);
    }

    private function fakeDataForSeo(string $fixture, int $status = 200): void
    {
        Http::fake([self::DATAFORSEO => Http::response($this->fixture($fixture), $status)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(base_path("tests/fixtures/tours/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);
    }
}
