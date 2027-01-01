<?php

namespace Tests\Feature;

use App\Enums\Crowds;
use App\Enums\TrafficLight;
use App\Exceptions\ResearchImportException;
use App\Models\Place;
use App\Services\ResearchImporter;
use App\Services\ResearchImportResult;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ResearchImporterTest extends TestCase
{
    use RefreshDatabase;

    private function korfu(): Place
    {
        return Place::factory()->create(['key' => 'korfu']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function block(array $overrides = []): string
    {
        return (string) json_encode(array_merge([
            'target' => 'travelworker',
            'place' => 'korfu',
            'year' => 2027,
            'months' => [
                ['month' => 1, 'weather' => 'red', 'swim' => 'red', 'crowds' => 'ruhig'],
                ['month' => 8, 'weather' => 'green', 'swim' => 'green', 'crowds' => 'voll'],
            ],
            'events' => [
                ['title_de' => 'Ostern auf Korfu', 'title_en' => 'Orthodox Easter in Corfu', 'start' => '2027-04-24', 'end' => '2027-05-03'],
            ],
        ], $overrides), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    private function pageBlock(): string
    {
        return (string) json_encode(['target' => 'wordpress', 'place' => 'korfu', 'language' => 'de', 'season' => 'autumn', 'fields' => ['et_verdict' => '<strong>Herbst</strong> {lohnt}']]);
    }

    private function import(Place $place, string $text): ResearchImportResult
    {
        return app(ResearchImporter::class)->import($place, $text);
    }

    public function test_a_single_block_sets_ratings_and_creates_events(): void
    {
        $place = $this->korfu();

        $result = $this->import($place, $this->block());

        $january = $place->months()->where('month', 1)->sole();
        $this->assertSame(TrafficLight::Red, $january->rating_weather);
        $this->assertSame(TrafficLight::Red, $january->rating_swim);
        $this->assertSame(Crowds::Quiet, $january->crowds);
        $this->assertSame(Crowds::Busy, $place->months()->where('month', 8)->sole()->crowds);

        $event = $place->events()->sole();
        $this->assertSame('Ostern auf Korfu', $event->title_de);
        $this->assertSame('Orthodox Easter in Corfu', $event->title_en);
        $this->assertSame('2027-04-24', $event->date_start->toDateString());
        $this->assertSame('2027-05-03', $event->date_end->toDateString());

        $this->assertSame(6, $result->valuesSet);
        $this->assertSame(0, $result->valuesSkipped);
        $this->assertSame(['24.04.2027: Ostern auf Korfu'], $result->eventsCreated);
    }

    public function test_the_travelworker_block_is_taken_from_the_whole_import_section(): void
    {
        $place = $this->korfu();
        $section = "### E. Import\n\n```json\n".$this->block()."\n```\n\n```json\n".$this->pageBlock()."\n```\n";

        $this->import($place, $section);

        $this->assertSame(TrafficLight::Green, $place->months()->where('month', 8)->sole()->rating_weather);
        $this->assertSame(1, $place->events()->count());
    }

    public function test_existing_ratings_stay_and_only_empty_values_are_filled(): void
    {
        $place = $this->korfu();
        $place->months()->where('month', 1)->update(['rating_weather' => 'yellow']);

        $result = $this->import($place, $this->block());

        $january = $place->months()->where('month', 1)->sole();
        $this->assertSame(TrafficLight::Yellow, $january->rating_weather);
        $this->assertSame(TrafficLight::Red, $january->rating_swim);
        $this->assertSame(5, $result->valuesSet);
        $this->assertSame(1, $result->valuesSkipped);
    }

    public function test_missing_values_stay_open(): void
    {
        $place = $this->korfu();

        $this->import($place, $this->block(['months' => [['month' => 3, 'weather' => 'yellow', 'swim' => null]]]));

        $march = $place->months()->where('month', 3)->sole();
        $this->assertSame(TrafficLight::Yellow, $march->rating_weather);
        $this->assertNull($march->rating_swim);
        $this->assertNull($march->crowds);
    }

    public function test_an_event_with_the_same_start_and_german_title_is_not_created_twice(): void
    {
        $place = $this->korfu();
        $place->events()->create(['date_start' => '2027-04-24', 'date_end' => '2027-04-26', 'title_de' => 'Ostern auf Korfu']);

        $result = $this->import($place, $this->block());

        $this->assertSame(1, $place->events()->count());
        $this->assertSame([], $result->eventsCreated);
        $this->assertSame(1, $result->eventsSkipped);
    }

    public function test_a_second_import_changes_nothing(): void
    {
        $place = $this->korfu();
        $this->import($place, $this->block());

        $result = $this->import($place, $this->block());

        $this->assertSame(0, $result->valuesSet);
        $this->assertSame(6, $result->valuesSkipped);
        $this->assertSame(1, $place->events()->count());
    }

    public function test_invalid_values_and_months_are_skipped_and_reported(): void
    {
        $place = $this->korfu();

        $result = $this->import($place, $this->block(['months' => [
            ['month' => 2, 'weather' => 'orange', 'swim' => 'red', 'crowds' => 'hoch'],
            ['month' => 13, 'weather' => 'green'],
        ]]));

        $february = $place->months()->where('month', 2)->sole();
        $this->assertNull($february->rating_weather);
        $this->assertSame(TrafficLight::Red, $february->rating_swim);
        $this->assertNull($february->crowds);
        $this->assertSame(1, $result->valuesSet);
        $this->assertContains('Februar: Wetter „orange“ ist ungültig.', $result->problems);
        $this->assertContains('Februar: Andrang „hoch“ ist ungültig.', $result->problems);
        $this->assertContains('Monat „13“ ist ungültig.', $result->problems);
    }

    public function test_events_with_invalid_dates_are_skipped_and_reported(): void
    {
        $place = $this->korfu();

        $result = $this->import($place, $this->block(['events' => [
            ['title_de' => 'Falsches Jahr', 'start' => '2026-08-01', 'end' => '2026-08-02'],
            ['title_de' => 'Ende vor Beginn', 'start' => '2027-08-05', 'end' => '2027-08-01'],
            ['title_de' => 'Kein Datum', 'start' => '1. August', 'end' => '2027-08-01'],
            ['title_de' => '', 'start' => '2027-08-01', 'end' => '2027-08-01'],
            ['title_de' => 'Passt', 'start' => '2027-12-28', 'end' => '2028-01-02'],
        ]]));

        $this->assertSame(['Passt'], $place->events()->pluck('title_de')->all());
        $this->assertContains('Event „Falsches Jahr“: Beginn liegt nicht im Reisejahr 2027.', $result->problems);
        $this->assertContains('Event „Ende vor Beginn“: Ende liegt vor dem Beginn.', $result->problems);
        $this->assertContains('Event „Kein Datum“: Datum ist ungültig.', $result->problems);
        $this->assertContains('Event ohne Titel (DE) übersprungen.', $result->problems);
    }

    public function test_a_block_for_another_place_saves_nothing(): void
    {
        $place = $this->korfu();

        $this->expectExceptionObject(new ResearchImportException('Der Block gehört zum Ort „kreta“, nicht zu „korfu“.'));

        try {
            $this->import($place, $this->block(['place' => 'kreta']));
        } finally {
            $this->assertSame(0, $place->months()->whereNotNull('rating_weather')->count());
            $this->assertSame(0, $place->events()->count());
        }
    }

    public function test_text_without_a_travelworker_block_is_an_error(): void
    {
        $this->expectExceptionObject(new ResearchImportException('Kein Block mit "target": "travelworker" gefunden.'));

        $this->import($this->korfu(), $this->pageBlock());
    }

    public function test_two_travelworker_blocks_are_an_error(): void
    {
        $place = $this->korfu();

        $this->expectExceptionObject(new ResearchImportException('Mehr als ein Block mit "target": "travelworker" gefunden. Bitte nur einen einfügen.'));

        try {
            $this->import($place, $this->block()."\n".$this->block());
        } finally {
            $this->assertSame(0, $place->events()->count());
        }
    }

    public function test_broken_json_is_an_error(): void
    {
        $this->expectExceptionObject(new ResearchImportException('Kein Block mit "target": "travelworker" gefunden. 1 Block war kein gültiges JSON.'));

        $this->import($this->korfu(), "```json\n{\"target\": \"travelworker\", \"place\": \"korfu\",}\n```");
    }

    public function test_a_failure_while_saving_rolls_back_everything(): void
    {
        $place = $this->korfu();

        try {
            $this->import($place, $this->block(['events' => [
                ['title_de' => 'Ostern', 'start' => '2027-04-24', 'end' => '2027-05-03'],
                ['title_de' => str_repeat('x', 300), 'start' => '2027-06-01', 'end' => '2027-06-02'],
            ]]));
            $this->fail('Expected a database error for the overlong title.');
        } catch (QueryException) {
            $this->assertSame(0, $place->events()->count());
            $this->assertSame(0, $place->months()->whereNotNull('rating_weather')->count());
        }
    }

    public function test_summary_names_the_numbers_new_events_and_problems(): void
    {
        $place = $this->korfu();
        $place->months()->where('month', 1)->update(['rating_weather' => 'yellow']);

        $result = $this->import($place, $this->block(['months' => [
            ['month' => 1, 'weather' => 'red', 'swim' => 'red', 'crowds' => 'hoch'],
        ]]));

        $this->assertSame(
            "Bewertungen: 1 gesetzt, 1 übersprungen (schon vorhanden).\nEvents: 1 neu (24.04.2027: Ostern auf Korfu), 0 schon vorhanden.\nNicht übernommen: Januar: Andrang „hoch“ ist ungültig.",
            $result->summary(),
        );
    }
}
