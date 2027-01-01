<?php

namespace App\Services;

use App\Enums\TravelSeason;
use App\Models\ClimateNormal;
use App\Models\Place;
use App\Models\PlaceEvent;
use App\Models\PlaceMonth;
use Illuminate\Support\Collection;

/**
 * Builds the research prompt for the travel season pages of a place: the fixed instructions of
 * resources/views/prompts/travel-season-research.blade.php filled with the data Travelworker already has.
 *
 * The field list in the template mirrors eniky_rz_field_schema() of the eniky-travel plugin and has to follow it.
 */
class ResearchPromptBuilder
{
    public const MONTH_NAMES = [1 => 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    public const SEASON_MONTHS = [
        'spring' => 'März–Mai',
        'summer' => 'Juni–August',
        'autumn' => 'September–November',
        'winter' => 'Dezember–Februar',
    ];

    /**
     * First month of each season, used as the example key of et_months in the import blocks.
     */
    public const SEASON_FIRST_MONTH = [
        'spring' => 3,
        'summer' => 6,
        'autumn' => 9,
        'winter' => 12,
    ];

    /**
     * @param  list<TravelSeason>  $seasons  Pages to research.
     * @param  bool  $withRatings  Ask for part A (month ratings and events); only one language run needs it.
     */
    public function build(Place $place, string $language, array $seasons, int $year, bool $withRatings = true): string
    {
        $place->loadMissing(['country', 'months', 'events', 'climateNormals']);

        $seasons = array_values(array_filter(TravelSeason::cases(), fn (TravelSeason $season): bool => in_array($season, $seasons, true)));
        $hasSea = $place->sea_lat !== null && $place->sea_lon !== null;
        $metrics = $this->metrics($hasSea);
        $recent = $place->climateNormals->where('period', ClimateNormal::PERIOD_RECENT)->keyBy('month');
        $reference = $place->climateNormals->where('period', ClimateNormal::PERIOD_REFERENCE)->keyBy('month');

        return view('prompts.travel-season-research', [
            'placeName' => $language === 'en' ? $place->name_en : $place->name_de,
            'placeKey' => $place->key,
            'withRatings' => $withRatings,
            'importBlocks' => $this->importBlocks($place, $language, $seasons, $year, $withRatings),
            'countryName' => $language === 'en' ? $place->country?->name_en : $place->country?->name_de,
            'language' => strtoupper($language),
            'pages' => implode(', ', array_map(fn (TravelSeason $season): string => $season->label(), $seasons)),
            'year' => $year,
            'withOverview' => in_array(TravelSeason::Overview, $seasons, true),
            'seasonPages' => collect($seasons)
                ->reject(fn (TravelSeason $season): bool => $season === TravelSeason::Overview)
                ->map(fn (TravelSeason $season): string => $season->label().' ('.self::SEASON_MONTHS[$season->value].')')
                ->implode(', '),
            'hasSea' => $hasSea,
            'climateTable' => $recent->isEmpty() ? null : $this->climateTable($metrics, $recent, $reference),
            'climateSummary' => $recent->isEmpty() ? null : $this->climateSummary($recent, $hasSea),
            'recentYears' => $this->years($recent),
            'referenceYears' => $this->years($reference) ?? '1991–2020',
            'missing' => $recent->isEmpty() ? null : $this->missing($metrics, $recent),
            'ratings' => $place->months->filter(fn (PlaceMonth $month): bool => $month->isRated())->map(fn (PlaceMonth $month): string => sprintf(
                '- %s: Wetter %s, Baden %s, Andrang %s',
                self::MONTH_NAMES[$month->month],
                strtolower($month->rating_weather->label()),
                strtolower($month->rating_swim->label()),
                strtolower($month->crowds->label()),
            ))->implode("\n"),
            'events' => $place->events->map(fn (PlaceEvent $event): string => sprintf(
                '- %s–%s: %s',
                $event->date_start->format('d.m.Y'),
                $event->date_end->format('d.m.Y'),
                implode(' / ', array_filter([$event->title_de, $event->title_en])),
            ))->implode("\n"),
        ])->render();
    }

    /**
     * JSON skeletons of section "E. Import": one block for Travelworker (part A) and one per page.
     *
     * Page blocks follow eniky_rz_field_schema() of the eniky-travel plugin, limited to the fields of the page type
     * and without the fields the import never writes (images, links, own experience, travel dates).
     *
     * @param  list<TravelSeason>  $seasons
     * @return list<string>
     */
    private function importBlocks(Place $place, string $language, array $seasons, int $year, bool $withRatings): array
    {
        $blocks = [];

        if ($withRatings) {
            $blocks[] = [
                'target' => 'travelworker',
                'place' => $place->key,
                'year' => $year,
                'months' => [
                    ['month' => 1, 'weather' => 'red', 'swim' => 'red', 'crowds' => 'ruhig'],
                ],
                'events' => [
                    ['title_de' => 'Titel DE', 'title_en' => 'Title EN', 'start' => $year.'-04-24', 'end' => $year.'-05-03'],
                ],
            ];
        }

        foreach ($seasons as $season) {
            $blocks[] = [
                'target' => 'wordpress',
                'place' => $place->key,
                'language' => $language,
                'season' => $season->value,
                'title' => 'Seitentitel',
                'intro' => '<p>Einleitung</p>',
                'fields' => $season === TravelSeason::Overview ? $this->overviewFields() : $this->seasonFields($season),
            ];
        }

        return array_map(
            fn (array $block): string => (string) json_encode($block, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            $blocks,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function overviewFields(): array
    {
        return [
            'et_verdict' => 'HTML',
            'et_key_facts' => [['label' => 'Text', 'value' => 'Text', 'note' => 'Text']],
            'et_months' => [
                '1' => ['comment' => 'HTML', 'badge' => 'Text', 'highlight' => false, 'crowds_note' => 'Text'],
            ],
            'et_season_cards' => array_map(
                fn (): array => ['headline' => 'Text', 'text' => 'HTML'],
                self::SEASON_FIRST_MONTH,
            ),
            'et_travel_types' => [['label' => 'Text', 'months' => 'Text', 'text' => 'Text']],
            'et_regions' => ['heading' => 'Text', 'intro' => 'HTML', 'rows' => [['label' => 'Text', 'title' => 'Text', 'text' => 'HTML']]],
            'et_plan_b' => ['heading' => 'Text', 'intro' => 'HTML', 'rows' => [['title' => 'Text', 'text' => 'HTML']]],
            'et_faq' => [['question' => 'Text', 'answer' => 'HTML']],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function seasonFields(TravelSeason $season): array
    {
        return [
            'et_verdict' => 'HTML',
            'et_key_facts' => [['label' => 'Text', 'value' => 'Text', 'note' => 'Text']],
            'et_months' => [
                (string) self::SEASON_FIRST_MONTH[$season->value] => [
                    'title' => 'Text',
                    'tags' => [['text' => 'Text', 'tone' => 'yes']],
                    'text' => 'HTML',
                    'facts' => [['label' => 'Text', 'value' => 'Text']],
                    'aside' => ['title' => 'Text', 'text' => 'HTML'],
                    'crowds_note' => 'Text',
                ],
            ],
            'et_topic' => ['label' => 'Text', 'heading' => 'Text', 'text' => 'HTML'],
            'et_hotels' => ['intro' => 'HTML', 'note' => 'Text'],
            'et_tours_intro' => 'HTML',
            'et_packing' => [['item' => 'Text', 'note' => 'Text']],
            'et_plan_b' => ['heading' => 'Text', 'intro' => 'HTML'],
            'et_faq' => [['question' => 'Text', 'answer' => 'HTML']],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: int}> field => [column label, decimals]
     */
    private function metrics(bool $hasSea): array
    {
        return array_filter([
            'temp_max' => ['Tag °C', 1],
            'temp_min' => ['Nacht °C', 1],
            'sea_temp' => $hasSea ? ['Wasser °C', 1] : null,
            'precip_mm' => ['Niederschlag mm', 0],
            'rain_days' => ['Regentage', 0],
        ]);
    }

    /**
     * @param  array<string, array{0: string, 1: int}>  $metrics
     * @param  Collection<int, ClimateNormal>  $recent
     * @param  Collection<int, ClimateNormal>  $reference
     */
    private function climateTable(array $metrics, Collection $recent, Collection $reference): string
    {
        $lines = [
            '| Monat | '.implode(' | ', array_column($metrics, 0)).' |',
            '|'.str_repeat(' --- |', count($metrics) + 1),
        ];

        foreach (self::MONTH_NAMES as $month => $name) {
            $cells = [];

            foreach ($metrics as $field => [, $decimals]) {
                $value = $recent->get($month)?->{$field};
                $normal = $reference->get($month)?->{$field};
                $cells[] = $value === null
                    ? '–'
                    : $this->number($value, $decimals).($normal === null ? '' : ' ('.$this->number($normal, $decimals).')');
            }

            $lines[] = '| '.$name.' | '.implode(' | ', $cells).' |';
        }

        return implode("\n", $lines);
    }

    /**
     * Season ranges, extreme months and swim months from the recent values, so the AI copies them instead of deriving them.
     *
     * @param  Collection<int, ClimateNormal>  $recent
     */
    private function climateSummary(Collection $recent, bool $hasSea): string
    {
        $lines = [];
        $parts = [
            'temp_max' => ['Tag', 1, ' °C'],
            'temp_min' => ['Nacht', 1, ' °C'],
            'sea_temp' => $hasSea ? ['Wasser', 1, ' °C'] : null,
            'precip_mm' => ['Niederschlag', 0, ' mm'],
            'rain_days' => ['Regentage', 0, ''],
        ];

        foreach (self::SEASON_MONTHS as $season => $range) {
            $months = $this->seasonMonths(self::SEASON_FIRST_MONTH[$season]);
            $ranges = [];

            foreach (array_filter($parts) as $field => [$label, $decimals, $unit]) {
                $values = collect($months)->map(fn (int $month): mixed => $recent->get($month)?->{$field})->reject(fn (mixed $value): bool => $value === null);

                if ($values->isNotEmpty()) {
                    $ranges[] = $label.' '.$this->number($values->min(), $decimals).'–'.$this->number($values->max(), $decimals).$unit;
                }
            }

            if ($ranges !== []) {
                $lines[] = '- '.TravelSeason::from($season)->label().' ('.$range.'): '.implode(', ', $ranges);
            }
        }

        $precip = $this->monthValues($recent, 'precip_mm')->sortDesc();

        if ($precip->count() >= 2) {
            [$wettest, $second] = $precip->keys()->take(2)->all();
            $driest = $precip->keys()->last();
            $lines[] = sprintf(
                '- Nassester Monat: %s (%s mm), danach %s (%s mm). Trockenster Monat: %s (%s mm).',
                self::MONTH_NAMES[$wettest], $this->number($precip[$wettest], 0),
                self::MONTH_NAMES[$second], $this->number($precip[$second], 0),
                self::MONTH_NAMES[$driest], $this->number($precip[$driest], 0),
            );
        }

        $day = $this->monthValues($recent, 'temp_max')->sortDesc();

        if ($day->count() >= 2) {
            $warmest = $day->keys()->first();
            $coldest = $day->keys()->last();
            $lines[] = sprintf(
                '- Wärmster Monat: %s (Tag %s °C). Kältester Monat: %s (Tag %s °C).',
                self::MONTH_NAMES[$warmest], $this->number($day[$warmest], 1),
                self::MONTH_NAMES[$coldest], $this->number($day[$coldest], 1),
            );
        }

        $sea = $hasSea ? $this->monthValues($recent, 'sea_temp') : collect();

        if ($sea->isNotEmpty()) {
            $green = $sea->filter(fn (float $value): bool => $value >= 23)->keys()->sort()->values()->all();
            $yellow = $sea->filter(fn (float $value): bool => $value >= 20 && $value < 23)->keys()->sort()->values()->all();
            $lines[] = sprintf(
                '- Wasser ab 23 °C (Baden grün): %s. 20–22,9 °C (Baden gelb): %s.',
                $green === [] ? 'kein Monat' : $this->monthRanges($green),
                $yellow === [] ? 'kein Monat' : $this->monthRanges($yellow),
            );
        }

        return implode("\n", $lines);
    }

    /**
     * @return list<int> The three months of a season, e.g. 12 => [12, 1, 2].
     */
    private function seasonMonths(int $first): array
    {
        return array_map(fn (int $offset): int => ($first + $offset - 1) % 12 + 1, [0, 1, 2]);
    }

    /**
     * Values of one field by month, months without a value left out; ties keep the earlier month first.
     *
     * @param  Collection<int, ClimateNormal>  $recent
     * @return Collection<int, float>
     */
    private function monthValues(Collection $recent, string $field): Collection
    {
        return collect(array_keys(self::MONTH_NAMES))
            ->mapWithKeys(fn (int $month): array => [$month => $recent->get($month)?->{$field}])
            ->reject(fn (mixed $value): bool => $value === null)
            ->map(fn (mixed $value): float => (float) $value);
    }

    /**
     * Months and values without a recent value, e.g. "Dezember (alle Werte); Januar–November: Wasser".
     *
     * @param  array<string, array{0: string, 1: int}>  $metrics
     * @param  Collection<int, ClimateNormal>  $recent
     */
    private function missing(array $metrics, Collection $recent): ?string
    {
        $withoutRow = [];
        $byGap = [];

        foreach (array_keys(self::MONTH_NAMES) as $month) {
            $normal = $recent->get($month);

            if ($normal === null) {
                $withoutRow[] = $month;

                continue;
            }

            $gaps = array_values(array_filter(array_keys($metrics), fn (string $field): bool => $normal->{$field} === null));

            if ($gaps !== []) {
                $byGap[implode(', ', array_map(fn (string $field): string => explode(' ', $metrics[$field][0])[0], $gaps))][] = $month;
            }
        }

        $parts = $withoutRow === [] ? [] : [$this->monthRanges($withoutRow).' (alle Werte)'];

        foreach ($byGap as $fields => $months) {
            $parts[] = $this->monthRanges($months).': '.$fields;
        }

        return $parts === [] ? null : implode('; ', $parts);
    }

    /**
     * @param  list<int>  $months
     */
    private function monthRanges(array $months): string
    {
        $ranges = [];
        $start = $previous = array_shift($months);

        foreach ([...$months, null] as $month) {
            if ($month !== null && $month === $previous + 1) {
                $previous = $month;

                continue;
            }

            $ranges[] = $start === $previous ? self::MONTH_NAMES[$start] : self::MONTH_NAMES[$start].'–'.self::MONTH_NAMES[$previous];
            $start = $previous = $month;
        }

        return implode(', ', $ranges);
    }

    /**
     * @param  Collection<int, ClimateNormal>  $normals
     */
    private function years(Collection $normals): ?string
    {
        $from = $normals->min('year_from');
        $to = $normals->max('year_to');

        return $from === null || $to === null ? null : $from.'–'.$to;
    }

    private function number(float|int|string $value, int $decimals): string
    {
        return number_format((float) $value, $decimals, ',', '.');
    }
}
