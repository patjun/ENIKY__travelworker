<?php

namespace Tests\Unit;

use App\Enums\TourStatus;
use App\Exceptions\TourProviderException;
use App\Models\Place;
use App\Services\Tours\TourOffer;
use App\Services\Tours\ViatorClient;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class ViatorClientTest extends TestCase
{
    private const SANDBOX = 'https://api.sandbox.viator.com/partner';

    private const PRODUCTION = 'https://api.viator.com/partner';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.viator.key' => 'viator-test-key',
            'services.viator.base_url' => self::SANDBOX,
        ]);

        Http::preventStrayRequests();
        Sleep::fake();
    }

    public function test_is_enabled_only_with_a_key(): void
    {
        $this->assertTrue((new ViatorClient)->isEnabled());

        config(['services.viator.key' => '']);

        $this->assertFalse((new ViatorClient)->isEnabled());
    }

    public function test_disabled_client_searches_and_fetches_nothing(): void
    {
        config(['services.viator.key' => null]);
        Http::fake();
        $client = new ViatorClient;

        $this->assertSame([], $client->search($this->corfu(), 'de'));
        $this->assertNull($client->fetch('245539P11', 'de'));
        Http::assertNothingSent();
    }

    public function test_search_sends_headers_body_and_campaign_placeholder(): void
    {
        Http::fake([self::SANDBOX.'/products/search*' => Http::response($this->fixture('viator-search-korfu-de'))]);

        (new ViatorClient)->search($this->corfu(tags: [21972]), 'de');

        Http::assertSent(function (Request $request): bool {
            return $request->method() === 'POST'
                && str_starts_with($request->url(), self::SANDBOX.'/products/search?')
                && str_contains($request->url(), 'campaign-value=%7Bet_campaign%7D')
                && $request->hasHeader('exp-api-key', 'viator-test-key')
                && $request->hasHeader('Accept', 'application/json;version=2.0')
                && $request->hasHeader('Accept-Language', 'de-DE')
                && $request->data() === [
                    'filtering' => [
                        'destination' => '4279',
                        'tags' => [21972],
                        'includeAutomaticTranslations' => true,
                    ],
                    'sorting' => ['sort' => 'TRAVELER_RATING', 'order' => 'DESCENDING'],
                    'pagination' => ['start' => 1, 'count' => 50],
                    'currency' => 'EUR',
                ];
        });
    }

    public function test_search_maps_german_results_with_machine_translation(): void
    {
        Http::fake([self::SANDBOX.'/products/search*' => Http::response($this->fixture('viator-search-korfu-de'))]);

        $offers = (new ViatorClient)->search($this->corfu(), 'de');

        $this->assertCount(3, $offers);
        $this->assertContainsOnlyInstancesOf(TourOffer::class, $offers);

        [$fixed, $variable, $withoutReviews] = $offers;
        $this->assertSame('245539P11', $fixed->productCode);
        $this->assertSame('de', $fixed->language);
        $this->assertSame(TourStatus::Active, $fixed->status);
        $this->assertSame('Korfu-Stadt: Dunkle Mythen und Legenden-Tour', $fixed->title);
        $this->assertSame('https://hare-media-cdn.tripadvisor.com/media/attractions-splice-spp-720x480/0d/09/be/f8.jpg', $fixed->imageUrl);
        $this->assertSame(5.0, $fixed->rating);
        $this->assertSame(36, $fixed->reviewCount);
        $this->assertSame(40.0, $fixed->priceFrom);
        $this->assertSame('EUR', $fixed->currency);
        $this->assertSame(120, $fixed->durationFromMinutes);
        $this->assertNull($fixed->durationToMinutes);
        $this->assertSame(
            'https://shop.live.rc.viator.com/de-DE/tours/Corfu/Corfu-Town-Traditions-and-Traditional-Products-Experience/d4279-245539P11?mcid=00000&pid=P00000000&medium=api&api_version=2.0',
            $fixed->url,
        );
        $this->assertSame('MACHINE', $fixed->translationSource);
        $this->assertStringStartsWith("Tauchen Sie ein in die alten Mythen und faszinierenden lokalen Legenden Korfus.\nSpazieren Sie", $fixed->description);

        $this->assertSame(300, $variable->durationFromMinutes);
        $this->assertSame(360, $variable->durationToMinutes);

        $this->assertNull($withoutReviews->rating);
        $this->assertNull($withoutReviews->reviewCount);
        $this->assertSame(370.0, $withoutReviews->priceFrom);
    }

    public function test_search_in_english_uses_en_us_and_original_texts(): void
    {
        Http::fake([self::SANDBOX.'/products/search*' => Http::response($this->fixture('viator-search-korfu-en'))]);

        $offers = (new ViatorClient)->search($this->corfu(), 'en');

        $this->assertSame('Corfu Town: Dark Myths and Legends Tour', $offers[0]->title);
        $this->assertSame('en', $offers[0]->language);
        $this->assertSame('ORIGINAL', $offers[0]->translationSource);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Accept-Language', 'en-US'));
    }

    public function test_search_with_season_dates_sends_start_and_end_date(): void
    {
        Http::fake([self::SANDBOX.'/products/search*' => Http::response($this->fixture('viator-search-korfu-winter'))]);

        $offers = (new ViatorClient)->search(
            $this->corfu(),
            'en',
            CarbonImmutable::parse('2027-01-01'),
            CarbonImmutable::parse('2027-02-28'),
        );

        $this->assertSame(['63772P239'], array_map(fn (TourOffer $offer): string => $offer->productCode, $offers));
        Http::assertSent(fn (Request $request): bool => $request['filtering']['startDate'] === '2027-01-01'
            && $request['filtering']['endDate'] === '2027-02-28'
            && ! array_key_exists('tags', $request['filtering']));
    }

    public function test_search_without_destination_returns_nothing_and_sends_no_request(): void
    {
        Http::fake();

        $this->assertSame([], (new ViatorClient)->search($this->corfu(destination: null), 'de'));
        Http::assertNothingSent();
    }

    public function test_search_server_error_throws_after_one_retry(): void
    {
        Http::fake([self::SANDBOX.'/products/search*' => Http::response($this->fixture('viator-error-500'), 500)]);

        try {
            (new ViatorClient)->search($this->corfu(), 'de', CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-02-28'));
            $this->fail('Expected a TourProviderException.');
        } catch (TourProviderException $exception) {
            $this->assertStringContainsString('500', $exception->getMessage());
            $this->assertStringNotContainsString('viator-test-key', $exception->getMessage());
        }

        Http::assertSentCount(2);
    }

    public function test_search_connection_error_throws(): void
    {
        Http::fake([self::SANDBOX.'/products/search*' => Http::failedConnection('Operation timed out')]);

        $this->expectException(TourProviderException::class);

        (new ViatorClient)->search($this->corfu(), 'de');
    }

    public function test_fetch_maps_an_active_product_with_schedule_price_and_cover_image(): void
    {
        $this->fakeProduct('viator-product-active-de');

        $offer = (new ViatorClient)->fetch('245539P11', 'de');

        $this->assertNotNull($offer);
        $this->assertSame(TourStatus::Active, $offer->status);
        $this->assertSame('de', $offer->language);
        $this->assertSame('Korfu-Stadt: Dunkle Mythen und Legenden-Tour', $offer->title);
        $this->assertSame('https://hare-media-cdn.tripadvisor.com/media/attractions-splice-spp-720x480/0d/09/be/f8.jpg', $offer->imageUrl);
        $this->assertSame(5.0, $offer->rating);
        $this->assertSame(36, $offer->reviewCount);
        $this->assertSame(40.0, $offer->priceFrom);
        $this->assertSame('EUR', $offer->currency);
        $this->assertSame(120, $offer->durationFromMinutes);
        $this->assertNull($offer->durationToMinutes);
        $this->assertStringStartsWith('https://shop.live.rc.viator.com/de-DE/tours/Corfu/', $offer->url);
        $this->assertSame('MACHINE', $offer->translationSource);
        $this->assertStringStartsWith("Tauchen Sie ein in die alten Mythen und faszinierenden lokalen Legenden Korfus.\n", $offer->description);

        Http::assertSent(fn (Request $request): bool => str_starts_with($request->url(), self::SANDBOX.'/products/245539P11?')
            && str_contains($request->url(), 'campaign-value=%7Bet_campaign%7D')
            && $request->hasHeader('Accept-Language', 'de-DE'));
        Http::assertSent(fn (Request $request): bool => $request->url() === self::SANDBOX.'/availability/schedules/245539P11');
    }

    public function test_fetch_in_both_languages_requests_the_schedule_once(): void
    {
        Http::fake([
            self::SANDBOX.'/products/245539P11*' => function (Request $request) {
                $language = $request->header('Accept-Language')[0] === 'en-US' ? 'en' : 'de';

                return Http::response($this->fixture('viator-product-active-'.$language));
            },
            self::SANDBOX.'/availability/schedules/245539P11*' => Http::response($this->fixture('viator-schedule-active')),
        ]);
        $client = new ViatorClient;

        $german = $client->fetch('245539P11', 'de');
        $english = $client->fetch('245539P11', 'en');

        $this->assertSame('Korfu-Stadt: Dunkle Mythen und Legenden-Tour', $german?->title);
        $this->assertSame('Corfu Town: Dark Myths and Legends Tour', $english?->title);
        $this->assertSame('ORIGINAL', $english?->translationSource);
        $this->assertSame(40.0, $english?->priceFrom);
        Http::assertSentCount(3);
    }

    public function test_fetch_unknown_product_is_unavailable(): void
    {
        Http::fake([self::SANDBOX.'/products/*' => Http::response($this->fixture('viator-product-unknown'), 404)]);

        $offer = (new ViatorClient)->fetch('999999P99', 'de');

        $this->assertEquals(TourOffer::unavailable('999999P99', 'de'), $offer);
        Http::assertSentCount(1);
    }

    public function test_fetch_invalid_code_changes_nothing_and_is_not_retried(): void
    {
        Http::fake([self::SANDBOX.'/products/*' => Http::response($this->fixture('viator-product-invalid-code'), 400)]);

        $this->assertNull((new ViatorClient)->fetch('XYZ', 'de'));
        Http::assertSentCount(1);
    }

    public function test_fetch_server_error_changes_nothing_after_retries(): void
    {
        Http::fake([self::SANDBOX.'/products/*' => Http::response($this->fixture('viator-error-500'), 500)]);

        $this->assertNull((new ViatorClient)->fetch('245539P11', 'de'));
        Http::assertSentCount(3);
    }

    public function test_fetch_connection_error_changes_nothing(): void
    {
        Http::fake([self::SANDBOX.'/products/*' => Http::failedConnection()]);

        $this->assertNull((new ViatorClient)->fetch('245539P11', 'de'));
    }

    public function test_rate_limit_waits_for_retry_after_and_retries(): void
    {
        Http::fake([
            self::SANDBOX.'/products/*' => Http::sequence()
                ->push(['code' => 'TOO_MANY_REQUESTS'], 429, ['Retry-After' => '2'])
                ->push($this->fixture('viator-product-active-de')),
            self::SANDBOX.'/availability/schedules/*' => Http::response($this->fixture('viator-schedule-active')),
        ]);

        $offer = (new ViatorClient)->fetch('245539P11', 'de');

        $this->assertSame(TourStatus::Active, $offer?->status);
        Sleep::assertSlept(fn (CarbonInterval $duration): bool => (int) $duration->totalMilliseconds === 2000);
    }

    public function test_rate_limit_with_a_long_retry_after_is_not_retried(): void
    {
        Http::fake([self::SANDBOX.'/products/*' => Http::response(['code' => 'TOO_MANY_REQUESTS'], 429, ['Retry-After' => '60'])]);

        $this->assertNull((new ViatorClient)->fetch('245539P11', 'de'));
        Http::assertSentCount(1);
        Sleep::assertNeverSlept();
    }

    public function test_fetch_with_a_different_response_language_is_unavailable(): void
    {
        $this->fakeProduct('viator-product-active-en');

        $offer = (new ViatorClient)->fetch('245539P11', 'de');

        $this->assertEquals(TourOffer::unavailable('245539P11', 'de'), $offer);
    }

    public function test_fetch_inactive_product_is_unavailable(): void
    {
        Http::fake([self::SANDBOX.'/products/*' => Http::response(['status' => 'INACTIVE'])]);

        $offer = (new ViatorClient)->fetch('245539P11', 'en');

        $this->assertEquals(TourOffer::unavailable('245539P11', 'en'), $offer);
    }

    public function test_fetch_with_an_unknown_product_status_changes_nothing(): void
    {
        Http::fake([self::SANDBOX.'/products/*' => Http::response(['status' => 'PENDING'])]);

        $this->assertNull((new ViatorClient)->fetch('245539P11', 'en'));
    }

    public function test_schedule_in_another_currency_gives_no_price(): void
    {
        $schedule = $this->fixture('viator-schedule-active');
        $schedule['currency'] = 'USD';
        $schedule['summary']['fromPrice'] = 44.75;
        $this->fakeProduct('viator-product-active-de', schedule: $schedule);

        $offer = (new ViatorClient)->fetch('245539P11', 'de');

        $this->assertSame(TourStatus::Active, $offer?->status);
        $this->assertNull($offer->priceFrom);
        $this->assertNull($offer->currency);
    }

    public function test_failing_schedule_keeps_the_product_active_without_price(): void
    {
        Http::fake([
            self::SANDBOX.'/products/*' => Http::response($this->fixture('viator-product-active-de')),
            self::SANDBOX.'/availability/schedules/*' => Http::response(['code' => 'FORBIDDEN'], 403),
        ]);

        $offer = (new ViatorClient)->fetch('245539P11', 'de');

        $this->assertSame(TourStatus::Active, $offer?->status);
        $this->assertNull($offer->priceFrom);
    }

    public function test_image_on_a_foreign_host_is_dropped(): void
    {
        $product = $this->fixture('viator-product-active-de');
        foreach ($product['images'][0]['variants'] as $index => $variant) {
            $product['images'][0]['variants'][$index]['url'] = str_replace('hare-media-cdn.tripadvisor.com', 'images.example.com', $variant['url']);
        }
        $this->fakeProduct($product);

        $this->assertNull((new ViatorClient)->fetch('245539P11', 'de')?->imageUrl);
    }

    public function test_without_cover_and_720_variant_the_largest_variant_is_used(): void
    {
        $product = $this->fixture('viator-product-active-de');
        $product['images'] = [[
            'isCover' => false,
            'variants' => [
                ['width' => 75, 'height' => 75, 'url' => 'https://hare-media-cdn.tripadvisor.com/media/75.jpg'],
                ['width' => 674, 'height' => 446, 'url' => 'https://hare-media-cdn.tripadvisor.com/media/674.jpg'],
                ['width' => 480, 'height' => 320, 'url' => 'https://hare-media-cdn.tripadvisor.com/media/480.jpg'],
            ],
        ]];
        $this->fakeProduct($product);

        $this->assertSame('https://hare-media-cdn.tripadvisor.com/media/674.jpg', (new ViatorClient)->fetch('245539P11', 'de')?->imageUrl);
    }

    public function test_production_rejects_sandbox_urls_and_accepts_viator_urls(): void
    {
        config(['services.viator.base_url' => self::PRODUCTION]);
        $product = $this->fixture('viator-product-active-de');
        $productionUrl = str_replace('https://shop.live.rc.viator.com/', 'https://www.viator.com/', $product['productUrl']);
        Http::fake([
            self::PRODUCTION.'/products/SANDBOX1*' => Http::response($product),
            self::PRODUCTION.'/products/LIVE1*' => Http::response(['productUrl' => $productionUrl] + $product),
            self::PRODUCTION.'/availability/schedules/*' => Http::response($this->fixture('viator-schedule-active')),
        ]);
        $client = new ViatorClient;

        $this->assertNull($client->fetch('SANDBOX1', 'de')?->url);
        $this->assertSame($productionUrl, $client->fetch('LIVE1', 'de')?->url);
    }

    public function test_unsupported_language_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new ViatorClient)->fetch('245539P11', 'fr');
    }

    /**
     * @param  list<int>  $tags
     */
    private function corfu(?string $destination = '4279', array $tags = []): Place
    {
        return new Place([
            'key' => 'korfu',
            'land_lat' => 39.62,
            'land_lon' => 19.92,
            'viator_destination_id' => $destination,
            'viator_tags' => $tags,
            'gyg_radius_km' => 20,
        ]);
    }

    /**
     * @param  string|array<string, mixed>  $product
     * @param  array<string, mixed>|null  $schedule
     */
    private function fakeProduct(string|array $product, ?array $schedule = null): void
    {
        Http::fake([
            self::SANDBOX.'/products/*' => Http::response(is_string($product) ? $this->fixture($product) : $product),
            self::SANDBOX.'/availability/schedules/*' => Http::response($schedule ?? $this->fixture('viator-schedule-active')),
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
