<?php

namespace App\Jobs;

use App\Models\Place;
use App\Services\ClimateNotifier;
use App\Services\PlacePushService;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends one language of a place to WordPress when its JSON changed (C5, O7).
 *
 * Unique per place and language and dispatched with a delay, so several changes in a row lead to one push. The lock
 * ends when the push starts, so a change made during a running push queues the next one.
 */
class PushPlaceToWordPress implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public const DELAY_SECONDS = 30;

    public int $tries = 1;

    public bool $deleteWhenMissingModels = true;

    public int $timeout = 85;

    public function __construct(public Place $place, public string $language) {}

    public static function dispatchDelayed(Place $place, string $language): void
    {
        static::dispatch($place, $language)->delay(now()->addSeconds(self::DELAY_SECONDS));
    }

    public static function dispatchDelayedForAllLanguages(Place $place): void
    {
        foreach (PlacePushService::LANGUAGES as $language) {
            static::dispatchDelayed($place, $language);
        }
    }

    public function uniqueId(): string
    {
        return "{$this->place->id}-{$this->language}";
    }

    public function handle(PlacePushService $pushService): void
    {
        $pushService->pushLanguage($this->place, $this->language, onlyIfChanged: true);
    }

    public function failed(?Throwable $exception): void
    {
        app(ClimateNotifier::class)->notify(
            "{$this->place->name_de}: Senden an WordPress (".strtoupper($this->language).') fehlgeschlagen',
            (string) $exception?->getMessage(),
            'danger',
        );
    }
}
