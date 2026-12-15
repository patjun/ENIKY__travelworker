<?php

namespace App\Console\Commands;

use App\Exceptions\ClimateDataException;
use App\Models\ClimateImport;
use App\Models\Place;
use App\Services\ClimateDataService;
use Illuminate\Console\Command;

/**
 * Reads all stored ERA5 files of a place again and recomputes, without downloading.
 */
class ReimportClimateData extends Command
{
    protected $signature = 'climate:reimport {place : Key of the place}';

    protected $description = 'Read stored ERA5 files of a place again and recompute its climate data';

    public function handle(ClimateDataService $climateData): int
    {
        $place = Place::query()->where('key', $this->argument('place'))->first();

        if ($place === null) {
            $this->error('Place not found.');

            return self::FAILURE;
        }

        $imports = $place->climateImports()
            ->where('status', ClimateImport::STATUS_IMPORTED)
            ->orderBy('date_from')
            ->orderBy('id')
            ->get();

        foreach ($imports as $import) {
            try {
                $days = $climateData->importDays($import);
                $this->line("Import {$import->id} ({$import->target}): {$days} days");
            } catch (ClimateDataException $exception) {
                $this->error("Import {$import->id}: {$exception->getMessage()}");

                return self::FAILURE;
            }
        }

        $climateData->computeNormals($place);
        $this->info("{$place->key}: status {$place->refresh()->climate_status->value}");

        return self::SUCCESS;
    }
}
