<?php

namespace App\Console\Commands;

use App\Exceptions\CdsRequestException;
use App\Jobs\ProcessEra5Result;
use App\Models\ClimateImport;
use App\Services\CdsClient;
use App\Services\ClimateFetchService;
use Illuminate\Console\Command;

/**
 * Polls open CDS jobs: finished ones are processed, failed ones get their reason, and anything open for 48 hours times out.
 */
class CheckPendingClimateImports extends Command
{
    private const TIMEOUT_HOURS = 48;

    protected $signature = 'climate:check-pending';

    protected $description = 'Check open ERA5 requests and process finished ones';

    public function handle(CdsClient $cds, ClimateFetchService $fetchService): int
    {
        $timedOut = ClimateImport::query()
            ->whereIn('status', ClimateFetchService::OPEN_STATUSES)
            ->where('created_at', '<=', now()->subHours(self::TIMEOUT_HOURS))
            ->get();

        foreach ($timedOut as $import) {
            $fetchService->markFailed($import, 'Zeitüberschreitung');
            $this->warn("Import {$import->id} timed out.");
        }

        $pending = ClimateImport::query()
            ->where('status', ClimateImport::STATUS_SUBMITTED)
            ->whereNotNull('cds_job_id')
            ->get();

        foreach ($pending as $import) {
            try {
                $status = $cds->status((string) $import->cds_job_id);

                match ($status) {
                    'successful' => ProcessEra5Result::dispatch($import->id),
                    'failed', 'dismissed', 'rejected' => $fetchService->markFailed($import, $cds->failureReason((string) $import->cds_job_id)),
                    default => null,
                };
            } catch (CdsRequestException $exception) {
                $this->error("Import {$import->id}: {$exception->getMessage()}");

                continue;
            }

            $this->line("Import {$import->id}: {$status}");
        }

        return self::SUCCESS;
    }
}
