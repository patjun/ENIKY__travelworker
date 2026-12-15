<?php

namespace App\Jobs;

use App\Exceptions\CdsRequestException;
use App\Models\ClimateImport;
use App\Services\CdsClient;
use App\Services\ClimateFetchService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends one climate import to the CDS and stores the job id; climate:check-pending polls it afterwards.
 */
class SubmitEra5Request implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public int $importId) {}

    public function handle(CdsClient $cds, ClimateFetchService $fetchService): void
    {
        $import = ClimateImport::with('place')->find($this->importId);

        if ($import === null || $import->status !== ClimateImport::STATUS_SUBMITTED || $import->cds_job_id !== null) {
            return;
        }

        $isSea = $import->target === ClimateImport::TARGET_SEA;

        try {
            $jobId = $cds->submit(
                $import->dataset,
                $import->variables,
                (float) ($isSea ? $import->place->sea_lat : $import->place->land_lat),
                (float) ($isSea ? $import->place->sea_lon : $import->place->land_lon),
                $import->date_from->toImmutable(),
                $import->date_to->toImmutable(),
            );
        } catch (CdsRequestException $exception) {
            $fetchService->markFailed($import, $exception->getMessage());

            return;
        }

        $import->update(['cds_job_id' => $jobId]);
    }
}
