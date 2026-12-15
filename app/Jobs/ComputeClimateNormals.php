<?php

namespace App\Jobs;

use App\Enums\ClimateStatus;
use App\Models\ClimateImport;
use App\Models\Place;
use App\Services\ClimateDataService;
use App\Services\ClimateFetchService;
use App\Services\ClimateNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Computes the climate normals of a place after all imports of a batch are done and reports the result.
 *
 * Ok or released data is sent to WordPress by one queued PushPlaceToWordPress job per language, which only sends
 * a changed JSON and reports its own failure, so a slow WordPress cannot exceed this job's timeout (review R5).
 */
class ComputeClimateNormals implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 85;

    public function __construct(public int $placeId, public string $batchId) {}

    public function handle(ClimateDataService $climateData, ClimateNotifier $notifier): void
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

        $seaImported = $imports->contains(fn (ClimateImport $import): bool => $import->target === ClimateImport::TARGET_SEA
            && $import->status === ClimateImport::STATUS_IMPORTED);

        if ($seaImported && $place->sea_lat !== null && $place->sea_lon !== null && ! $place->climateDays()->whereNotNull('sea_temp')->exists()) {
            $notes[] = 'Keine Wassertemperatur: Copernicus liefert am Rasterpunkt '
                .ClimateFetchService::formatGridPoint(ClimateFetchService::seaGridPoint((float) $place->sea_lat, (float) $place->sea_lon))
                .' keine Meereswerte, die Rasterzelle gilt als Land. Meerpunkt weiter ins offene Wasser schieben, speichern und neu abrufen.';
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

        PushPlaceToWordPress::dispatchDelayedForAllLanguages($place);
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
