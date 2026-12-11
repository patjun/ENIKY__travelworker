<?php

namespace App\Console\Commands;

use App\Models\Place;
use App\Services\PlacePayloadBuilder;
use App\Services\PlacePushService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Sends the travel season data of one or all places to WordPress, or prints the JSON with --dry-run.
 */
class PushPlacesToWordPress extends Command
{
    protected $signature = 'travel:push {place? : Key of a single place} {--dry-run : Print the JSON without sending}';

    protected $description = 'Send travel season data of places to WordPress';

    public function handle(PlacePayloadBuilder $builder, PlacePushService $pushService): int
    {
        $places = Place::query()
            ->when($this->argument('place'), fn ($query, string $key) => $query->where('key', $key))
            ->orderBy('key')
            ->get();

        if ($places->isEmpty()) {
            $this->error('No place found.');

            return self::FAILURE;
        }

        $failed = false;

        foreach ($places as $place) {
            if ($this->option('dry-run')) {
                foreach (PlacePushService::LANGUAGES as $language) {
                    $this->line("{$place->key} ({$language}):");
                    $this->line((string) json_encode($builder->build($place, $language), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
                }

                continue;
            }

            try {
                $pushService->push($place);
                $this->info("{$place->key}: sent.");
            } catch (Throwable $exception) {
                $failed = true;
                $this->error("{$place->key}: {$exception->getMessage()}");
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
