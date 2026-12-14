<?php

namespace App\Console\Commands;

use App\Jobs\CheckPlaceTours;
use App\Models\Place;
use App\Services\PlacePushService;
use Illuminate\Console\Command;

/**
 * Queues the nightly tour check per place with tours and per language (C5).
 */
class CheckTours extends Command
{
    protected $signature = 'tours:check {--place= : Key of a single place}';

    protected $description = 'Check the chosen tours of all places at the providers';

    public function handle(): int
    {
        $places = Place::query()
            ->whereHas('tours')
            ->when($this->option('place'), fn ($query, string $key) => $query->where('key', $key))
            ->orderBy('key')
            ->get();

        if ($places->isEmpty()) {
            if ($this->option('place')) {
                $this->error('No place with tours found.');

                return self::FAILURE;
            }

            $this->info('No place has tours.');

            return self::SUCCESS;
        }

        foreach ($places as $place) {
            foreach (PlacePushService::LANGUAGES as $language) {
                CheckPlaceTours::dispatch($place, $language);
            }

            $this->info("{$place->key}: check queued.");
        }

        return self::SUCCESS;
    }
}
