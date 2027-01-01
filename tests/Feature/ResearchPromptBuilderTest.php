<?php

namespace Tests\Feature;

use App\Enums\TravelSeason;
use App\Models\ClimateNormal;
use App\Models\Country;
use App\Models\Place;
use App\Services\ResearchPromptBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResearchPromptBuilderTest extends TestCase
{
    use RefreshDatabase;

    private function korfu(bool $withSea = true): Place
    {
        return Place::factory()->create([
            'key' => 'korfu',
            'name_de' => 'Korfu',
            'name_en' => 'Corfu',
            'country_id' => Country::factory()->create(['name_de' => 'Griechenland', 'name_en' => 'Greece']),
            'sea_lat' => $withSea ? 39.6 : null,
            'sea_lon' => $withSea ? 19.95 : null,
        ]);
    }

    /**
     * @param  list<int>  $months
     */
    private function withClimate(Place $place, array $months = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12], ?float $sea = 16.1): void
    {
        foreach ($months as $month) {
            $place->climateNormals()->create([
                'period' => ClimateNormal::PERIOD_RECENT, 'month' => $month, 'year_from' => 2022, 'year_to' => 2026,
                'temp_max' => 12.6, 'temp_min' => 9.0, 'precip_mm' => 184.2, 'rain_days' => 15.4, 'sea_temp' => $sea, 'missing_years' => [],
            ]);
            $place->climateNormals()->create([
                'period' => ClimateNormal::PERIOD_REFERENCE, 'month' => $month, 'year_from' => 1991, 'year_to' => 2020,
                'temp_max' => 11.7, 'temp_min' => 8.2, 'precip_mm' => 143.0, 'rain_days' => 13.0, 'sea_temp' => $sea === null ? null : 15.4, 'missing_years' => [],
            ]);
        }
    }

    private function build(Place $place, string $language = 'de', ?array $seasons = null, int $year = 2027, bool $withRatings = true): string
    {
        return app(ResearchPromptBuilder::class)->build($place->fresh(), $language, $seasons ?? TravelSeason::cases(), $year, $withRatings);
    }

    public function test_prompt_names_place_country_language_pages_and_year(): void
    {
        $prompt = $this->build($this->korfu());

        $this->assertStringContainsString('- Ort: Korfu', $prompt);
        $this->assertStringContainsString('- Land: Griechenland', $prompt);
        $this->assertStringContainsString('- Sprache der Seite: DE', $prompt);
        $this->assertStringContainsString('- Seiten: Übersicht, Frühling, Sommer, Herbst, Winter', $prompt);
        $this->assertStringContainsString('- Reisejahr: 2027', $prompt);
    }

    public function test_english_prompt_uses_the_english_names(): void
    {
        $prompt = $this->build($this->korfu(), 'en');

        $this->assertStringContainsString('- Ort: Corfu', $prompt);
        $this->assertStringContainsString('- Land: Greece', $prompt);
        $this->assertStringContainsString('- Sprache der Seite: EN', $prompt);
    }

    public function test_climate_values_are_listed_per_month_with_both_periods(): void
    {
        $place = $this->korfu();
        $this->withClimate($place);

        $prompt = $this->build($place);

        $this->assertStringContainsString('| Januar | 12,6 (11,7) | 9,0 (8,2) | 16,1 (15,4) | 184 (143) | 15 (13) |', $prompt);
        $this->assertStringContainsString('Erste Zahl: Mittel 2022–2026, in Klammern: Mittel 1991–2020', $prompt);
        $this->assertStringNotContainsString('Fehlende Klimawerte', $prompt);
        $this->assertStringContainsString("Ausnahme Klimawerte: Temperaturen (Luft und Wasser), Niederschlag und\n   Regentage aus der Tabelle oben gelten als belegt.", $prompt);
    }

    public function test_without_sea_point_there_is_no_water_column_and_nothing_is_reported_missing(): void
    {
        $place = $this->korfu(withSea: false);
        $this->withClimate($place, sea: null);

        $prompt = $this->build($place);

        $this->assertStringContainsString('| Monat | Tag °C | Nacht °C | Niederschlag mm | Regentage |', $prompt);
        $this->assertStringNotContainsString('Fehlende Klimawerte', $prompt);
    }

    public function test_without_sea_point_the_prompt_says_why_water_temperature_is_missing(): void
    {
        $place = $this->korfu(withSea: false);
        $this->withClimate($place, sea: null);

        $prompt = $this->build($place);

        $this->assertStringContainsString('Quelle: Copernicus ERA5-Land (Luft, Niederschlag), je Monat.', $prompt);
        $this->assertStringNotContainsString('ERA5 (Wasser)', $prompt);
        $this->assertStringContainsString('Wassertemperatur: Für diesen Ort ist kein Meerpunkt hinterlegt', $prompt);
    }

    public function test_with_sea_point_the_source_names_the_water_data_and_no_sea_note_appears(): void
    {
        $place = $this->korfu();
        $this->withClimate($place);

        $prompt = $this->build($place);

        $this->assertStringContainsString('Quelle: Copernicus ERA5-Land (Luft, Niederschlag) und ERA5 (Wasser), je Monat.', $prompt);
        $this->assertStringNotContainsString('kein Meerpunkt hinterlegt', $prompt);
    }

    public function test_without_sea_point_and_climate_data_the_sea_note_still_appears(): void
    {
        $prompt = $this->build($this->korfu(withSea: false));

        $this->assertStringContainsString('Klimawerte: keine vorhanden.', $prompt);
        $this->assertStringContainsString('Wassertemperatur: Für diesen Ort ist kein Meerpunkt hinterlegt', $prompt);
    }

    public function test_missing_climate_values_are_named_and_asked_for_first(): void
    {
        $place = $this->korfu();
        $this->withClimate($place, [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11], null);

        $prompt = $this->build($place);

        $this->assertStringContainsString('Fehlende Klimawerte: Dezember (alle Werte); Januar–November: Wasser', $prompt);
        $this->assertStringContainsString('Frage zuerst nach den fehlenden Klimawerten', $prompt);
        $this->assertStringContainsString('| Dezember | – | – | – | – | – |', $prompt);
    }

    public function test_without_any_climate_data_the_prompt_asks_for_it_instead_of_a_table(): void
    {
        $prompt = $this->build($this->korfu());

        $this->assertStringContainsString('Klimawerte: keine vorhanden.', $prompt);
        $this->assertStringContainsString('Frage zuerst nach den fehlenden Klimawerten', $prompt);
        $this->assertStringNotContainsString('| Monat |', $prompt);
    }

    public function test_existing_ratings_and_events_are_handed_over_for_checking(): void
    {
        $place = $this->korfu();
        $place->months()->where('month', 6)->update(['rating_weather' => 'green', 'rating_swim' => 'yellow', 'crowds' => 'mittel']);
        $place->months()->where('month', 7)->update(['rating_weather' => 'green']);
        $place->events()->create(['date_start' => '2027-04-18', 'date_end' => '2027-04-20', 'title_de' => 'Orthodoxe Ostern', 'title_en' => 'Orthodox Easter']);

        $prompt = $this->build($place);

        $this->assertStringContainsString('- Juni: Wetter grün, Baden gelb, Andrang mittel', $prompt);
        $this->assertStringNotContainsString('- Juli:', $prompt);
        $this->assertStringContainsString('- 18.04.2027–20.04.2027: Orthodoxe Ostern / Orthodox Easter', $prompt);
        $this->assertStringContainsString('nur prüfen und ergänzen', $prompt);
    }

    public function test_unrated_months_count_as_no_ratings(): void
    {
        $prompt = $this->build($this->korfu());

        $this->assertStringContainsString("Monatsbewertungen:\n- keine\n", $prompt);
    }

    public function test_only_the_chosen_pages_get_their_field_sections(): void
    {
        $overviewOnly = $this->build($this->korfu(), seasons: [TravelSeason::Overview]);

        $this->assertStringContainsString('### B. Übersichtsseite', $overviewOnly);
        $this->assertStringNotContainsString('### C. Jahreszeiten-Seiten', $overviewOnly);

        $autumn = $this->build(Place::query()->first(), seasons: [TravelSeason::Autumn]);

        $this->assertStringNotContainsString('### B. Übersichtsseite', $autumn);
        $this->assertStringContainsString('### C. Jahreszeiten-Seiten: Herbst (September–November)', $autumn);
    }

    public function test_prompt_keeps_the_source_rule(): void
    {
        $prompt = $this->build($this->korfu());

        $this->assertStringContainsString('Jede Zahl braucht eine Quelle.', $prompt);
        $this->assertStringContainsString('`et_verdict`', $prompt);
    }

    public function test_prompt_hands_over_place_key_and_language_code_for_the_import(): void
    {
        $prompt = $this->build($this->korfu(), 'en');

        $this->assertStringContainsString('- Ortsschlüssel: korfu', $prompt);
        $this->assertStringContainsString('"place": "korfu"', $prompt);
        $this->assertStringContainsString('"language": "en"', $prompt);
    }

    public function test_import_section_asks_for_a_travelworker_block_and_one_block_per_page(): void
    {
        $prompt = $this->build($this->korfu(), seasons: [TravelSeason::Overview, TravelSeason::Autumn]);

        $this->assertStringContainsString('### E. Import', $prompt);
        $this->assertStringContainsString('"target": "travelworker"', $prompt);
        $this->assertStringContainsString('"year": 2027', $prompt);
        $this->assertStringContainsString('"season": "overview"', $prompt);
        $this->assertStringContainsString('"season": "autumn"', $prompt);
        $this->assertStringNotContainsString('"season": "spring"', $prompt);
        $this->assertSame(2, substr_count($prompt, '"target": "wordpress"'));
    }

    public function test_without_part_a_neither_ratings_nor_the_travelworker_block_are_asked_for(): void
    {
        $prompt = $this->build($this->korfu(), 'en', withRatings: false);

        $this->assertStringNotContainsString('### A. Daten für Travelworker', $prompt);
        $this->assertStringNotContainsString('"target": "travelworker"', $prompt);
        $this->assertStringContainsString('Teil A entfällt', $prompt);
        $this->assertStringContainsString('"target": "wordpress"', $prompt);
    }

    public function test_texts_go_into_the_json_and_the_report_only_holds_sources_and_notes(): void
    {
        $prompt = $this->build($this->korfu());

        $this->assertStringContainsString('Die Texte stehen nur im JSON', $prompt);
        $this->assertStringContainsString('je Codeblock genau ein JSON-Objekt', $prompt);
    }

    public function test_prompt_contains_the_traffic_light_rules_and_the_exception_rule(): void
    {
        $prompt = $this->build($this->korfu());

        $this->assertStringContainsString('Wetter grün: Tag 18–30 °C, höchstens 6 Regentage und höchstens 80 mm', $prompt);
        $this->assertStringContainsString('Wetter rot: Tag unter 14 °C oder über 33 °C, mindestens 12 Regentage oder mindestens 150 mm', $prompt);
        $this->assertStringContainsString('Baden grün ab 23 °C Wasser, gelb 20–22,9 °C, rot unter 20 °C', $prompt);
        $this->assertStringContainsString('Ruhig unter 25 %, mittel 25–74 %, voll ab 75 %', $prompt);
        $this->assertStringContainsString('Monat, Wert nach Regel, gewählter Wert, Grund', $prompt);
    }

    public function test_prompt_contains_the_rules_for_reader_texts(): void
    {
        $prompt = $this->build($this->korfu());

        $this->assertStringContainsString('Passagier- und Übernachtungszahlen', $prompt);
        $this->assertStringContainsString('Höchstens 10 Events', $prompt);
        $this->assertStringContainsString('ohne Backslash', $prompt);
    }

    public function test_page_blocks_list_only_the_fields_of_their_page_type_and_leave_out_locked_fields(): void
    {
        $overview = $this->build($this->korfu(), seasons: [TravelSeason::Overview]);
        $overviewImport = substr($overview, strpos($overview, '### E. Import'));

        $this->assertStringContainsString('"et_season_cards"', $overviewImport);
        $this->assertStringContainsString('"et_travel_types"', $overviewImport);
        $this->assertStringNotContainsString('"et_packing"', $overviewImport);
        $this->assertStringNotContainsString('"et_further_reading"', $overviewImport);
        $this->assertStringNotContainsString('"et_intro_experience"', $overviewImport);
        $this->assertStringNotContainsString('"experience"', $overviewImport);

        $autumn = $this->build(Place::query()->first(), seasons: [TravelSeason::Autumn]);
        $autumnImport = substr($autumn, strpos($autumn, '### E. Import'));

        $this->assertStringContainsString('"et_packing"', $autumnImport);
        $this->assertStringContainsString('"et_topic"', $autumnImport);
        $this->assertStringContainsString('"et_tours_intro"', $autumnImport);
        $this->assertStringNotContainsString('"et_season_cards"', $autumnImport);
        $this->assertStringNotContainsString('"tip_label"', $autumnImport);
        $this->assertStringNotContainsString('"rows"', substr($autumnImport, strpos($autumnImport, '"et_hotels"'), 120));
    }

    /**
     * Korfu-like monthly values: [Tag, Nacht, Wasser, Niederschlag, Regentage] for months 1–12.
     */
    private function withVariedClimate(Place $place): void
    {
        $values = [
            1 => [12.6, 6.1, 16.1, 184.2, 15.4], 2 => [13.4, 6.3, 15.4, 150.0, 13.0], 3 => [14.1, 7.5, 15.5, 120.0, 11.0],
            4 => [17.0, 9.8, 17.0, 80.0, 9.0], 5 => [20.4, 13.0, 19.8, 45.0, 6.0], 6 => [25.9, 17.2, 23.5, 15.0, 2.0],
            7 => [28.6, 19.5, 25.9, 8.4, 1.0], 8 => [28.8, 19.9, 26.4, 20.0, 2.0], 9 => [25.1, 17.0, 25.7, 90.0, 6.0],
            10 => [21.0, 13.9, 23.1, 160.0, 11.0], 11 => [16.9, 10.5, 20.6, 297.3, 14.0], 12 => [14.0, 7.7, 18.0, 169.4, 14.6],
        ];

        foreach ($values as $month => [$day, $night, $sea, $precip, $rain]) {
            $place->climateNormals()->create([
                'period' => ClimateNormal::PERIOD_RECENT, 'month' => $month, 'year_from' => 2021, 'year_to' => 2026,
                'temp_max' => $day, 'temp_min' => $night, 'precip_mm' => $precip, 'rain_days' => $rain, 'sea_temp' => $sea, 'missing_years' => [],
            ]);
            $place->climateNormals()->create([
                'period' => ClimateNormal::PERIOD_REFERENCE, 'month' => $month, 'year_from' => 1991, 'year_to' => 2020,
                'temp_max' => $day - 1, 'temp_min' => $night - 1, 'precip_mm' => $precip + 30, 'rain_days' => $rain, 'sea_temp' => $sea - 0.5, 'missing_years' => [],
            ]);
        }
    }

    public function test_climate_summary_gives_season_ranges_from_the_recent_values(): void
    {
        $place = $this->korfu();
        $this->withVariedClimate($place);

        $prompt = $this->build($place);

        $this->assertStringContainsString('### Klima-Zusammenfassung (aus der Tabelle berechnet)', $prompt);
        $this->assertStringContainsString('- Frühling (März–Mai): Tag 14,1–20,4 °C, Nacht 7,5–13,0 °C, Wasser 15,5–19,8 °C, Niederschlag 45–120 mm, Regentage 6–11', $prompt);
        $this->assertStringContainsString('- Sommer (Juni–August): Tag 25,9–28,8 °C, Nacht 17,2–19,9 °C, Wasser 23,5–26,4 °C, Niederschlag 8–20 mm, Regentage 1–2', $prompt);
        $this->assertStringContainsString('- Winter (Dezember–Februar): Tag 12,6–14,0 °C', $prompt);
    }

    public function test_climate_summary_names_extreme_months_and_the_swim_season(): void
    {
        $place = $this->korfu();
        $this->withVariedClimate($place);

        $prompt = $this->build($place);

        $this->assertStringContainsString('- Nassester Monat: November (297 mm), danach Januar (184 mm). Trockenster Monat: Juli (8 mm).', $prompt);
        $this->assertStringContainsString('- Wärmster Monat: August (Tag 28,8 °C). Kältester Monat: Januar (Tag 12,6 °C).', $prompt);
        $this->assertStringContainsString('- Wasser ab 23 °C (Baden grün): Juni–Oktober. 20–22,9 °C (Baden gelb): November.', $prompt);
    }

    public function test_climate_summary_leaves_out_water_without_sea_point(): void
    {
        $place = $this->korfu(withSea: false);
        $this->withClimate($place, sea: null);

        $prompt = $this->build($place);

        $this->assertStringContainsString('- Frühling (März–Mai): Tag 12,6–12,6 °C, Nacht 9,0–9,0 °C, Niederschlag 184–184 mm, Regentage 15–15', $prompt);
        $this->assertStringNotContainsString('Baden grün): ', $prompt);
    }

    public function test_without_climate_data_there_is_no_summary(): void
    {
        $prompt = $this->build($this->korfu());

        $this->assertStringNotContainsString('### Klima-Zusammenfassung', $prompt);
    }

    public function test_prompt_contains_no_concrete_climate_number_as_example(): void
    {
        $place = $this->korfu();
        $this->withVariedClimate($place);

        $prompt = $this->build($place);

        $this->assertStringNotContainsString('195 mm', $prompt);
        $this->assertStringContainsString('Beispielzahlen in diesem Prompt sind nie Werte des Orts', $prompt);
        $this->assertStringContainsString('Spannen, Superlative (nassester, wärmster Monat usw.) und Badezeiten nimmst du nur aus der Klima-Zusammenfassung', $prompt);
    }

    public function test_texts_must_follow_the_traffic_lights_and_month_comments_carry_no_climate_numbers(): void
    {
        $prompt = $this->build($this->korfu());

        $this->assertStringContainsString('Texte folgen den Ampeln: grün = gut, gelb = bedingt, rot = schlecht.', $prompt);
        $this->assertStringContainsString('In `et_season_cards` und im `comment` der Monatsübersicht stehen keine Klimazahlen', $prompt);
    }

    public function test_prompt_asks_for_a_self_check_of_climate_numbers_before_the_import(): void
    {
        $prompt = $this->build($this->korfu());

        $this->assertStringContainsString('Prüfliste Klimazahlen', $prompt);
        $this->assertLessThan(strpos($prompt, '### E. Import'), strpos($prompt, 'Prüfliste Klimazahlen'));
    }
}
