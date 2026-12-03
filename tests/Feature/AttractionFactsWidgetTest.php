<?php

namespace Tests\Feature;

use App\Models\Attraction;
use App\Models\City;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AttractionFactsWidgetTest extends TestCase
{
    use RefreshDatabase;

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
        $this->assertStringContainsString('Mo geschlossen<br>Di–Do 9–17 Uhr<br>Fr–So 11–19 Uhr', $html);
    }

    public function test_non_consecutive_days_and_split_slots(): void
    {
        $attraction = $this->makeAttractionWithHours([$this->season([
            $this->slot(['monday', 'wednesday'], '09:00', '12:00'),
            $this->slot(['monday', 'wednesday'], '14:00', '18:00'),
        ])]);

        $html = $attraction->generateFactsHtml('de');

        $this->assertStringContainsString('Mo, Mi 9–12, 14–18 Uhr<br>Di, Do–So geschlossen', $html);
    }

    public function test_every_day_same_is_daily(): void
    {
        $attraction = $this->makeAttractionWithHours([$this->season([
            $this->slot(['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'], '09:00', '17:00'),
        ])]);

        $this->assertStringContainsString('Täglich 9–17 Uhr', $attraction->generateFactsHtml('de'));
        $this->assertStringContainsString('Daily 9:00 AM–5:00 PM', $attraction->generateFactsHtml('en'));
    }

    public function test_english_day_labels(): void
    {
        $attraction = $this->makeAttractionWithHours([$this->season([
            $this->slot(['tuesday', 'wednesday'], '09:00', '17:00'),
        ])]);

        $html = $attraction->generateFactsHtml('en');

        $this->assertStringContainsString('<dt>Opening hours</dt>', $html);
        $this->assertStringContainsString('Mon, Thu–Sun closed', $html);
        $this->assertStringContainsString('Tue–Wed 9:00 AM–5:00 PM', $html);
    }

    public function test_all_closed_is_not_daily(): void
    {
        $attraction = $this->makeAttractionWithHours([$this->season([])]);

        $this->assertStringContainsString('Mo–So geschlossen', $attraction->generateFactsHtml('de'));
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
            '/<dd class="am-facts-season am-facts-inactive" data-season-start="04-01" data-season-end="10-31"><span class="am-facts-season-title">Sommer \(01\.04\. - 31\.10\.\)<\/span><br>/',
            $html
        );
        $this->assertMatchesRegularExpression('/<dd class="am-facts-season">Mo 9–17 Uhr/', $html);
    }

    public function test_default_visible_season_is_the_year_round_block_regardless_of_date(): void
    {
        Carbon::setTestNow('2026-07-15 10:00:00');
        $attraction = $this->makeAttractionWithHours([
            $this->season([$this->slot(['monday'], '09:00', '17:00')], null, null),
            $this->season([$this->slot(['tuesday'], '10:00', '18:00')], '04-01', '10-31', 'Sommer'),
        ]);

        $html = $attraction->generateFactsHtml('de');

        $this->assertStringContainsString('<dd class="am-facts-season">Mo 9–17 Uhr', $html);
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
        $this->assertStringContainsString('<dd class="am-facts-season">30,00 PLN (Erwachsene)</dd>', $html);
        $this->assertStringContainsString('<dd class="am-facts-note">Mittwochs frei</dd>', $html);
        $this->assertStringNotContainsString('Kinder', $html);
        $this->assertStringContainsString('Admission', $attraction->generateFactsHtml('en'));
    }

    public function test_free_price_row(): void
    {
        $attraction = $this->makeBareAttraction([
            'prices' => [$this->priceGroup([$this->priceRow(null, 'Erwachsene', 'Adults', true)])],
        ]);

        $this->assertStringContainsString('gratis (Erwachsene)', $attraction->generateFactsHtml('de'));
        $this->assertStringContainsString('free (Adults)', $attraction->generateFactsHtml('en'));
    }

    public function test_unusable_first_row_is_skipped(): void
    {
        $attraction = $this->makeBareAttraction([
            'price_currency' => 'PLN',
            'prices' => [$this->priceGroup([$this->priceRow(null, 'Leer'), $this->priceRow(12, 'Kinder', 'Children')])],
        ]);

        $html = $attraction->generateFactsHtml('de');

        $this->assertStringContainsString('12,00 PLN (Kinder)', $html);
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

        $this->assertStringContainsString('<dd class="am-facts-season" data-season-start="11-01" data-season-end="03-31">20,00 PLN (Erwachsene)</dd>', $html);
        $this->assertStringContainsString('<dd class="am-facts-season am-facts-inactive" data-season-start="04-01" data-season-end="10-31">30,00 PLN (Erwachsene)</dd>', $html);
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

        $this->assertStringContainsString('<span>Mehr Info</span>', $de);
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
        $attraction = $this->makeBareAttraction(['street' => 'ul. Ogrodowa 15']);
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

    public function test_widget_map_contains_facts(): void
    {
        $this->assertSame(
            ['html' => 'facts_html', 'changed_at' => 'facts_changed_at', 'generator' => 'generateFactsHtml'],
            Attraction::widgetMap('de')['widget_facts']
        );
        $this->assertSame(
            ['html' => 'en_facts_html', 'changed_at' => 'en_facts_changed_at', 'generator' => 'generateFactsHtml'],
            Attraction::widgetMap('en')['widget_facts']
        );
    }
}
