<?php

namespace Tests\Feature;

use App\Enums\FactsTopic;
use App\Models\AccessibilityAttribute;
use App\Models\Attraction;
use App\Models\City;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AttractionFactsWidgetTest extends TestCase
{
    use RefreshDatabase;

    private const HOURS_ADDRESS_TRANSIT = ['opening_hours', 'address', 'transit'];

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-07-15 10:00:00');
    }

    /**
     * @param  list<string>  $days
     * @return array{days: list<string>, open_time: string, close_time: string}
     */
    private function slot(array $days, string $open, string $close): array
    {
        return ['days' => $days, 'open_time' => $open, 'close_time' => $close];
    }

    /**
     * @param  list<array<string, mixed>>  $timeSlots
     * @return array<string, mixed>
     */
    private function season(array $timeSlots, ?string $start = null, ?string $end = null, ?string $name = null): array
    {
        return [
            'name' => $name,
            'is_year_round' => $start === null,
            'start_date' => $start,
            'end_date' => $end,
            'time_slots' => $timeSlots,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeBareAttraction(array $attributes = []): Attraction
    {
        return Attraction::factory()->create(array_merge([
            'street' => null,
            'zip' => null,
            'latitude' => null,
            'longitude' => null,
            'place_id' => null,
            'website' => null,
            'en_website' => null,
            'manual_opening_hours' => null,
            'prices' => null,
        ], $attributes));
    }

    /**
     * @param  list<array<string, mixed>>  $seasons
     * @param  array<string, mixed>  $attributes
     */
    private function makeAttractionWithHours(array $seasons, array $attributes = []): Attraction
    {
        $attraction = $this->makeBareAttraction(array_merge(['manual_opening_hours' => $seasons], $attributes));
        $attraction->opening_hours = ['seasons' => $seasons];
        $attraction->en_opening_hours = ['seasons' => $seasons];

        return $attraction;
    }

    /**
     * @return array<string, mixed>
     */
    private function priceRow(mixed $amount, string $labelDe = 'Erwachsene', string $labelEn = 'Adults', bool $isFree = false): array
    {
        return [
            'id' => 'row-'.$labelDe,
            'label_de' => $labelDe,
            'label_en' => $labelEn,
            'amount' => $amount,
            'is_free' => $isFree,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function priceGroup(array $rows, ?string $start = null, ?string $end = null, string $nameDe = 'Saison', string $nameEn = 'Season'): array
    {
        return [
            'name_de' => $nameDe,
            'name_en' => $nameEn,
            'start_date' => $start,
            'end_date' => $end,
            'rows' => $rows,
        ];
    }

    /**
     * Expected two-column markup of the opening hours: days and times as pairs.
     *
     * @param  array<string, string>  $pairs
     */
    private function schedule(array $pairs): string
    {
        $spans = [];

        foreach ($pairs as $days => $time) {
            $spans[] = '<span class="am-facts-day">'.$days.'</span> <span class="am-facts-time">'.$time.'</span>';
        }

        return '<span class="am-facts-schedule">'.implode(' ', $spans).'</span>';
    }

    public function test_address_and_route_link(): void
    {
        $city = City::factory()->create(['name_de' => 'Łódź', 'name_en' => 'Lodz']);
        $attraction = $this->makeBareAttraction([
            'city_id' => $city->id,
            'street' => 'ul. Ogrodowa 15',
            'zip' => '91-065',
            'latitude' => 51.7787,
            'longitude' => 19.4475,
            'place_id' => 'ChIJabc',
        ]);

        $html = $attraction->generateFactsHtml('de');

        $this->assertStringContainsString('class="am-widget am-facts"', $html);
        $this->assertStringContainsString('<dt>Adresse</dt>', $html);
        $this->assertStringContainsString('ul. Ogrodowa 15, 91-065 Łódź', $html);
        $this->assertStringContainsString('https://www.google.com/maps/dir/?api=1&amp;destination=51.7787000%2C19.4475000&amp;destination_place_id=ChIJabc', $html);
        $this->assertStringContainsString('Route planen →', $html);
        $this->assertStringContainsString('Lodz', $attraction->generateFactsHtml('en'));
    }

    public function test_route_link_without_coordinates_uses_the_address(): void
    {
        $city = City::factory()->create(['name_de' => 'Łódź']);
        $attraction = $this->makeBareAttraction([
            'city_id' => $city->id,
            'street' => 'ul. Ogrodowa 15',
            'zip' => '91-065',
        ]);

        $html = $attraction->generateFactsHtml('de');

        $this->assertStringContainsString('destination='.rawurlencode('ul. Ogrodowa 15, 91-065 Łódź'), str_replace('+', '%20', $html));
        $this->assertStringNotContainsString('destination_place_id', $html);
    }

    public function test_groups_days_with_equal_times(): void
    {
        $attraction = $this->makeAttractionWithHours([$this->season([
            $this->slot(['tuesday', 'wednesday', 'thursday'], '09:00', '17:00'),
            $this->slot(['friday', 'saturday', 'sunday'], '11:00', '19:00'),
        ])]);

        $html = $attraction->generateFactsHtml('de');

        $this->assertStringContainsString('<dt>Öffnungszeiten</dt>', $html);
        $this->assertStringContainsString($this->schedule(['Mo' => 'geschlossen', 'Di–Do' => '9–17 Uhr', 'Fr–So' => '11–19 Uhr']), $html);
    }

    public function test_hours_stay_readable_as_plain_text(): void
    {
        $attraction = $this->makeAttractionWithHours([
            $this->season([
                $this->slot(['tuesday', 'wednesday', 'thursday'], '09:00', '17:00'),
                $this->slot(['friday', 'saturday', 'sunday'], '11:00', '19:00'),
            ], '04-01', '10-31', 'Sommer'),
        ]);

        $text = strip_tags($attraction->generateFactsHtml('de'));

        $this->assertStringContainsString('Sommer (01.04. - 31.10.) Mo geschlossen Di–Do 9–17 Uhr Fr–So 11–19 Uhr', $text);
    }

    public function test_non_consecutive_days_and_split_slots(): void
    {
        $attraction = $this->makeAttractionWithHours([$this->season([
            $this->slot(['monday', 'wednesday'], '09:00', '12:00'),
            $this->slot(['monday', 'wednesday'], '14:00', '18:00'),
        ])]);

        $html = $attraction->generateFactsHtml('de');

        $this->assertStringContainsString($this->schedule(['Mo, Mi' => '9–12, 14–18 Uhr', 'Di, Do–So' => 'geschlossen']), $html);
    }

    public function test_every_day_same_is_daily(): void
    {
        $attraction = $this->makeAttractionWithHours([$this->season([
            $this->slot(['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'], '09:00', '17:00'),
        ])]);

        $this->assertStringContainsString($this->schedule(['Täglich' => '9–17 Uhr']), $attraction->generateFactsHtml('de'));
        $this->assertStringContainsString($this->schedule(['Daily' => '9:00 AM–5:00 PM']), $attraction->generateFactsHtml('en'));
    }

    public function test_english_day_labels(): void
    {
        $attraction = $this->makeAttractionWithHours([$this->season([
            $this->slot(['tuesday', 'wednesday'], '09:00', '17:00'),
        ])]);

        $html = $attraction->generateFactsHtml('en');

        $this->assertStringContainsString('<dt>Opening hours</dt>', $html);
        $this->assertStringContainsString($this->schedule(['Mon, Thu–Sun' => 'closed', 'Tue–Wed' => '9:00 AM–5:00 PM']), $html);
    }

    public function test_all_closed_is_not_daily(): void
    {
        $attraction = $this->makeAttractionWithHours([$this->season([])]);

        $this->assertStringContainsString($this->schedule(['Mo–So' => 'geschlossen']), $attraction->generateFactsHtml('de'));
    }

    public function test_all_seasons_rendered_with_default_visible(): void
    {
        $attraction = $this->makeAttractionWithHours([
            $this->season([$this->slot(['monday'], '09:00', '17:00')], null, null),
            $this->season([$this->slot(['tuesday'], '10:00', '18:00')], '04-01', '10-31', 'Sommer'),
        ]);

        $html = $attraction->generateFactsHtml('de');

        $this->assertSame(2, substr_count($html, 'am-facts-season"') + substr_count($html, 'am-facts-season '));
        $this->assertSame(1, substr_count($html, 'am-facts-inactive'));
        $this->assertMatchesRegularExpression(
            '/<dd class="am-facts-season am-facts-inactive" data-season-start="04-01" data-season-end="10-31"><span class="am-facts-season-title">Sommer \(01\.04\. - 31\.10\.\)<\/span> <span class="am-facts-schedule">/',
            $html
        );
        $this->assertStringContainsString('<dd class="am-facts-season">'.$this->schedule(['Mo' => '9–17 Uhr', 'Di–So' => 'geschlossen']).'</dd>', $html);
    }

    public function test_default_visible_season_is_the_year_round_block_regardless_of_date(): void
    {
        Carbon::setTestNow('2026-07-15 10:00:00');
        $attraction = $this->makeAttractionWithHours([
            $this->season([$this->slot(['monday'], '09:00', '17:00')], null, null),
            $this->season([$this->slot(['tuesday'], '10:00', '18:00')], '04-01', '10-31', 'Sommer'),
        ]);

        $html = $attraction->generateFactsHtml('de');

        $this->assertStringContainsString('<dd class="am-facts-season">'.$this->schedule(['Mo' => '9–17 Uhr', 'Di–So' => 'geschlossen']).'</dd>', $html);
        $this->assertStringContainsString('<dd class="am-facts-season am-facts-inactive" data-season-start="04-01" data-season-end="10-31">', $html);
    }

    public function test_default_visible_season_is_the_first_block_when_all_seasons_are_dated(): void
    {
        Carbon::setTestNow('2026-12-15 10:00:00');
        $attraction = $this->makeAttractionWithHours([
            $this->season([$this->slot(['tuesday'], '10:00', '18:00')], '04-01', '10-31', 'Sommer'),
            $this->season([$this->slot(['monday'], '09:00', '17:00')], '11-01', '11-30', 'Herbst'),
        ]);

        $html = $attraction->generateFactsHtml('de');

        $this->assertStringContainsString('<dd class="am-facts-season" data-season-start="04-01" data-season-end="10-31">', $html);
        $this->assertStringContainsString('<dd class="am-facts-season am-facts-inactive" data-season-start="11-01" data-season-end="11-30">', $html);
    }

    public function test_facts_hours_html_does_not_depend_on_the_generation_date(): void
    {
        $withYearRound = $this->makeAttractionWithHours([
            $this->season([$this->slot(['monday'], '09:00', '17:00')], null, null),
            $this->season([$this->slot(['tuesday'], '10:00', '18:00')], '04-01', '10-31', 'Sommer'),
        ]);
        $onlyDated = $this->makeAttractionWithHours([
            $this->season([$this->slot(['tuesday'], '10:00', '18:00')], '04-01', '10-31', 'Sommer'),
            $this->season([$this->slot(['monday'], '09:00', '17:00')], '11-01', '03-31', 'Winter'),
        ]);

        Carbon::setTestNow('2026-01-10 10:00:00');
        $januaryYearRound = $withYearRound->generateFactsHtml('de');
        $januaryDated = $onlyDated->generateFactsHtml('de');

        Carbon::setTestNow('2026-07-10 10:00:00');
        $julyYearRound = $withYearRound->generateFactsHtml('de');
        $julyDated = $onlyDated->generateFactsHtml('de');

        $this->assertSame($januaryYearRound, $julyYearRound);
        $this->assertSame($januaryDated, $julyDated);
    }

    public function test_year_round_block_has_no_season_attributes_or_title(): void
    {
        $attraction = $this->makeAttractionWithHours([
            $this->season([$this->slot(['monday'], '09:00', '17:00')], null, null, 'Ganzjährig'),
        ]);

        $html = $attraction->generateFactsHtml('de');

        $this->assertStringNotContainsString('data-season-start', $html);
        $this->assertStringNotContainsString('am-facts-season-title', $html);
    }

    public function test_price_first_row_with_label_and_footer(): void
    {
        $attraction = $this->makeBareAttraction([
            'price_currency' => 'PLN',
            'price_footer' => 'Mittwochs frei',
            'prices' => [$this->priceGroup([$this->priceRow(30), $this->priceRow(15, 'Kinder', 'Children')])],
        ]);

        $html = $attraction->generateFactsHtml('de');

        $this->assertStringContainsString('<dt class="am-facts-price-label">Eintritt</dt>', $html);
        $this->assertStringContainsString('<dd class="am-facts-season"><strong>30,00 PLN</strong> Erwachsene</dd>', $html);
        $this->assertStringContainsString('<dd class="am-facts-note">Mittwochs frei</dd>', $html);
        $this->assertStringNotContainsString('Kinder', $html);
        $this->assertStringContainsString('Admission', $attraction->generateFactsHtml('en'));
    }

    public function test_free_price_row(): void
    {
        $attraction = $this->makeBareAttraction([
            'prices' => [$this->priceGroup([$this->priceRow(null, 'Erwachsene', 'Adults', true)])],
        ]);

        $this->assertStringContainsString('<strong>gratis</strong> Erwachsene', $attraction->generateFactsHtml('de'));
        $this->assertStringContainsString('<strong>free</strong> Adults', $attraction->generateFactsHtml('en'));
    }

    public function test_unusable_first_row_is_skipped(): void
    {
        $attraction = $this->makeBareAttraction([
            'price_currency' => 'PLN',
            'prices' => [$this->priceGroup([$this->priceRow(null, 'Leer'), $this->priceRow(12, 'Kinder', 'Children')])],
        ]);

        $html = $attraction->generateFactsHtml('de');

        $this->assertStringContainsString('<strong>12,00 PLN</strong> Kinder', $html);
        $this->assertStringNotContainsString('Leer', $html);
    }

    public function test_seasonal_price_groups(): void
    {
        $attraction = $this->makeBareAttraction([
            'price_currency' => 'PLN',
            'prices' => [
                $this->priceGroup([$this->priceRow(20)], '11-01', '03-31', 'Winter', 'Winter'),
                $this->priceGroup([$this->priceRow(30)], '04-01', '10-31', 'Sommer', 'Summer'),
            ],
        ]);

        $html = $attraction->generateFactsHtml('de');

        $this->assertStringContainsString('<dd class="am-facts-season" data-season-start="11-01" data-season-end="03-31"><strong>20,00 PLN</strong> Erwachsene</dd>', $html);
        $this->assertStringContainsString('<dd class="am-facts-season am-facts-inactive" data-season-start="04-01" data-season-end="10-31"><strong>30,00 PLN</strong> Erwachsene</dd>', $html);
    }

    public function test_website_footer_and_english(): void
    {
        $attraction = $this->makeBareAttraction([
            'name' => 'Muzeum',
            'en_name' => 'Museum',
            'website' => 'https://muzeum.example/pl',
            'en_website' => 'https://muzeum.example/en',
        ]);

        $de = $attraction->generateFactsHtml('de');
        $en = $attraction->generateFactsHtml('en');

        $this->assertStringContainsString('<span>Mehr Infos</span>', $de);
        $this->assertStringContainsString('href="https://muzeum.example/pl"', $de);
        $this->assertStringContainsString('Offizielle Webseite →', $de);
        $this->assertStringContainsString('aria-label="Offizielle Webseite von Muzeum (öffnet in neuem Tab)"', $de);
        $this->assertStringContainsString('<span>More info</span>', $en);
        $this->assertStringContainsString('href="https://muzeum.example/en"', $en);
        $this->assertStringContainsString('Official website →', $en);
        $this->assertStringContainsString('aria-label="Official website of Museum (opens in a new tab)"', $en);

        $attraction->en_website = null;

        $this->assertStringContainsString('href="https://muzeum.example/pl"', $attraction->generateFactsHtml('en'));
    }

    public function test_cells_without_data_are_omitted(): void
    {
        $attraction = $this->makeBareAttraction(['website' => 'https://muzeum.example']);

        $html = $attraction->generateFactsHtml('de');

        $this->assertStringNotContainsString('am-facts-grid', $html);
        $this->assertStringNotContainsString('am-facts-cell', $html);
        $this->assertStringContainsString('am-facts-more', $html);
    }

    public function test_empty_attraction_returns_null(): void
    {
        $city = City::factory()->create();
        $attraction = $this->makeBareAttraction(['city_id' => $city->id]);

        $this->assertNull($attraction->generateFactsHtml('de'));
        $this->assertNull($attraction->generateFactsHtml('en'));

        $attraction->generateWidgets();

        $this->assertSame('', $attraction->facts_html);
        $this->assertSame('', $attraction->en_facts_html);
    }

    public function test_escapes_text(): void
    {
        $attraction = $this->makeBareAttraction(['street' => '<script>alert(1)</script>']);

        $html = $attraction->generateFactsHtml('de');

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
    }

    public function test_change_is_detected(): void
    {
        Carbon::setTestNow('2026-11-14 10:00:00');
        $attraction = $this->makeAttractionWithHours(
            [$this->season([$this->slot(['monday'], '09:00', '17:00')])],
            ['street' => 'ul. Ogrodowa 15', 'transit_lines' => 'Tram 1', 'en_transit_lines' => 'Tram 1', 'facts_topics' => self::HOURS_ADDRESS_TRANSIT]
        );
        $attraction->generateWidgets();
        $attraction->save();
        $firstChange = $attraction->fresh()->facts_changed_at;

        Carbon::setTestNow('2026-11-14 12:00:00');
        $attraction = $attraction->fresh();
        $attraction->generateWidgets();

        $this->assertTrue($attraction->facts_changed_at->equalTo($firstChange));

        $attraction->street = 'ul. Piotrkowska 1';
        $attraction->generateWidgets();

        $this->assertTrue($attraction->facts_changed_at->equalTo(Carbon::parse('2026-11-14 12:00:00')));
    }

    public function test_widget_map_sends_the_facts_bar_as_widget_facts(): void
    {
        $this->assertSame(
            ['html' => 'facts_html', 'changed_at' => 'facts_changed_at', 'generator' => 'generateFactsBarHtml'],
            Attraction::widgetMap('de')['widget_facts']
        );
        $this->assertSame(
            ['html' => 'en_facts_html', 'changed_at' => 'en_facts_changed_at', 'generator' => 'generateFactsBarHtml'],
            Attraction::widgetMap('en')['widget_facts']
        );
    }

    public function test_price_without_label_shows_only_the_amount(): void
    {
        $attraction = $this->makeBareAttraction([
            'price_currency' => 'PLN',
            'prices' => [$this->priceGroup([['id' => 'r1', 'label_de' => null, 'label_en' => null, 'amount' => 30, 'is_free' => false]])],
        ]);

        $this->assertStringContainsString('<dd class="am-facts-season"><strong>30,00 PLN</strong></dd>', $attraction->generateFactsHtml('de'));
    }

    public function test_price_label_is_escaped(): void
    {
        $attraction = $this->makeBareAttraction([
            'price_currency' => 'PLN',
            'prices' => [$this->priceGroup([$this->priceRow(30, '<b>Erw</b>')])],
        ]);

        $this->assertStringContainsString('<strong>30,00 PLN</strong> &lt;b&gt;Erw&lt;/b&gt;', $attraction->generateFactsHtml('de'));
    }

    public function test_transit_cell_with_lines_stop_and_parking(): void
    {
        $attraction = $this->makeBareAttraction([
            'transit_lines' => 'U2, Bus 100',
            'transit_stop' => 'Zoologischer Garten',
            'parking' => 'Parkhaus am Zoo',
            'en_transit_lines' => 'U2, bus 100',
            'en_transit_stop' => 'Zoologischer Garten',
            'en_parking' => 'Car park at the zoo',
        ]);

        $this->assertStringContainsString(
            '<div class="am-facts-cell am-facts-transit"><dt>Anfahrt</dt><dd>U2, Bus 100</dd>'
            .'<dd class="am-facts-note">Haltestelle Zoologischer Garten</dd>'
            .'<dd class="am-facts-note">Parken: Parkhaus am Zoo</dd></div>',
            $attraction->generateFactsHtml('de')
        );
        $this->assertStringContainsString(
            '<div class="am-facts-cell am-facts-transit"><dt>Getting there</dt><dd>U2, bus 100</dd>'
            .'<dd class="am-facts-note">Stop Zoologischer Garten</dd>'
            .'<dd class="am-facts-note">Parking: Car park at the zoo</dd></div>',
            $attraction->generateFactsHtml('en')
        );
    }

    public function test_transit_cell_with_only_parking(): void
    {
        $attraction = $this->makeBareAttraction(['parking' => 'Großer Parkplatz', 'en_parking' => 'Large car park']);

        $this->assertStringContainsString(
            '<div class="am-facts-cell am-facts-transit"><dt>Anfahrt</dt><dd class="am-facts-note">Parken: Großer Parkplatz</dd></div>',
            $attraction->generateFactsHtml('de')
        );
    }

    public function test_transit_cell_has_no_language_fallback(): void
    {
        $attraction = $this->makeBareAttraction(['street' => 'Hardenbergplatz 8', 'transit_lines' => 'U2', 'parking' => 'Parkhaus']);

        $this->assertStringContainsString('am-facts-transit', $attraction->generateFactsHtml('de'));
        $this->assertStringNotContainsString('am-facts-transit', $attraction->generateFactsHtml('en'));
        $this->assertStringNotContainsString('Parkhaus', $attraction->generateFactsHtml('en'));
    }

    public function test_transit_cell_is_escaped_and_keeps_line_breaks(): void
    {
        $attraction = $this->makeBareAttraction(['transit_lines' => "U2\n<script>x</script>"]);

        $html = $attraction->generateFactsHtml('de');

        $this->assertStringContainsString('<dd>U2<br />'."\n".'&lt;script&gt;x&lt;/script&gt;</dd>', $html);
        $this->assertStringNotContainsString('<script>', $html);
    }

    public function test_stop_and_parking_keep_line_breaks(): void
    {
        $attraction = $this->makeBareAttraction([
            'transit_stop' => "Zoologischer Garten\n<b>Ausgang Nord</b>",
            'parking' => "Parkhaus am Zoo\nab 2 € pro Stunde",
        ]);

        $html = $attraction->generateFactsHtml('de');

        $this->assertStringContainsString('<dd class="am-facts-note">Haltestelle Zoologischer Garten<br />'."\n".'&lt;b&gt;Ausgang Nord&lt;/b&gt;</dd>', $html);
        $this->assertStringContainsString('<dd class="am-facts-note">Parken: Parkhaus am Zoo<br />'."\n".'ab 2 € pro Stunde</dd>', $html);
    }

    /**
     * Attraction with data for every topic in both languages.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function makeCompleteAttraction(array $attributes = []): Attraction
    {
        $attraction = $this->makeAttractionWithHours([$this->season([$this->slot(['monday'], '09:00', '17:00')])], array_merge([
            'name' => 'Zoo',
            'en_name' => 'Zoo',
            'street' => 'Hardenbergplatz 8',
            'website' => 'https://zoo.example/de',
            'en_website' => 'https://zoo.example/en',
            'email' => 'info@zoo.example',
            'price_currency' => 'EUR',
            'prices' => [$this->priceGroup([$this->priceRow(17)])],
            'transit_lines' => 'U2',
            'en_transit_lines' => 'U2',
            'rating_value' => 4.6,
            'rating_votes_count' => 1200,
        ], $attributes));
        $attraction->accessibilityAttributes()->attach(
            AccessibilityAttribute::factory()->create(['name_de' => 'Aufzug', 'name_en' => 'Lift'])
        );

        return $attraction->load('accessibilityAttributes');
    }

    public function test_bar_shows_the_three_chosen_topics_in_their_order(): void
    {
        $attraction = $this->makeCompleteAttraction(['facts_topics' => ['transit', 'address', 'rating']]);

        foreach (['de', 'en'] as $language) {
            $bar = $attraction->generateFactsBarHtml($language);

            $this->assertStringStartsWith('<div class="am-facts-bar"><section class="am-widget am-facts">', $bar, $language);
            $this->assertStringEndsWith('</section></div>', $bar, $language);
            $this->assertSame(3, substr_count($bar, 'class="am-facts-cell '), $language);
            $this->assertTrue(
                strpos($bar, 'am-facts-transit') < strpos($bar, 'am-facts-address')
                && strpos($bar, 'am-facts-address') < strpos($bar, 'am-facts-rating'),
                $language
            );
            $this->assertStringNotContainsString('am-facts-hours', $bar, $language);
            $this->assertStringNotContainsString('am-facts-price', $bar, $language);
            $this->assertStringContainsString('am-facts-more', $bar, $language);
        }
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function incompleteTopicCases(): array
    {
        return [
            'none' => [null],
            'empty' => [[]],
            'one' => [['address']],
            'four' => [['address', 'rating', 'contact', 'transit']],
            'duplicate' => [['address', 'address', 'rating']],
            'unknown' => [['address', 'rating', 'weather']],
            'gap' => [['address', null, 'rating']],
        ];
    }

    #[DataProvider('incompleteTopicCases')]
    public function test_without_two_or_three_different_topics_there_is_no_bar(mixed $topics): void
    {
        $attraction = $this->makeCompleteAttraction(['facts_topics' => $topics]);

        $this->assertNull($attraction->generateFactsBarHtml('de'));
        $this->assertNull($attraction->generateFactsBarHtml('en'));
    }

    public function test_two_topics_are_enough_for_a_bar(): void
    {
        $attraction = $this->makeCompleteAttraction(['facts_topics' => ['rating', 'address']]);

        foreach (['de', 'en'] as $language) {
            $bar = $attraction->generateFactsBarHtml($language);

            $this->assertSame(2, substr_count($bar, 'class="am-facts-cell '), $language);
            $this->assertLessThan(strpos($bar, 'am-facts-address'), strpos($bar, 'am-facts-rating'), $language);
        }
    }

    public function test_topic_without_data_gives_no_bar_and_is_reported_per_language(): void
    {
        $attraction = $this->makeCompleteAttraction([
            'facts_topics' => ['address', 'admission', 'transit'],
            'prices' => null,
            'en_transit_lines' => null,
        ]);

        $this->assertNull($attraction->generateFactsBarHtml('de'));
        $this->assertNull($attraction->generateFactsBarHtml('en'));
        $this->assertEquals([
            ['topic' => FactsTopic::Admission, 'language' => 'de'],
            ['topic' => FactsTopic::Admission, 'language' => 'en'],
            ['topic' => FactsTopic::Transit, 'language' => 'en'],
        ], $attraction->missingFactsTopics());
    }

    public function test_complete_topics_report_nothing_missing(): void
    {
        $attraction = $this->makeCompleteAttraction(['facts_topics' => ['address', 'opening_hours', 'admission']]);

        $this->assertSame([], $attraction->missingFactsTopics());
        $this->assertSame([], $attraction->missingFactsTopics(['contact', 'rating', 'accessibility']));
    }

    public function test_topics_can_be_given_for_the_preview(): void
    {
        $attraction = $this->makeCompleteAttraction(['facts_topics' => null]);

        $bar = $attraction->generateFactsBarHtml('de', ['contact', 'accessibility', 'opening_hours']);

        $this->assertStringContainsString('am-facts-contact', $bar);
        $this->assertStringContainsString('am-facts-accessibility', $bar);
        $this->assertStringContainsString('am-facts-hours', $bar);
        $this->assertNull($attraction->generateFactsBarHtml('de'));
    }

    public function test_contact_cell_with_website_and_email(): void
    {
        $attraction = $this->makeCompleteAttraction(['facts_topics' => ['contact', 'address', 'rating']]);

        $this->assertStringContainsString(
            '<div class="am-facts-cell am-facts-contact"><dt>Kontakt</dt>'
            .'<dd><a class="am-link" href="https://zoo.example/de" target="_blank" rel="noopener">zoo.example ↗</a></dd>'
            .'<dd><a class="am-link am-break" href="mailto:info@zoo.example">info@zoo.example</a></dd></div>',
            $attraction->generateFactsBarHtml('de')
        );
        $this->assertStringContainsString(
            '<div class="am-facts-cell am-facts-contact"><dt>Contact</dt>'
            .'<dd><a class="am-link" href="https://zoo.example/en" target="_blank" rel="noopener">zoo.example ↗</a></dd>',
            $attraction->generateFactsBarHtml('en')
        );
    }

    public function test_contact_without_website_and_email_is_missing(): void
    {
        $attraction = $this->makeCompleteAttraction(['website' => null, 'en_website' => null, 'email' => null]);

        $this->assertEquals([
            ['topic' => FactsTopic::Contact, 'language' => 'de'],
            ['topic' => FactsTopic::Contact, 'language' => 'en'],
        ], $attraction->missingFactsTopics(['contact', 'address', 'rating']));
    }

    public function test_rating_cell(): void
    {
        $attraction = $this->makeCompleteAttraction(['facts_topics' => ['rating', 'address', 'contact']]);
        $stars = str_repeat('<span class="am-star am-star-full">★</span>', 5);

        $this->assertStringContainsString(
            '<div class="am-facts-cell am-facts-rating"><dt>Bewertung</dt>'
            .'<dd><strong>4,6</strong> von 5 <span class="am-facts-stars" role="img" aria-label="4.6 / 5">'.$stars.'</span></dd></div>',
            $attraction->generateFactsBarHtml('de')
        );
        $this->assertStringContainsString(
            '<div class="am-facts-cell am-facts-rating"><dt>Rating</dt>'
            .'<dd><strong>4.6</strong> of 5 <span class="am-facts-stars" role="img" aria-label="4.6 / 5">'.$stars.'</span></dd></div>',
            $attraction->generateFactsBarHtml('en')
        );
    }

    public function test_rating_without_votes_is_missing(): void
    {
        $attraction = $this->makeCompleteAttraction(['rating_votes_count' => null]);

        $this->assertCount(2, $attraction->missingFactsTopics(['rating', 'address', 'contact']));
    }

    public function test_accessibility_cell_shows_three_features_and_the_rest_as_a_count(): void
    {
        $attraction = $this->makeCompleteAttraction(['facts_topics' => ['accessibility', 'address', 'contact']]);

        foreach ([['Rampe', 'Ramp'], ['Behindertengerechtes WC', 'Accessible toilet'], ['Parkplatz', 'Parking']] as [$de, $en]) {
            $attraction->accessibilityAttributes()->attach(AccessibilityAttribute::factory()->create(['name_de' => $de, 'name_en' => $en]));
        }

        $attraction->load('accessibilityAttributes');
        $de = $attraction->generateFactsBarHtml('de');
        $en = $attraction->generateFactsBarHtml('en');

        $this->assertStringContainsString('<div class="am-facts-cell am-facts-accessibility"><dt>Barrierefreiheit</dt>', $de);
        $this->assertSame(3, substr_count($de, '<dd class="am-facts-check"><span class="am-mark" aria-hidden="true">✓</span> '));
        $this->assertStringContainsString('<dd class="am-facts-check"><span class="am-mark" aria-hidden="true">✓</span> Aufzug</dd>', $de);
        $this->assertStringContainsString('<dd class="am-facts-note">+ 1 weitere</dd>', $de);
        $this->assertStringContainsString('<dt>Accessibility</dt>', $en);
        $this->assertStringContainsString('✓</span> Lift</dd>', $en);
        $this->assertStringContainsString('<dd class="am-facts-note">+ 1 more</dd>', $en);
    }

    public function test_accessibility_without_features_is_missing(): void
    {
        $attraction = $this->makeCompleteAttraction();
        $attraction->accessibilityAttributes()->detach();
        $attraction->load('accessibilityAttributes');

        $this->assertCount(2, $attraction->missingFactsTopics(['accessibility', 'address', 'contact']));
    }

    public function test_facts_topics_are_stored_as_a_list(): void
    {
        $attraction = $this->makeCompleteAttraction(['facts_topics' => ['rating', 'address', 'contact']]);

        $this->assertSame(['rating', 'address', 'contact'], $attraction->fresh()->facts_topics);
    }

    public function test_facts_widget_has_no_bar_marker(): void
    {
        $attraction = $this->makeCompleteAttraction(['facts_topics' => self::HOURS_ADDRESS_TRANSIT]);

        $this->assertStringStartsWith('<section class="am-widget am-facts">', $attraction->generateFactsHtml('de'));
    }

    public function test_choosing_topics_makes_the_bar_appear_as_a_change(): void
    {
        Carbon::setTestNow('2026-12-03 10:00:00');
        $attraction = $this->makeCompleteAttraction();
        $attraction->generateWidgets();
        $attraction->save();
        $attraction = $attraction->fresh();
        $this->assertSame('', $attraction->facts_html);

        Carbon::setTestNow('2026-12-03 12:00:00');
        $attraction->facts_topics = self::HOURS_ADDRESS_TRANSIT;
        $attraction->generateWidgets();

        $this->assertStringStartsWith('<div class="am-facts-bar"><section class="am-widget am-facts">', $attraction->facts_html);
        $this->assertTrue($attraction->facts_changed_at->equalTo(Carbon::parse('2026-12-03 12:00:00')));
    }

    public function test_unchanged_facts_bar_keeps_its_change_date(): void
    {
        Carbon::setTestNow('2026-12-03 10:00:00');
        $attraction = $this->makeCompleteAttraction(['facts_topics' => self::HOURS_ADDRESS_TRANSIT]);
        $attraction->generateWidgets();
        $attraction->save();
        $firstChange = $attraction->fresh()->facts_changed_at;

        Carbon::setTestNow('2026-12-03 12:00:00');
        $attraction = $attraction->fresh();
        $attraction->generateWidgets();

        $this->assertTrue($attraction->facts_changed_at->equalTo($firstChange));
    }
}
