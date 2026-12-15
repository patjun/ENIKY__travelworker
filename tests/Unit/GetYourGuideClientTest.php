<?php

namespace Tests\Unit;

use App\Enums\TourStatus;
use App\Exceptions\TourProviderException;
use App\Models\Place;
use App\Services\Tours\GetYourGuideClient;
use App\Services\Tours\TourOffer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * There are no recordings: GetYourGuide has not given us an API token yet (M5). The fakes follow the examples in the
 * partner-api-spec documentation and are unverified.
 */
class GetYourGuideClientTest extends TestCase
{
    private const BASE = 'https://api.getyourguide.com/1';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gyg.access_token' => 'gyg-test-token',
            'services.gyg.base_url' => self::BASE,
        ]);

        Http::preventStrayRequests();
        Sleep::fake();
    }

    public function test_is_enabled_only_with_a_token(): void
    {
        $this->assertTrue((new GetYourGuideClient)->isEnabled());

        config(['services.gyg.access_token' => null]);

        $this->assertFalse((new GetYourGuideClient)->isEnabled());
    }

    public function test_disabled_client_searches_and_fetches_nothing(): void
    {
        config(['services.gyg.access_token' => '']);
        Http::fake();
        $client = new GetYourGuideClient;

        $this->assertSame([], $client->search($this->corfu(), 'de'));
        $this->assertNull($client->fetch('66985', 'de'));
        Http::assertNothingSent();
    }

    public function test_search_sends_coordinates_language_currency_and_token(): void
    {
        Http::fake([self::BASE.'/tours*' => Http::response(['data' => ['tours' => [$this->tour()]]])]);

        $offers = (new GetYourGuideClient)->search($this->corfu(), 'de');

        $this->assertCount(1, $offers);
        Http::assertSent(function (Request $request): bool {
            $url = urldecode($request->url());

            return $request->method() === 'GET'
                && str_starts_with($url, self::BASE.'/tours?')
                && str_contains($url, 'coordinates[]=39.62&coordinates[]=19.92&coordinates[]=20')
                && str_contains($url, 'cnt_language=de')
                && str_contains($url, 'currency=EUR')
                && ! str_contains($url, 'date[]')
                && $request->hasHeader('X-ACCESS-TOKEN', 'gyg-test-token')
                && $request->hasHeader('Accept', 'application/json');
        });
    }

    public function test_search_maps_a_tour(): void
    {
        Http::fake([self::BASE.'/tours*' => Http::response(['data' => ['tours' => [$this->tour()]]])]);

        $offer = (new GetYourGuideClient)->search($this->corfu(), 'en')[0];

        $this->assertEquals(new TourOffer(
            productCode: '66985',
            language: 'en',
            status: TourStatus::Active,
            title: 'Corfu: Old Town Walking Tour',
            imageUrl: 'https://cdn.getyourguide.com/img/tour/59cba8cb6b06c.jpeg/148.jpg',
            rating: 4.4974,
            reviewCount: 7000,
            priceFrom: 29.0,
            currency: 'EUR',
            durationFromMinutes: 90,
            durationToMinutes: 180,
            url: 'https://www.getyourguide.com/corfu-l330/corfu-old-town-walking-tour-t66985/',
        ), $offer);
    }

    public function test_search_with_season_dates_sends_the_period(): void
    {
        Http::fake([self::BASE.'/tours*' => Http::response(['data' => ['tours' => []]])]);

        (new GetYourGuideClient)->search($this->corfu(), 'de', CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-02-28'));

        Http::assertSent(fn (Request $request): bool => str_contains(
            urldecode($request->url()),
            'date[]=2027-01-01T00:00:00&date[]=2027-02-28T23:59:59',
        ));
    }

    public function test_search_without_radius_returns_nothing(): void
    {
        Http::fake();

        $this->assertSame([], (new GetYourGuideClient)->search($this->corfu(radius: null), 'de'));
        Http::assertNothingSent();
    }

    public function test_search_failure_throws(): void
    {
        Http::fake([self::BASE.'/tours*' => Http::response(['errors' => [['errorMessage' => 'Internal']]], 503)]);

        $this->expectException(TourProviderException::class);

        (new GetYourGuideClient)->search($this->corfu(), 'de');
    }

    public function test_fetch_maps_a_tour_with_option_durations(): void
    {
        $tour = $this->tour();
        unset($tour['durations']);
        $tour['tour_options'] = [
            ['option_id' => 1, 'duration' => 1, 'duration_unit' => 'hour'],
            ['option_id' => 2, 'duration' => 1, 'duration_unit' => 'hour'],
        ];
        Http::fake([self::BASE.'/tours/66985*' => Http::response(['data' => ['tours' => [$tour]]])]);

        $offer = (new GetYourGuideClient)->fetch('66985', 'de');

        $this->assertSame(TourStatus::Active, $offer?->status);
        $this->assertSame('de', $offer->language);
        $this->assertSame(60, $offer->durationFromMinutes);
        $this->assertNull($offer->durationToMinutes);
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'cnt_language=de'));
    }

    public function test_fetch_unknown_tour_is_unavailable(): void
    {
        Http::fake([self::BASE.'/tours/*' => Http::response(['errors' => []], 404)]);

        $this->assertEquals(TourOffer::unavailable('66985', 'en'), (new GetYourGuideClient)->fetch('66985', 'en'));
    }

    public function test_fetch_errors_change_nothing(): void
    {
        Http::fake([
            self::BASE.'/tours/1*' => Http::response([], 401),
            self::BASE.'/tours/2*' => Http::failedConnection(),
            self::BASE.'/tours/3*' => Http::response(['data' => ['tours' => []]]),
        ]);
        $client = new GetYourGuideClient;

        $this->assertNull($client->fetch('1', 'de'));
        $this->assertNull($client->fetch('2', 'de'));
        $this->assertNull($client->fetch('3', 'de'));
    }

    public function test_missing_fields_and_foreign_hosts_become_null(): void
    {
        Http::fake([self::BASE.'/tours/66985*' => Http::response(['data' => ['tours' => [[
            'tour_id' => 66985,
            'title' => 'Corfu',
            'pictures' => [['ssl_url' => 'https://images.example.com/x/[format_id].jpg']],
            'url' => 'https://evil.example.com/t66985/',
        ]]]])]);

        $offer = (new GetYourGuideClient)->fetch('66985', 'de');

        $this->assertSame(TourStatus::Active, $offer?->status);
        $this->assertSame('Corfu', $offer->title);
        $this->assertNull($offer->imageUrl);
        $this->assertNull($offer->url);
        $this->assertNull($offer->rating);
        $this->assertNull($offer->reviewCount);
        $this->assertNull($offer->priceFrom);
        $this->assertNull($offer->currency);
        $this->assertNull($offer->durationFromMinutes);
    }

    private function corfu(?int $radius = 20): Place
    {
        return new Place([
            'key' => 'korfu',
            'land_lat' => 39.62,
            'land_lon' => 19.92,
            'gyg_radius_km' => $radius,
        ]);
    }

    /**
     * A tour as in the /tours example of the partner-api-spec documentation.
     *
     * @return array<string, mixed>
     */
    private function tour(): array
    {
        return [
            'tour_id' => 66985,
            'title' => 'Corfu: Old Town Walking Tour',
            'overall_rating' => 4.4974,
            'number_of_ratings' => 7000,
            'pictures' => [[
                'id' => 1,
                'url' => 'https://cdn.getyourguide.com/img/tour/59cba8cb6b06c.jpeg/[format_id].jpg',
                'ssl_url' => 'https://cdn.getyourguide.com/img/tour/59cba8cb6b06c.jpeg/[format_id].jpg',
            ]],
            'price' => ['values' => ['amount' => 29], 'description' => 'individual'],
            'url' => 'https://www.getyourguide.com/corfu-l330/corfu-old-town-walking-tour-t66985/?partner_id=ABC&psrc=partner_api&currency=EUR',
            'durations' => [
                ['duration' => 90, 'unit' => 'minute'],
                ['duration' => 3, 'unit' => 'hour'],
            ],
        ];
    }
}
