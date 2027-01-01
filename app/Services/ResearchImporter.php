<?php

namespace App\Services;

use App\Enums\Crowds;
use App\Enums\TrafficLight;
use App\Exceptions\ResearchImportException;
use App\Models\Place;
use App\Models\PlaceMonth;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Takes part A of the research answer (month ratings and events) into a place.
 *
 * The editor pastes the whole section "E. Import" or a single block. Only empty values are filled and existing
 * events stay; the import runs in one transaction, so an error saves nothing. Sending to WordPress stays a step of its own.
 */
class ResearchImporter
{
    /**
     * Block keys of a month => [model attribute, enum class, label].
     *
     * @var array<string, array{0: string, 1: class-string<TrafficLight|Crowds>, 2: string}>
     */
    private const RATINGS = [
        'weather' => ['rating_weather', TrafficLight::class, 'Wetter'],
        'swim' => ['rating_swim', TrafficLight::class, 'Baden'],
        'crowds' => ['crowds', Crowds::class, 'Andrang'],
    ];

    public function import(Place $place, string $text): ResearchImportResult
    {
        $block = $this->travelworkerBlock($text);

        $blockPlace = is_scalar($block['place'] ?? null) ? (string) $block['place'] : '';

        if ($blockPlace !== $place->key) {
            throw new ResearchImportException(sprintf('Der Block gehört zum Ort „%s“, nicht zu „%s“.', $blockPlace, $place->key));
        }

        $result = new ResearchImportResult;
        $year = is_int($block['year'] ?? null) ? $block['year'] : null;

        DB::transaction(function () use ($place, $block, $year, $result): void {
            $this->importMonths($place, is_array($block['months'] ?? null) ? $block['months'] : [], $result);
            $this->importEvents($place, is_array($block['events'] ?? null) ? $block['events'] : [], $year, $result);
        });

        return $result;
    }

    /**
     * Finds every JSON object in the text, in code blocks or bare, and returns the one with target "travelworker".
     *
     * @return array<string, mixed>
     */
    private function travelworkerBlock(string $text): array
    {
        $blocks = [];
        $unreadable = 0;

        foreach ($this->jsonObjects($text) as $candidate) {
            $decoded = json_decode($candidate, true);

            if (! is_array($decoded)) {
                $unreadable++;

                continue;
            }

            if (($decoded['target'] ?? null) === 'travelworker') {
                $blocks[] = $decoded;
            }
        }

        if (count($blocks) > 1) {
            throw new ResearchImportException('Mehr als ein Block mit "target": "travelworker" gefunden. Bitte nur einen einfügen.');
        }

        if ($blocks === []) {
            throw new ResearchImportException('Kein Block mit "target": "travelworker" gefunden.'
                .($unreadable === 0 ? '' : sprintf(' %d %s kein gültiges JSON.', $unreadable, $unreadable === 1 ? 'Block war' : 'Blöcke waren')));
        }

        return $blocks[0];
    }

    /**
     * Top-level {…} spans of the text; braces inside JSON strings do not count.
     *
     * @return list<string>
     */
    private function jsonObjects(string $text): array
    {
        $objects = [];
        $depth = 0;
        $start = null;
        $inString = false;
        $escaped = false;
        $length = strlen($text);

        for ($i = 0; $i < $length; $i++) {
            $char = $text[$i];

            if ($inString) {
                if ($escaped) {
                    $escaped = false;
                } elseif ($char === '\\') {
                    $escaped = true;
                } elseif ($char === '"') {
                    $inString = false;
                }

                continue;
            }

            if ($char === '"' && $depth > 0) {
                $inString = true;
            } elseif ($char === '{') {
                if ($depth === 0) {
                    $start = $i;
                }
                $depth++;
            } elseif ($char === '}' && $depth > 0) {
                $depth--;

                if ($depth === 0) {
                    $objects[] = substr($text, $start, $i - $start + 1);
                }
            }
        }

        return $objects;
    }

    /**
     * @param  array<mixed>  $months
     */
    private function importMonths(Place $place, array $months, ResearchImportResult $result): void
    {
        $existing = $place->months()->get()->keyBy('month');

        foreach ($months as $entry) {
            $number = is_array($entry) ? ($entry['month'] ?? null) : null;

            if (! is_int($number) || $number < 1 || $number > 12) {
                $result->problems[] = sprintf('Monat „%s“ ist ungültig.', is_scalar($number) ? $number : '?');

                continue;
            }

            /** @var PlaceMonth $month */
            $month = $existing->get($number) ?? $place->months()->create(['month' => $number]);
            $monthName = ResearchPromptBuilder::MONTH_NAMES[$number];

            foreach (self::RATINGS as $key => [$attribute, $enum, $label]) {
                $value = $entry[$key] ?? null;

                if ($value === null || $value === '') {
                    continue;
                }

                $rating = is_string($value) ? $enum::tryFrom($value) : null;

                if ($rating === null) {
                    $result->problems[] = sprintf('%s: %s „%s“ ist ungültig.', $monthName, $label, is_scalar($value) ? $value : '?');

                    continue;
                }

                if ($month->{$attribute} !== null) {
                    $result->valuesSkipped++;

                    continue;
                }

                $month->{$attribute} = $rating;
                $result->valuesSet++;
            }

            $month->save();
        }
    }

    /**
     * @param  array<mixed>  $events
     */
    private function importEvents(Place $place, array $events, ?int $year, ResearchImportResult $result): void
    {
        foreach ($events as $entry) {
            $title = is_array($entry) && is_string($entry['title_de'] ?? null) ? trim($entry['title_de']) : '';

            if ($title === '') {
                $result->problems[] = 'Event ohne Titel (DE) übersprungen.';

                continue;
            }

            $start = $this->date($entry['start'] ?? null);
            $end = $this->date($entry['end'] ?? null);

            if ($start === null || $end === null) {
                $result->problems[] = sprintf('Event „%s“: Datum ist ungültig.', $title);

                continue;
            }

            if ($year !== null && $start->year !== $year) {
                $result->problems[] = sprintf('Event „%s“: Beginn liegt nicht im Reisejahr %d.', $title, $year);

                continue;
            }

            if ($end->lessThan($start)) {
                $result->problems[] = sprintf('Event „%s“: Ende liegt vor dem Beginn.', $title);

                continue;
            }

            if ($place->events()->whereDate('date_start', $start)->where('title_de', $title)->exists()) {
                $result->eventsSkipped++;

                continue;
            }

            $titleEn = is_string($entry['title_en'] ?? null) ? trim($entry['title_en']) : '';

            $place->events()->create([
                'title_de' => $title,
                'title_en' => $titleEn === '' ? null : $titleEn,
                'date_start' => $start,
                'date_end' => $end,
            ]);

            $result->eventsCreated[] = $start->format('d.m.Y').': '.$title;
        }
    }

    private function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
    }
}
