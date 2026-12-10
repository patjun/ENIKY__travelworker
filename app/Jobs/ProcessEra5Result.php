<?php

namespace App\Jobs;

use App\Exceptions\CdsRequestException;
use App\Exceptions\ClimateDataException;
use App\Models\ClimateImport;
use App\Services\CdsClient;
use App\Services\ClimateDataService;
use App\Services\ClimateFetchService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;

/**
 * Downloads the result of a finished CDS job and stores its daily values.
 */
class ProcessEra5Result implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public int $importId) {}

    public function handle(CdsClient $cds, ClimateDataService $climateData, ClimateFetchService $fetchService): void
    {
        $import = ClimateImport::with('place')->find($this->importId);

        if ($import === null || ! $import->transition(ClimateImport::STATUS_SUBMITTED, ClimateImport::STATUS_DOWNLOADING)) {
            return;
        }

        try {
            $path = "climate/{$import->place->key}/{$import->target}/{$import->cds_job_id}.zip";
            Storage::disk('local')->makeDirectory(dirname($path));
            $cds->download($cds->result((string) $import->cds_job_id), Storage::disk('local')->path($path));
            $import->transition(ClimateImport::STATUS_DOWNLOADING, ClimateImport::STATUS_DOWNLOADED, ['file_path' => $path]);

            $climateData->importDays($import);
            $import->transition(ClimateImport::STATUS_DOWNLOADED, ClimateImport::STATUS_IMPORTED);
        } catch (CdsRequestException|ClimateDataException $exception) {
            $fetchService->markFailed($import, $exception->getMessage());

            return;
        }

        $fetchService->finishBatchIfComplete($import->batch_id);
    }
}
