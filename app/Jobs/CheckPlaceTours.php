<?php

namespace App\Jobs;

use App\Enums\TourEntry;
use App\Models\Place;
use App\Models\PlaceTour;
use App\Services\Tours\TourAlertService;
use App\Services\Tours\TourCheckService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Nightly check of all tours of a place in one language (C5, M3, O1): updates status, alerts and pushes on change.
 *
 * Hand-entered GYG tours are checked within a budget (D63): at most MANUAL_BUDGET due tours per run, oldest attempt
 * first, with a pause between the DataForSEO calls.
 */
class CheckPlaceTours implements ShouldQueue
{
    use Queueable;

    public const MANUAL_BUDGET = 5;

    public const MANUAL_PAUSE_SECONDS = 2;

    public int $tries = 1;

    public int $timeout = 85;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Place $place, public string $language) {}

    public function handle(TourCheckService $checker, TourAlertService $alerts): void
    {
        $tours = $this->place->tours()->get();
        $changed = false;

        foreach ($tours->where('entry', TourEntry::Api) as $tour) {
            $changed = $this->checkTour($checker, $tour) || $changed;
        }

        foreach ($this->dueManualTours($checker, $tours)->values() as $index => $tour) {
            if ($index > 0) {
                Sleep::for(self::MANUAL_PAUSE_SECONDS)->seconds();
            }

            $changed = $this->checkTour($checker, $tour) || $changed;
        }

        $alerts->update($this->place, $this->language);

        if ($changed) {
            PushPlaceToWordPress::dispatchDelayed($this->place, $this->language);
        }
    }

    /**
     * @param  Collection<int, PlaceTour>  $tours
     * @return Collection<int, PlaceTour>
     */
    private function dueManualTours(TourCheckService $checker, Collection $tours): Collection
    {
        return $tours
            ->filter(fn (PlaceTour $tour): bool => $tour->entry === TourEntry::Manual
                && $checker->canCheckManual($tour, $this->language)
                && $checker->isDue($tour, $this->language))
            ->sortBy(fn (PlaceTour $tour): string => $tour->{"check_attempted_at_{$this->language}"}?->format('YmdHis') ?? '')
            ->take(self::MANUAL_BUDGET);
    }

    private function checkTour(TourCheckService $checker, PlaceTour $tour): bool
    {
        try {
            return $checker->check($tour, $this->language);
        } catch (Throwable $exception) {
            Log::warning("Tour check failed for {$this->place->key} {$tour->provider->value} {$tour->product_code} ({$this->language})", [
                'error' => $exception->getMessage(),
            ]);

            return false;
        }
    }
}
