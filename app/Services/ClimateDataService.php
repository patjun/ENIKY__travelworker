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
     * Approves the current computation and adopts its 1991–2020 values as references, so the next run with the same data is ok.
     */
    public function release(Place $place): void
    {
        if ($place->climate_status !== ClimateStatus::Review) {
            throw new LogicException('Only climate data in review can be released.');
        }

        DB::transaction(function () use ($place): void {
            $source = 'Berechnet 1991–2020, übernommen bei Freigabe am '.now()->format('d.m.Y');
            $normals = $place->climateNormals()->where('period', ClimateNormal::PERIOD_REFERENCE)->get();

            foreach ($normals as $normal) {
                foreach ([ClimateMetric::TempMax, ClimateMetric::TempMin, ClimateMetric::PrecipMm, ClimateMetric::SeaTemp] as $metric) {
                    $value = $normal->{$metric->value};

                    if ($value === null) {
                        continue;
                    }

                    $place->climateReferences()->updateOrCreate(
                        ['month' => $normal->month, 'metric' => $metric],
                        ['value' => $value, 'source' => $source],
                    );
                }
            }

            $place->update(['climate_status' => ClimateStatus::Released]);
        });
    }
}
