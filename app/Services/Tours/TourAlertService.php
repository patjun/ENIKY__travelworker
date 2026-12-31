<?php

namespace App\Services\Tours;

use App\Enums\TourEntry;
use App\Enums\TourStatus;
use App\Enums\TravelSeason;
use App\Filament\Resources\PlaceResource;
use App\Models\Place;
use App\Models\PlaceTour;
use App\Services\ClimateNotifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Bell notifications about tours (D58, M3): running out of spare tours per page and language (from the slots), and GYG checks that
 * have not given a definite result for weeks. The reported state lives in places.tour_alerts.
 */
class TourAlertService
{
    public const LEVEL_NO_SPARE = 'no_spare';

    public const LEVEL_GAP = 'gap';

    public const GYG_NOTICE_KEY = 'gyg_manual_check';

    public const SHOWN_TOURS = TourHtmlRenderer::SHOWN_TOURS;

    public const GYG_BLOCKED_DAYS = 28;

    public function __construct(private readonly ClimateNotifier $notifier, private readonly TourHtmlRenderer $renderer) {}

    /**
     * Updates the season levels of the language and the GYG notice; notifies only when a level turns non-empty.
     */
    public function update(Place $place, string $language): void
    {
        $notifications = DB::transaction(function () use ($place, $language): array {
            $locked = Place::query()->lockForUpdate()->findOrFail($place->id);
            $tours = $locked->tours()->with('slots')->get();
            $alerts = $locked->tour_alerts ?? [];
            $notifications = [];

            foreach (TravelSeason::cases() as $season) {
                $key = "{$season->value}.{$language}";
                $level = $this->level($tours->filter(fn (PlaceTour $tour): bool => $tour->isOn($season, $language)), $season, $language);

                if ($level === null) {
                    unset($alerts[$key]);

                    continue;
                }

                if (($alerts[$key] ?? null) !== $level) {
                    $notifications[] = $this->seasonNotification($locked, $season, $language, $level);
                }

                $alerts[$key] = $level;
            }

            $gygNotification = $this->updateGygNotice($locked, $tours, $alerts);

            if ($gygNotification !== null) {
                $notifications[] = $gygNotification;
            }

            $locked->update(['tour_alerts' => $alerts]);
            $place->setAttribute('tour_alerts', $alerts);

            return $notifications;
        });

        $url = $this->editUrl($place);

        foreach ($notifications as $notification) {
            $this->notifier->notify($notification['title'], $notification['body'], $notification['status'], url: $url);
        }
    }

    /**
     * Counts the tours that get a card, so the level matches what the page shows.
     *
     * @param  Collection<int, PlaceTour>  $tours
     */
    private function level(Collection $tours, TravelSeason $season, string $language): ?string
    {
        if ($tours->every(fn (PlaceTour $tour): bool => $tour->statusFor($language) === TourStatus::Unknown)) {
            return null;
        }

        $active = $this->renderer->renderableTours($tours, $season, $language)->count();

        return match (true) {
            $active < self::SHOWN_TOURS => self::LEVEL_GAP,
            $active === self::SHOWN_TOURS => self::LEVEL_NO_SPARE,
            default => null,
        };
    }

    /**
     * @return array{title: string, body: string, status: string}
     */
    private function seasonNotification(Place $place, TravelSeason $season, string $language, string $level): array
    {
        $prefix = "{$place->name_de} · {$season->label()} · ".strtoupper($language);

        return $level === self::LEVEL_GAP
            ? ['title' => "{$prefix}: weniger als drei Touren", 'body' => 'Auf der Seite fehlen Touren. Bitte neue Touren auswählen.', 'status' => 'danger']
            : ['title' => "{$prefix}: keine Ersatztour mehr", 'body' => 'Es sind nur noch drei Touren aktiv. Fällt eine weg, entsteht eine Lücke.', 'status' => 'warning'];
    }

    /**
     * Once a month while no hand-entered GYG tour got a definite result for four weeks although checks were attempted.
     *
     * @param  Collection<int, PlaceTour>  $tours
     * @param  array<string, string>  $alerts
     * @return array{title: string, body: string, status: string}|null
     */
    private function updateGygNotice(Place $place, Collection $tours, array &$alerts): ?array
    {
        if (! $this->gygChecksBlocked($tours->where('entry', TourEntry::Manual))) {
            unset($alerts[self::GYG_NOTICE_KEY]);

            return null;
        }

        $lastNotice = isset($alerts[self::GYG_NOTICE_KEY]) ? Carbon::parse($alerts[self::GYG_NOTICE_KEY]) : null;

        if ($lastNotice !== null && $lastNotice->gt(now()->subMonth())) {
            return null;
        }

        $alerts[self::GYG_NOTICE_KEY] = now()->toDateString();

        return [
            'title' => "{$place->name_de}: GYG-Links bitte von Hand prüfen",
            'body' => 'Die automatische Prüfung der GetYourGuide-Touren hat seit vier Wochen kein Ergebnis geliefert.',
            'status' => 'warning',
        ];
    }

    /**
     * @param  Collection<int, PlaceTour>  $manualTours
     */
    private function gygChecksBlocked(Collection $manualTours): bool
    {
        if ($manualTours->isEmpty()) {
            return false;
        }

        $latestAttempt = $this->latest($manualTours, 'check_attempted_at');
        $latestResult = $this->latest($manualTours, 'last_result_at');

        if ($latestAttempt === null || ($latestResult !== null && $latestAttempt->lte($latestResult))) {
            return false;
        }

        $since = $latestResult ?? $manualTours->min('created_at');

        return $since !== null && $since->lte(now()->subDays(self::GYG_BLOCKED_DAYS));
    }

    /**
     * @param  Collection<int, PlaceTour>  $tours
     */
    private function latest(Collection $tours, string $column): ?Carbon
    {
        return $tours
            ->flatMap(fn (PlaceTour $tour): array => [$tour->{"{$column}_de"}, $tour->{"{$column}_en"}])
            ->filter()
            ->max();
    }

    /**
     * The place edit page for the notification button; null when Filament cannot build it.
     */
    private function editUrl(Place $place): ?string
    {
        try {
            return PlaceResource::getUrl('edit', ['record' => $place]);
        } catch (Throwable $exception) {
            Log::info('Tour alert without link to the place', ['error' => $exception->getMessage()]);

            return null;
        }
    }
}
