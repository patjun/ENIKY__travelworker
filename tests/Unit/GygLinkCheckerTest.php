<?php

namespace Tests\Unit;

use App\Enums\TourStatus;
use App\Models\PlaceTour;
use App\Services\DataForSeoService;
use App\Services\Tours\GygLinkChecker;
use App\Services\Tours\TourOffer;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GygLinkCheckerTest extends TestCase
{
    private const ENDPOINT = 'https://api.dataforseo.test/v3/on_page/instant_pages';

    private const URL_DE = 'https://www.getyourguide.de/berlin-l17/berlin-bootstour-spreefahrt-mit-ausblicken-auf-sehenswurdigkeiten-t1284996/';

    private const URL_EN = 'https://www.getyourguide.com/berlin-l17/berlin-boat-tour-spree-river-cruise-with-sightseeing-views-t1284996/';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.dataforseo.api_key' => 'login@example.test:dfs-secret',
            'services.dataforseo.base_url' => 'https://api.dataforseo.test',
        ]);

        Http::preventStrayRequests();
    }

    public function test_live_german_tour_is_active_with_page_title_and_stored_url(): void
    {
        Http::fake([self::ENDPOINT => Http::response($this->fixture('dataforseo-gyg-live-de'))]);

        $offer = $this->checker()->check($this->tour(), 'de');

        $this->assertEquals(new TourOffer(
            productCode: '1284996',
            language: 'de',
            status: TourStatus::Active,
            title: 'Berlin: Spree-Bootstour im Stadtzentrum mit Guide vor Ort DE/EN – 2026 (verifizierte Bewertungen)',
            url: self::URL_DE,
        ), $offer);

        Http::assertSent(fn (Request $request): bool => $request->method() === 'POST'
            && $request->url() === self::ENDPOINT
            && $request->hasHeader('Authorization', 'Basic '.base64_encode('login@example.test:dfs-secret'))
            && $request->data() === [['url' => self::URL_DE, 'enable_javascript' => false]]);
    }

    public function test_live_english_tour_is_active(): void
    {
        Http::fake([self::ENDPOINT => Http::response($this->fixture('dataforseo-gyg-live-en'))]);

        $offer = $this->checker()->check($this->tour(), 'en');

        $this->assertSame(TourStatus::Active, $offer?->status);
        $this->assertSame('Berlin: City Center Spree Cruise with Live Guide DE/EN - 2026 (Verified Reviews)', $offer->title);
        $this->assertSame(self::URL_EN, $offer->url);
    }

    public function test_not_found_tour_is_unavailable(): void
    {
        Http::fake([self::ENDPOINT => Http::response($this->fixture('dataforseo-gyg-404'))]);

        $this->assertEquals(
            TourOffer::unavailable('999999999', 'de'),
            $this->checker()->checkUrl('999999999', str_replace('t1284996', 't999999999', self::URL_DE), 'de'),
        );
    }

    public function test_gone_tour_is_unavailable(): void
    {
        Http::fake([self::ENDPOINT => Http::response($this->fixture('dataforseo-gyg-410'))]);

        $this->assertEquals(
            TourOffer::unavailable('500', 'de'),
            $this->checker()->checkUrl('500', 'https://www.getyourguide.de/berlin-l17/tour-t500/', 'de'),
        );
    }

    public function test_dataforseo_envelope_error_is_unknown(): void
    {
        Http::fake([self::ENDPOINT => Http::response([
            'status_code' => 40200,
            'status_message' => 'Payment Required.',
            'tasks' => null,
        ])]);

        $this->assertNull($this->checker()->check($this->tour(), 'de'));
    }

    public function test_dataforseo_task_error_is_unknown(): void
    {
        $response = $this->fixture('dataforseo-gyg-live-de');
        $response['tasks'][0]['status_code'] = 40501;
        $response['tasks'][0]['result'] = null;
        Http::fake([self::ENDPOINT => Http::response($response)]);

        $this->assertNull($this->checker()->check($this->tour(), 'de'));
    }

    public function test_redirect_to_a_page_without_the_tour_code_is_unavailable(): void
    {
        $response = $this->fixture('dataforseo-gyg-live-de');
        $response['tasks'][0]['result'][0]['items'][0]['url'] = 'https://www.getyourguide.com/de-de/berlin-l17/';
        Http::fake([self::ENDPOINT => Http::response($response)]);

        $this->assertEquals(TourOffer::unavailable('1284996', 'de'), $this->checker()->check($this->tour(), 'de'));
    }

    public function test_final_url_with_a_longer_code_is_unavailable(): void
    {
        $response = $this->fixture('dataforseo-gyg-live-de');
        $response['tasks'][0]['result'][0]['items'][0]['url'] = 'https://www.getyourguide.com/de-de/berlin-l17/other-tour-t12849961/';
        Http::fake([self::ENDPOINT => Http::response($response)]);

        $this->assertEquals(TourOffer::unavailable('1284996', 'de'), $this->checker()->check($this->tour(), 'de'));
    }

    public function test_out_of_stock_tour_is_unavailable(): void
    {
        $response = $this->fixture('dataforseo-gyg-live-de');
        $response['tasks'][0]['result'][0]['items'][0]['meta']['social_media_tags']['og:availability'] = 'oos';
        Http::fake([self::ENDPOINT => Http::response($response)]);

        $this->assertEquals(TourOffer::unavailable('1284996', 'de'), $this->checker()->check($this->tour(), 'de'));
    }

    public function test_missing_availability_counts_as_active(): void
    {
        $response = $this->fixture('dataforseo-gyg-live-de');
        unset($response['tasks'][0]['result'][0]['items'][0]['meta']['social_media_tags']['og:availability']);
        Http::fake([self::ENDPOINT => Http::response($response)]);

        $this->assertSame(TourStatus::Active, $this->checker()->check($this->tour(), 'de')?->status);
    }

    public function test_blocked_rate_limited_and_server_error_pages_are_unknown(): void
    {
        foreach ([403, 429, 500, 503] as $status) {
            $response = $this->fixture('dataforseo-gyg-410');
            $response['tasks'][0]['result'][0]['items'][0]['status_code'] = $status;
            Http::fake([self::ENDPOINT => Http::response($response)]);

            $this->assertNull(
                $this->checker()->checkUrl('500', 'https://www.getyourguide.de/berlin-l17/tour-t500/', 'de'),
                "Page status {$status} must be unknown.",
            );
        }
    }

    public function test_dataforseo_http_error_is_unknown(): void
    {
        Http::fake([self::ENDPOINT => Http::response('Bad gateway', 502)]);

        $this->assertNull($this->checker()->check($this->tour(), 'de'));
    }

    public function test_connection_error_is_unknown(): void
    {
        Http::fake([self::ENDPOINT => Http::failedConnection('Operation timed out after 5000 milliseconds')]);

        $this->assertNull($this->checker()->check($this->tour(), 'de'));
    }

    public function test_language_without_url_is_unknown_and_sends_nothing(): void
    {
        Http::fake();
        $tour = $this->tour();
        $tour->content = ['de' => ['title' => 'Bootstour', 'url' => self::URL_DE]];

        $this->assertNull($this->checker()->check($tour, 'en'));
        Http::assertNothingSent();
    }

    public function test_without_dataforseo_credentials_nothing_is_checked(): void
    {
        config(['services.dataforseo.api_key' => null]);
        app()->forgetInstance(DataForSeoService::class);
        Http::fake();

        $this->assertNull($this->checker()->check($this->tour(), 'de'));
        Http::assertNothingSent();
    }

    private function checker(): GygLinkChecker
    {
        return app(GygLinkChecker::class);
    }

    private function tour(): PlaceTour
    {
        return new PlaceTour([
            'provider' => 'gyg',
            'entry' => 'manual',
            'product_code' => '1284996',
            'content' => [
                'de' => ['title' => 'Bootstour', 'url' => self::URL_DE],
                'en' => ['title' => 'Boat tour', 'url' => self::URL_EN],
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(string $name): array
    {
        return json_decode((string) file_get_contents(base_path("tests/fixtures/tours/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);
    }
}
