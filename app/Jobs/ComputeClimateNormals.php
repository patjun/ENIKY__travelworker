<?php

namespace App\Jobs;

use App\Enums\ClimateStatus;
use App\Models\ClimateImport;
use App\Models\Place;
use App\Services\ClimateDataService;
use App\Services\ClimateNotifier;
use App\Services\PlacePushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Computes the climate normals of a place after all imports of a batch are done and reports the result.
 */
class ComputeClimateNormals implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public int $placeId, public string $batchId) {}

    public function handle(ClimateDataService $climateData, ClimateNotifier $notifier, PlacePushService $pushService): void
    {
        $place = Place::find($this->placeId);

        if ($place === null) {
            return;
        }

        $imports = ClimateImport::query()->where('batch_id', $this->batchId)->get();
        $triggeredBy = $imports->first()?->triggered_by;
        $failed = $imports->where('status', ClimateImport::STATUS_FAILED);

        if (! $place->climateDays()->whereNotNull('temp_max')->exists()) {
            $notifier->notify(
                "Klimadaten für {$place->name_de} konnten nicht geladen werden",
                $failed->pluck('error')->filter()->implode("\n"),
                'danger',
                $triggeredBy,
            );

            return;
        }

        $climateData->computeNormals($place);
        $place->refresh();

        $notes = $place->climate_notes ?? [];

        foreach ($failed as $import) {
            $notes[] = ($import->target === ClimateImport::TARGET_SEA ? 'Wassertemperatur' : 'Luft und Niederschlag')
                .' konnte nicht geladen werden: '.$import->error;
        }

        $place->update(['climate_notes' => $notes]);

        if ($place->climate_status === ClimateStatus::Review) {
            $notifier->notify("Klimadaten für {$place->name_de} prüfen", implode("\n", $notes), 'warning', $triggeredBy);

            return;
        }

        $notifier->notify(
            "Klimadaten für {$place->name_de} aktualisiert",
            implode("\n", $notes),
            $notes === [] ? 'success' : 'warning',
            $triggeredBy,
        );

        $this->pushIfChanged($place, $pushService, $notifier, $triggeredBy);
    }

    /**
     * Sends ok or released data to WordPress when the JSON changed; a failure is reported but keeps the status (review R5).
     */
    private function pushIfChanged(Place $place, PlacePushService $pushService, ClimateNotifier $notifier, ?int $triggeredBy): void
    {
        try {
            $pushService->push($place, onlyIfChanged: true);
        } catch (Throwable $exception) {
            Log::error("Travel season push failed for {$place->key}", ['error' => $exception->getMessage()]);

            $notifier->notify(
                "Klimadaten für {$place->name_de}: Senden an WordPress fehlgeschlagen",
                $exception->getMessage(),
                'danger',
                $triggeredBy,
            );
        }
    }

    public function failed(?Throwable $exception): void
    {
        $place = Place::find($this->placeId);

        app(ClimateNotifier::class)->notify(
            'Klimadaten für '.($place->name_de ?? "Ort {$this->placeId}").' konnten nicht berechnet werden',
            (string) $exception?->getMessage(),
            'danger',
        );
    }
}
