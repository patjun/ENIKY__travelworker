<?php

namespace App\Console\Commands;

use App\Models\Place;
use App\Services\ClimateFetchService;
use Illuminate\Console\Command;

/**
 * Monthly run: fetches missing months and the last three months again for every place with climate data (review R10).
 */
class UpdateClimateData extends Command
{
    protected $signature = 'climate:update {place? : Key of a single place}';

    protected $description = 'Fetch new ERA5 months for places with climate data';

    public function handle(ClimateFetchService $fetchService): int
    {
        $places = Place::query()
            ->whereHas('climateDays')
            ->when($this->argument('place'), fn ($query, string $key) => $query->where('key', $key))
            ->get();

        foreach ($places as $place) {
            if ($fetchService->hasOpenImports($place)) {
                $this->warn("{$place->key}: a fetch is still running, skipped.");

                continue;
            }

            $fetchService->startUpdate($place);
            $this->info("{$place->key}: update requested.");
        }

        return self::SUCCESS;
    }
}
