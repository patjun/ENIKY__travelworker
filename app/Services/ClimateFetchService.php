<?php

namespace App\Services;

use App\Jobs\ComputeClimateNormals;
use App\Jobs\SubmitEra5Request;
use App\Models\ClimateImport;
use App\Models\Place;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Plans CDS requests for a place and tracks their batch until the computation can start (spec A2 and A4).
 */
class ClimateFetchService
{
    public const OPEN_STATUSES = [
        ClimateImport::STATUS_SUBMITTED,
        ClimateImport::STATUS_DOWNLOADING,
        ClimateImport::STATUS_DOWNLOADED,
    ];

    private const FIRST_DAY = '1991-01-01';

    /**
     * ERA5 lags about five days behind; from the 10th on the previous month is complete.
     */
    private const COMPLETE_FROM_DAY = 10;

    private const UPDATE_MONTHS = 3;

    private const VARIABLES = [
        ClimateImport::TARGET_LAND => ['2m_temperature', 'total_precipitation'],
        ClimateImport::TARGET_SEA => ['sea_surface_temperature'],
    ];

    private const DATASETS = [
        ClimateImport::TARGET_LAND => CdsClient::DATASET_LAND,
        ClimateImport::TARGET_SEA => CdsClient::DATASET_SEA,
    ];

    /**
     * Grid spacing of ERA5 single levels in degrees; the timeseries dataset answers with the nearest grid point.
     */
    public const SEA_GRID_DEGREES = 0.25;

    /**
     * ERA5 grid point used for the water temperature of a sea point.
     *
     * @return array{lat: float, lon: float}
     */
    public static function seaGridPoint(float $lat, float $lon): array
    {
        return [
            'lat' => round($lat / self::SEA_GRID_DEGREES) * self::SEA_GRID_DEGREES,
            'lon' => round($lon / self::SEA_GRID_DEGREES) * self::SEA_GRID_DEGREES,
        ];
    }

    /**
     * Grid point in German notation, e.g. "39,75° N / 20,00° O".
     *
     * @param  array{lat: float, lon: float}  $point
     */
    public static function formatGridPoint(array $point): string
    {
        return number_format(abs($point['lat']), 2, ',', '').'° '.($point['lat'] < 0 ? 'S' : 'N')
            .' / '.number_format(abs($point['lon']), 2, ',', '').'° '.($point['lon'] < 0 ? 'W' : 'O');
    }

    public function lastCompleteMonthEnd(?CarbonImmutable $now = null): CarbonImmutable
    {
        $now ??= CarbonImmutable::now();
        $monthsBack = $now->day >= self::COMPLETE_FROM_DAY ? 0 : 1;

        return $now->startOfMonth()->subMonthsNoOverflow($monthsBack)->subDay()->startOfDay();
    }

    /**
     * Fetches everything from 1991 up to the last complete month.
     */
    public function startFullFetch(Place $place, ?User $user = null): string
    {
        return $this->startBatch($place, CarbonImmutable::parse(self::FIRST_DAY), $this->lastCompleteMonthEnd(), $user);
    }

    /**
     * Fetches the months missing since the last stored day plus the last three complete months again,
     * so final ERA5 values replace the preliminary ones (review R10).
     */
    public function startUpdate(Place $place, ?User $user = null): string
    {
        $lastEnd = $this->lastCompleteMonthEnd();
        $from = $lastEnd->startOfMonth()->subMonthsNoOverflow(self::UPDATE_MONTHS - 1);
        $lastStoredDay = $place->climateDays()->whereNotNull('temp_max')->max('date');

        if ($lastStoredDay !== null) {
            $firstMissingMonth = CarbonImmutable::parse($lastStoredDay)->addDay()->startOfMonth();
            $from = $from->min($firstMissingMonth);
        }

        return $this->startBatch($place, $from, $lastEnd, $user);
    }

    /**
     * Creates one import per target and queues the requests; each range gets one day of buffer on both ends.
     */
    public function startBatch(Place $place, CarbonImmutable $from, CarbonImmutable $to, ?User $user = null): string
    {
        $batchId = (string) Str::uuid();
        $targets = [ClimateImport::TARGET_LAND];

        if ($place->sea_lat !== null && $place->sea_lon !== null) {
            $targets[] = ClimateImport::TARGET_SEA;
        }

        foreach ($targets as $target) {
            $import = $place->climateImports()->create([
                'batch_id' => $batchId,
                'triggered_by' => $user?->id,
                'target' => $target,
                'dataset' => self::DATASETS[$target],
                'variables' => self::VARIABLES[$target],
                'date_from' => $from->subDay()->toDateString(),
                'date_to' => $to->addDay()->toDateString(),
                'status' => ClimateImport::STATUS_SUBMITTED,
            ]);

            SubmitEra5Request::dispatch($import->id);
        }

        return $batchId;
    }

    public function hasOpenImports(Place $place): bool
    {
        return $place->climateImports()->whereIn('status', self::OPEN_STATUSES)->exists();
    }

    public function markFailed(ClimateImport $import, string $error): void
    {
        $import->update(['status' => ClimateImport::STATUS_FAILED, 'error' => mb_substr($error, 0, 2000)]);

        $this->finishBatchIfComplete($import->batch_id);
    }

    /**
     * Starts the computation once, when no import of the batch is open any more.
     */
    public function finishBatchIfComplete(string $batchId): void
    {
        $imports = ClimateImport::query()->where('batch_id', $batchId)->get(['id', 'place_id', 'status']);

        if ($imports->isEmpty() || $imports->contains(fn (ClimateImport $import): bool => in_array($import->status, self::OPEN_STATUSES, true))) {
            return;
        }

        if (! Cache::add("climate-batch-finished:{$batchId}", true, now()->addDays(3))) {
            return;
        }

        ComputeClimateNormals::dispatch($imports->first()->place_id, $batchId);
    }
}
