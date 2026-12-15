<?php

namespace App\Services;

use App\Enums\ClimateMetric;
use App\Enums\ClimateStatus;
use App\Models\ClimateDay;
use App\Models\ClimateImport;
use App\Models\ClimateNormal;
use App\Models\ClimateReference;
use App\Models\Place;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;

/**
 * Stores climate data of a place: daily values from downloaded files, period normals and the editor's approval.
 */
class ClimateDataService
{
    /**
     * Metrics that get reference values, in the order of the table.
     *
     * @var list<ClimateMetric>
     */
    private const REFERENCE_METRICS = [ClimateMetric::TempMax, ClimateMetric::TempMin, ClimateMetric::PrecipMm, ClimateMetric::SeaTemp];

    private const UPSERT_CHUNK = 1000;

    /**
     * Columns each import target may write, so land and sea imports never overwrite each other.
     */
    private const TARGET_COLUMNS = [
        ClimateImport::TARGET_LAND => ['temp_max', 'temp_min', 'precip_mm'],
        ClimateImport::TARGET_SEA => ['sea_temp'],
    ];

    public function __construct(
        private readonly Era5CsvReader $reader,
        private readonly ClimateCalculator $calculator,
        private readonly PlausibilityChecker $checker,
    ) {}

    /**
     * Reads the downloaded file of an import and upserts its daily values.
     *
     * @return int number of days written
     */
    public function importDays(ClimateImport $import): int
    {
        $place = $import->place;
        $path = Storage::disk('local')->path((string) $import->file_path);
        $days = $this->calculator->dailyValues($this->reader->read($path), $place->timezone);

        $this->checker->assertPhysicalLimits($days);

        $ownColumns = self::TARGET_COLUMNS[$import->target];

        /** @var array<string, list<array<string, mixed>>> $rowsByColumns */
        $rowsByColumns = [];

        foreach ($days as $date => $values) {
            $values = array_intersect_key($values, array_flip($ownColumns));

            if ($values === []) {
                continue;
            }

            ksort($values);
            $rowsByColumns[implode(',', array_keys($values))][] = [
                'place_id' => $place->id,
                'date' => $date,
                ...array_map(fn (float $value): float => round($value, 2), $values),
            ];
        }

        $written = 0;

        foreach ($rowsByColumns as $columns => $rows) {
            foreach (array_chunk($rows, self::UPSERT_CHUNK) as $chunk) {
                ClimateDay::upsert($chunk, ['place_id', 'date'], explode(',', $columns));
                $written += count($chunk);
            }
        }

        return $written;
    }

    /**
     * Computes both periods from the stored daily values and sets the status anew (ok or review).
     */
    public function computeNormals(Place $place): void
    {
        $days = [];

        foreach (ClimateDay::query()->where('place_id', $place->id)->orderBy('date')->toBase()->cursor() as $day) {
            $days[substr((string) $day->date, 0, 10)] = array_map(
                'floatval',
                array_filter([
                    'temp_max' => $day->temp_max,
                    'temp_min' => $day->temp_min,
                    'precip_mm' => $day->precip_mm,
                    'sea_temp' => $day->sea_temp,
                ], fn (mixed $value): bool => $value !== null),
            );
        }

        $normals = $this->calculator->periodNormals($this->calculator->monthlyValues($days));
        $references = $place->climateReferences()->get()
            ->map(fn (ClimateReference $reference): array => [
                'month' => $reference->month,
                'metric' => $reference->metric->value,
                'value' => $reference->value,
            ])
            ->all();
        $result = $this->checker->check($normals, $references);

        DB::transaction(function () use ($place, $normals, $result): void {
            $place->climateNormals()->delete();

            foreach ([ClimateNormal::PERIOD_REFERENCE => $normals['1991-2020'], ClimateNormal::PERIOD_RECENT => $normals['recent']] as $period => $months) {
                foreach ($months as $normal) {
                    $place->climateNormals()->create(['period' => $period, ...$normal]);
                }
            }

            $place->update([
                'climate_status' => $result['status'],
                'climate_notes' => $result['notes'],
                'climate_computed_at' => now(),
            ]);
        });
    }

    /**
     * Metrics with computed 1991–2020 values but no reference at all, e.g. the water temperature of a place
     * whose sea point was added after the release.
     *
     * @return list<ClimateMetric>
     */
    public function missingReferenceMetrics(Place $place): array
    {
        $normals = $place->climateNormals()->where('period', ClimateNormal::PERIOD_REFERENCE)->get();
        $referenced = $place->climateReferences()->pluck('metric')->map(fn (ClimateMetric $metric): string => $metric->value)->unique()->all();

        return array_values(array_filter(
            self::REFERENCE_METRICS,
            fn (ClimateMetric $metric): bool => ! in_array($metric->value, $referenced, true)
                && $normals->contains(fn (ClimateNormal $normal): bool => $normal->{$metric->value} !== null),
        ));
    }

    /**
     * Adopts the computed 1991–2020 values of the missing metrics as references. Existing references and the
     * climate status stay as they are.
     *
     * @return int Number of references created.
     */
    public function completeReferences(Place $place): int
    {
        $metrics = $this->missingReferenceMetrics($place);

        if ($metrics === []) {
            return 0;
        }

        return DB::transaction(fn (): int => $this->adoptReferences(
            $place,
            $metrics,
            'Berechnet 1991–2020, ergänzt am '.now()->format('d.m.Y'),
        ));
    }

    /**
     * Approves the current computation and adopts its 1991–2020 values as references, so the next run with the same data is ok.
     */
    public function release(Place $place): void
    {
        if ($place->climate_status !== ClimateStatus::Review) {
            throw new LogicException('Only climate data in review can be released.');
        }

        DB::transaction(function () use ($place): void {
            $this->adoptReferences($place, self::REFERENCE_METRICS, 'Berechnet 1991–2020, übernommen bei Freigabe am '.now()->format('d.m.Y'));

            $place->update(['climate_status' => ClimateStatus::Released]);
        });
    }

    /**
     * Writes the computed 1991–2020 values of the given metrics as references.
     *
     * @param  list<ClimateMetric>  $metrics
     * @return int Number of references written.
     */
    private function adoptReferences(Place $place, array $metrics, string $source): int
    {
        $written = 0;

        foreach ($place->climateNormals()->where('period', ClimateNormal::PERIOD_REFERENCE)->get() as $normal) {
            foreach ($metrics as $metric) {
                $value = $normal->{$metric->value};

                if ($value === null) {
                    continue;
                }

                $place->climateReferences()->updateOrCreate(
                    ['month' => $normal->month, 'metric' => $metric],
                    ['value' => $value, 'source' => $source],
                );
                $written++;
            }
        }

        return $written;
    }
}
