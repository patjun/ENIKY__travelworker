<?php

namespace App\Jobs;

use App\Enums\TourEntry;
use App\Models\Place;
use App\Models\PlaceTour;
use App\Services\Tours\TourAlertService;
use App\Services\Tours\TourCheckService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Nightly check of the tours of a place in one language (C5, M3, O1): updates status, alerts and pushes on change.
 * Only tours placed on at least one page in that language are checked (D4).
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

    private bool $pushDispatched = false;

    public function __construct(public Place $place, public string $language) {}

    public function handle(TourCheckService $checker, TourAlertService $alerts): void
    {
        $tours = $this->place->tours()
            ->whereHas('slots', fn (Builder $query): Builder => $query->where('language', $this->language))
            ->get();

        foreach ($tours->where('entry', TourEntry::Api) as $tour) {
            $this->checkTour($checker, $tour);
        }

        foreach ($this->dueManualTours($checker, $tours)->values() as $index => $tour) {
            if ($index > 0) {
                Sleep::for(self::MANUAL_PAUSE_SECONDS)->seconds();
            }

            $this->checkTour($checker, $tour);
        }

        $alerts->update($this->place, $this->language);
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

    /**
     * Checks one tour and queues the push right after the first change, because the new status is already saved:
     * a later timeout or failure must not leave the page stale (the next night sees no change any more).
     */
    private function checkTour(TourCheckService $checker, PlaceTour $tour): void
    {
        try {
            $changed = $checker->check($tour, $this->language);
        } catch (Throwable $exception) {
            Log::warning("Tour check failed for {$this->place->key} {$tour->provider->value} {$tour->product_code} ({$this->language})", [
                'error' => $exception->getMessage(),
            ]);

            return;
        }

        if ($changed && ! $this->pushDispatched) {
            PushPlaceToWordPress::dispatchDelayed($this->place, $this->language);
            $this->pushDispatched = true;
        }
    }
}
