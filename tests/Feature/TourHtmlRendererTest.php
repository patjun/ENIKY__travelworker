<?php

namespace Tests\Feature;

use App\Enums\TravelSeason;
use App\Models\Place;
use App\Models\PlaceTour;
use App\Services\Tours\TourAlertService;
use App\Services\Tours\TourHtmlRenderer;
use Database\Factories\PlaceTourFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TourHtmlRendererTest extends TestCase
{
    use RefreshDatabase;

    private const IMAGE = 'https://hare-media-cdn.tripadvisor.com/media/attractions-splice-spp-720x480/0b/2c/4d/6e.jpg';

    private const VIATOR_URL = 'https://www.viator.com/tours/Corfu/Corfu-Old-Town-Walk/d958-12345P1?pid=P00012345&mcid=42383&medium=api&campaign=%7Bet_campaign%7D';

    private const GYG_URL = 'https://www.getyourguide.de/korfu-l1234/korfu-bootstour-zu-den-blauen-grotten-t123456/';

    private const CONTRACT_DESCRIPTION = '<p>Durch die Gassen der Altstadt mit <strong>Verkostung</strong> und Blick auf die <a href="https://www.vonortzuort.reisen/korfu/" rel="nofollow noopener" target="_blank">Alte Festung</a>.<br>Treffpunkt am Liston.</p><p>Zweiter Absatz.</p>';

    private Place $place;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.tours.show_images' => true,
            'services.gyg.partner_id' => 'TESTPARTNER',
            'services.viator.base_url' => 'https://api.viator.com/partner',
        ]);

        $this->place = Place::factory()->create(['key' => 'korfu', 'name_de' => 'Korfu']);
    }

    /**
     * @param  array<string, mixed>  $content
     * @return array<string, mixed>
     */
    private function viatorContent(array $content = []): array
    {
        return array_merge([
            'product_code' => '12345P1',
            'title' => 'Korfu-Stadt: Altstadt-Rundgang mit Verkostung',
            'image_url' => self::IMAGE,
            'rating' => 4.8,
            'review_count' => 1234,
            'price_from' => 40.0,
            'currency' => 'EUR',
            'duration_from_minutes' => 150,
            'duration_to_minutes' => null,
            'url' => self::VIATOR_URL,
            'translation_source' => null,
        ], $content);
    }

    /**
     * @param  array<string, mixed>  $content
     * @param  array<string, mixed>  $attributes
     */
    private function viatorTour(array $content = [], array $attributes = [], string $language = 'de'): PlaceTour
    {
        return $this->placed(PlaceTour::factory()->active(), array_merge([
            'product_code' => '12345P1',
            'content' => [$language => $this->viatorContent($content)],
        ], $attributes));
    }

    /**
     * Creates the tour on the page given by the pseudo attributes season (default summer), position (default 0) and
     * languages (default both).
     *
     * @param  array<string, mixed>  $attributes
     */
    private function placed(PlaceTourFactory $factory, array $attributes): PlaceTour
    {
        $season = $attributes['season'] ?? 'summer';
        $position = $attributes['position'] ?? 0;
        $languages = $attributes['languages'] ?? ['de', 'en'];
        unset($attributes['season'], $attributes['position'], $attributes['languages']);

        return $factory->for($this->place)->on($season, $languages, $position)->create($attributes);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function manualGygTour(string $url = self::GYG_URL, array $attributes = []): PlaceTour
    {
        return $this->placed(PlaceTour::factory()->active()->manualGyg(), array_merge([
            'product_code' => '123456',
            'content' => ['de' => ['title' => 'Korfu: Bootstour zu den Blauen Grotten', 'url' => $url]],
        ], $attributes));
    }

    private function render(string $language = 'de', TravelSeason $season = TravelSeason::Summer): ?string
    {
        return app(TourHtmlRenderer::class)->render($this->place->fresh(), $season, $language);
    }

    /**
     * The same file lives in the Attraction Manager repo (src/tests/fixtures/tours-contract.html), where a test checks
     * that wp_kses keeps it unchanged. When the card markup changes, replace the file in both repos.
     */
    public function test_output_matches_the_contract_file(): void
    {
        $this->viatorTour(attributes: ['position' => 0, 'description_de' => self::CONTRACT_DESCRIPTION]);
        $this->manualGygTour(attributes: ['position' => 1]);

        $this->assertSame(file_get_contents(base_path('tests/fixtures/tours-contract.html')), $this->render());
    }

    public function test_no_shown_tour_renders_null(): void
    {
        $this->assertNull($this->render());

        $this->viatorTour(attributes: ['season' => 'winter']);
        $this->assertNull($this->render());
    }

    public function test_tours_unavailable_or_unknown_in_the_language_are_not_rendered(): void
    {
        $this->viatorTour(attributes: ['status_de' => 'unavailable', 'product_code' => 'A']);
        $this->viatorTour(['title' => 'Ungeprüft'], ['status_de' => 'unknown', 'product_code' => 'B']);

        $this->assertNull($this->render());
    }

    public function test_at_most_three_tours_by_position(): void
    {
        foreach (['Vierte' => 3, 'Erste' => 0, 'Dritte' => 2, 'Zweite' => 1] as $title => $position) {
            $this->viatorTour(['title' => $title], ['product_code' => $title, 'position' => $position]);
        }

        $html = $this->render();

        $this->assertSame(3, substr_count($html, '<article class="et-rz-card">'));
        $this->assertStringNotContainsString('Vierte', $html);
        $this->assertLessThan(strpos($html, 'Zweite'), strpos($html, 'Erste'));
        $this->assertLessThan(strpos($html, 'Dritte'), strpos($html, 'Zweite'));
    }

    public function test_the_order_is_kept_per_language(): void
    {
        $content = ['de' => $this->viatorContent(['title' => 'Bootstour']), 'en' => $this->viatorContent(['title' => 'Boat trip'])];
        $boat = PlaceTour::factory()->active()->for($this->place)->on('summer', ['de'], 1)->on('summer', ['en'], 2)->create(['product_code' => 'B1', 'content' => $content]);
        $walkContent = ['de' => $this->viatorContent(['title' => 'Rundgang']), 'en' => $this->viatorContent(['title' => 'Walk'])];
        PlaceTour::factory()->active()->for($this->place)->on('summer', ['de'], 2)->on('summer', ['en'], 1)->create(['product_code' => 'W1', 'content' => $walkContent]);

        $german = $this->render('de');
        $english = $this->render('en');

        $this->assertLessThan(strpos($german, 'Rundgang'), strpos($german, 'Bootstour'));
        $this->assertLessThan(strpos($english, 'Boat trip'), strpos($english, 'Walk'));
        $this->assertTrue($boat->isOn(TravelSeason::Summer, 'en'));
    }

    public function test_a_tour_placed_only_in_german_is_not_rendered_in_english(): void
    {
        $this->viatorTour(attributes: [
            'languages' => ['de'],
            'content' => ['de' => $this->viatorContent(), 'en' => $this->viatorContent(['title' => 'Old Town Walk'])],
        ]);

        $this->assertStringContainsString('Altstadt-Rundgang', $this->render('de'));
        $this->assertNull($this->render('en'));
    }

    public function test_the_description_of_the_language_follows_the_title(): void
    {
        $this->viatorTour(attributes: [
            'description_de' => '<p>Mit <strong>Verkostung</strong></p>',
            'description_en' => '<p>With tasting</p>',
            'content' => ['de' => $this->viatorContent(), 'en' => $this->viatorContent()],
        ]);

        $this->assertStringContainsString('</h3><div class="et-rz-card__description"><p>Mit <strong>Verkostung</strong></p></div><dl', $this->render('de'));
        $this->assertStringContainsString('</h3><div class="et-rz-card__description"><p>With tasting</p></div><dl', $this->render('en'));
    }

    public function test_an_empty_description_renders_no_description_block(): void
    {
        $this->viatorTour(attributes: ['description_de' => null, 'description_en' => '<p>Only English</p>']);

        $this->assertStringNotContainsString('et-rz-card__description', $this->render('de'));
    }

    public function test_a_stored_description_is_sanitized_again_when_rendered(): void
    {
        $this->viatorTour(attributes: ['description_de' => '<p>Text<script>alert(1)</script> <a href="javascript:alert(1)">Link</a></p><div><br></div>']);

        $this->assertStringContainsString('<div class="et-rz-card__description"><p>Text Link</p></div>', $this->render());
    }

    public function test_price_is_rounded_half_up_to_whole_euros(): void
    {
        $this->viatorTour(['price_from' => 40.5]);

        $this->assertStringContainsString('<span class="et-rz-card__price">ab 41 € pro Person</span>', $this->render());
    }

    public function test_large_price_gets_a_thousands_separator(): void
    {
        $this->viatorTour(['price_from' => 1249.99], language: 'de');
        $this->assertStringContainsString('ab 1.250 € pro Person', $this->render());
    }

    public function test_missing_price_has_no_price_span(): void
    {
        $this->viatorTour(['price_from' => null, 'currency' => null]);

        $html = $this->render();
        $this->assertStringNotContainsString('et-rz-card__price', $html);
        $this->assertStringContainsString('<p class="et-rz-card__footer"><a class="et-rz-button"', $html);
    }

    public function test_price_in_another_currency_is_not_shown(): void
    {
        $this->viatorTour(['price_from' => 44.75, 'currency' => 'USD']);

        $this->assertStringNotContainsString('et-rz-card__price', $this->render());
    }

    public function test_without_rating_there_is_no_rating_pair(): void
    {
        $this->viatorTour(['rating' => null, 'review_count' => 12]);

        $html = $this->render();
        $this->assertStringNotContainsString('Bewertung', $html);
        $this->assertStringContainsString('<dl class="et-rz-card__facts"><dt>Dauer</dt><dd>2 Std. 30 Min.</dd></dl>', $html);
    }

    public function test_rating_without_review_count_shows_the_average_only(): void
    {
        $this->viatorTour(['rating' => 4.85, 'review_count' => null]);

        $this->assertStringContainsString('<dt>Bewertung</dt><dd>4,85 von 5</dd>', $this->render());
    }

    public function test_rating_and_count_are_shown_exactly(): void
    {
        $this->viatorTour(['rating' => 5.0, 'review_count' => 1]);

        $this->assertStringContainsString('<dd>5 von 5 (1 Bewertung)</dd>', $this->render());
    }

    public function test_without_duration_and_rating_the_facts_list_is_left_out(): void
    {
        $this->viatorTour(['rating' => null, 'duration_from_minutes' => null]);

        $this->assertStringNotContainsString('<dl', $this->render());
    }

    /**
     * @return array<string, array{?int, ?int, string, string}>
     */
    public static function durations(): array
    {
        return [
            'minutes' => [45, null, '45 Min.', '45 min'],
            'whole hours' => [120, null, '2 Std.', '2 h'],
            'hours and minutes' => [150, null, '2 Std. 30 Min.', '2 h 30 min'],
            'range of whole hours' => [120, 180, '2–3 Std.', '2–3 h'],
            'range with minutes' => [90, 120, '1 Std. 30 Min. – 2 Std.', '1 h 30 min – 2 h'],
            'range of minutes' => [30, 45, '30 Min. – 45 Min.', '30 min – 45 min'],
            'equal range' => [60, 60, '1 Std.', '1 h'],
        ];
    }

    #[DataProvider('durations')]
    public function test_duration_is_formatted_per_language(?int $from, ?int $to, string $german, string $english): void
    {
        $this->viatorTour(['duration_from_minutes' => $from, 'duration_to_minutes' => $to], [
            'content' => [
                'de' => $this->viatorContent(['duration_from_minutes' => $from, 'duration_to_minutes' => $to]),
                'en' => $this->viatorContent(['duration_from_minutes' => $from, 'duration_to_minutes' => $to]),
            ],
        ]);

        $this->assertStringContainsString('<dt>Dauer</dt><dd>'.$german.'</dd>', $this->render('de'));
        $this->assertStringContainsString('<dt>Duration</dt><dd>'.$english.'</dd>', $this->render('en'));
    }

    public function test_english_texts(): void
    {
        $this->viatorTour(['title' => 'Corfu Town: Old Town Walk', 'price_from' => 1249.5], language: 'en');

        $html = $this->render('en');

        $this->assertStringContainsString('<dt>Duration</dt><dd>2 h 30 min</dd><dt>Rating</dt><dd>4.8 out of 5 (1,234 reviews)</dd>', $html);
        $this->assertStringContainsString('<span class="et-rz-card__price">from €1,250 per person</span>', $html);
        $this->assertStringContainsString('>View tour*</a>', $html);
        $this->assertStringContainsString('Corfu Town: Old Town Walk', $html);
        $this->assertStringNotContainsString('Dauer', $html);
    }

    public function test_english_single_review(): void
    {
        $this->viatorTour(['rating' => 4.0, 'review_count' => 1], language: 'en');

        $this->assertStringContainsString('<dd>4 out of 5 (1 review)</dd>', $this->render('en'));
    }

    public function test_images_off_renders_no_image_and_no_image_url(): void
    {
        config(['services.tours.show_images' => false]);
        $this->viatorTour();

        $html = $this->render();
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringNotContainsString('et-rz-card__media', $html);
        $this->assertStringNotContainsString('tripadvisor', $html);
    }

    public function test_images_on_with_a_foreign_or_insecure_host_render_no_media(): void
    {
        $this->viatorTour(['image_url' => 'https://evil.example.com/a.jpg'], ['product_code' => 'A', 'position' => 0]);
        $this->viatorTour(['image_url' => 'http://hare-media-cdn.tripadvisor.com/a.jpg'], ['product_code' => 'B', 'position' => 1]);
        $this->viatorTour(['image_url' => null], ['product_code' => 'C', 'position' => 2]);

        $html = $this->render();
        $this->assertSame(3, substr_count($html, '<article class="et-rz-card">'));
        $this->assertStringNotContainsString('et-rz-card__media', $html);
        $this->assertStringNotContainsString('evil', $html);
    }

    public function test_api_texts_are_escaped(): void
    {
        $this->viatorTour(['title' => 'Tour <script>alert(1)</script> & "Bootsfahrt"']);

        $html = $this->render();
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('<h3 class="et-rz-card__title">Tour &lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;Bootsfahrt&quot;</h3>', $html);
        $this->assertStringContainsString('alt="Tour &lt;script&gt;alert(1)&lt;/script&gt; &amp; &quot;Bootsfahrt&quot;"', $html);
    }

    public function test_viator_url_on_a_foreign_host_or_without_https_is_skipped(): void
    {
        $this->viatorTour(['url' => 'https://www.viator.com.evil.example/tours/x'], ['product_code' => 'A']);
        $this->viatorTour(['url' => 'http://www.viator.com/tours/x'], ['product_code' => 'B']);
        $this->viatorTour(['url' => 'https://shop.live.rc.viator.com/tours/x'], ['product_code' => 'C']);
        $this->viatorTour(['url' => null], ['product_code' => 'D']);

        $this->assertNull($this->render());
    }

    public function test_viator_sandbox_shop_is_allowed_while_the_sandbox_api_is_configured(): void
    {
        config(['services.viator.base_url' => 'https://api.sandbox.viator.com/partner']);
        $this->viatorTour(['url' => 'https://shop.live.rc.viator.com/tours/x?campaign=%7bet_campaign%7d']);

        $this->assertStringContainsString('href="https://shop.live.rc.viator.com/tours/x?campaign={et_campaign}"', $this->render());
    }

    public function test_viator_campaign_placeholder_is_decoded_and_the_rest_unchanged(): void
    {
        $this->viatorTour();

        $this->assertStringContainsString(
            'href="https://www.viator.com/tours/Corfu/Corfu-Old-Town-Walk/d958-12345P1?pid=P00012345&amp;mcid=42383&amp;medium=api&amp;campaign={et_campaign}"',
            $this->render(),
        );
    }

    public function test_gyg_tours_are_skipped_without_partner_id(): void
    {
        config(['services.gyg.partner_id' => null]);
        $this->manualGygTour();

        $this->assertNull($this->render());

        $this->viatorTour();
        $this->assertSame(1, substr_count($this->render(), '<article'));
    }

    public function test_a_skipped_card_leaves_its_place_to_the_next_active_tour(): void
    {
        config(['services.gyg.partner_id' => null]);
        $this->manualGygTour(attributes: ['position' => 1]);
        foreach ([2, 3, 4] as $position) {
            $this->viatorTour(['title' => "Tour {$position}"], ['position' => $position, 'product_code' => "{$position}P1"]);
        }

        $html = $this->render();

        $this->assertSame(3, substr_count($html, '<article'));
        $this->assertStringContainsString('Tour 4', $html);
    }

    public function test_shown_tours_and_the_alert_level_follow_the_rendered_cards(): void
    {
        $this->viatorTour(['title' => 'Erste'], ['position' => 1, 'product_code' => '1P1']);
        $unlinkable = $this->viatorTour(['title' => 'Ohne Link', 'url' => null], ['position' => 2, 'product_code' => '2P1']);
        $this->viatorTour(['title' => 'Dritte'], ['position' => 3, 'product_code' => '3P1']);

        $html = $this->render();
        $place = $this->place->fresh();
        app(TourAlertService::class)->update($place, 'de');

        $this->assertSame(2, substr_count($html, '<article'));
        $this->assertStringNotContainsString('Ohne Link', $html);
        $this->assertSame(['1P1', '3P1'], $place->shownTours(TravelSeason::Summer, 'de')->pluck('product_code')->all());
        $this->assertFalse($unlinkable->fresh()->isShown(TravelSeason::Summer, 'de'));
        $this->assertSame(TourAlertService::LEVEL_GAP, $place->fresh()->tour_alerts['summer.de'] ?? null);
    }

    public function test_gyg_tours_without_partner_id_are_neither_shown_nor_counted(): void
    {
        config(['services.gyg.partner_id' => null]);
        $gyg = $this->manualGygTour(attributes: ['position' => 1]);
        foreach ([2, 3, 4] as $position) {
            $this->viatorTour(['title' => "Tour {$position}"], ['position' => $position, 'product_code' => "{$position}P1"]);
        }

        $place = $this->place->fresh();
        app(TourAlertService::class)->update($place, 'de');

        $this->assertSame(['2P1', '3P1', '4P1'], $place->shownTours(TravelSeason::Summer, 'de')->pluck('product_code')->all());
        $this->assertFalse($gyg->fresh()->isShown(TravelSeason::Summer, 'de'));
        $this->assertSame(TourAlertService::LEVEL_NO_SPARE, $place->fresh()->tour_alerts['summer.de'] ?? null);
    }

    public function test_gyg_url_with_an_existing_query_gets_the_partner_parameters_appended(): void
    {
        $this->manualGygTour('https://www.getyourguide.com/corfu-l1234/boat-t123456/?ranking_uuid=abc');

        $this->assertStringContainsString(
            'href="https://www.getyourguide.com/corfu-l1234/boat-t123456/?ranking_uuid=abc&amp;partner_id=TESTPARTNER&amp;utm_medium=online_publisher&amp;cmp={et_campaign}"',
            $this->render(),
        );
    }

    public function test_gyg_url_on_a_foreign_host_is_skipped(): void
    {
        $this->manualGygTour('https://www.getyourguide.evil.example/t123456/', ['product_code' => 'A']);
        $this->manualGygTour('http://www.getyourguide.de/t123456/', ['product_code' => 'B']);

        $this->assertNull($this->render());
    }

    public function test_api_gyg_tour_with_full_content_is_rendered_without_image(): void
    {
        $this->placed(PlaceTour::factory()->active(), [
            'provider' => 'gyg',
            'product_code' => '777',
            'content' => ['de' => $this->viatorContent([
                'product_code' => '777',
                'image_url' => 'https://cdn.getyourguide.com/img/tour/abc/148.jpg',
                'url' => 'https://www.getyourguide.de/korfu-l1234/tour-t777/',
            ])],
        ]);

        $html = $this->render();
        $this->assertStringContainsString('<span class="et-rz-card__badge">GetYourGuide</span>', $html);
        $this->assertStringContainsString('ab 40 € pro Person', $html);
        $this->assertStringNotContainsString('<img', $html);
    }

    public function test_tour_without_title_is_skipped(): void
    {
        $this->viatorTour(['title' => null]);

        $this->assertNull($this->render());
    }
}
