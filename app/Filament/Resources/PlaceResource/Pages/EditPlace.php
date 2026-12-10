<?php

namespace App\Filament\Resources\PlaceResource\Pages;

use App\Enums\ClimateStatus;
use App\Filament\Resources\PlaceResource;
use App\Models\Place;
use App\Services\ClimateDataService;
use App\Services\ClimateFetchService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditPlace extends EditRecord
{
    protected static string $resource = PlaceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('fetchClimate')
                ->label('Klimadaten abrufen')
                ->icon('heroicon-o-cloud-arrow-down')
                ->visible(fn (Place $record): bool => PlaceResource::canEdit($record))
                ->disabled(fn (Place $record, ClimateFetchService $fetchService): bool => $fetchService->hasOpenImports($record))
                ->tooltip(fn (Place $record, ClimateFetchService $fetchService): ?string => $fetchService->hasOpenImports($record) ? 'Ein Abruf läuft noch.' : null)
                ->requiresConfirmation()
                ->modalHeading('Klimadaten abrufen?')
                ->modalDescription('Holt alle Tageswerte ab 1991 bei Copernicus. Das dauert meist wenige Minuten; das Ergebnis kommt als Meldung in die Glocke.')
                ->action(function (Place $record, ClimateFetchService $fetchService): void {
                    $fetchService->startFullFetch($record, auth()->user());

                    Notification::make()->title('Abruf gestartet')->body('Das Ergebnis kommt als Meldung in die Glocke.')->success()->send();
                }),
            Actions\Action::make('recomputeClimate')
                ->label('Neu berechnen')
                ->icon('heroicon-o-calculator')
                ->color('gray')
                ->visible(fn (Place $record): bool => PlaceResource::canEdit($record) && $record->climateDays()->exists())
                ->action(function (Place $record, ClimateDataService $climateData): void {
                    $climateData->computeNormals($record);
                    $this->refreshFormData(['climate_status']);

                    Notification::make()->title('Neu berechnet: '.$record->refresh()->climate_status->label())->success()->send();
                }),
            Actions\Action::make('releaseClimate')
                ->label('Freigeben')
                ->icon('heroicon-o-check-badge')
                ->color('success')
                ->visible(fn (Place $record): bool => $record->climate_status === ClimateStatus::Review && PlaceResource::canEdit($record))
                ->requiresConfirmation()
                ->modalHeading('Klimadaten freigeben?')
                ->modalDescription('Die berechneten Werte 1991–2020 werden als Referenzwerte übernommen und ersetzen vorhandene Referenzwerte. Spätere Berechnungen werden gegen diese Werte geprüft.')
                ->action(function (Place $record, ClimateDataService $climateData): void {
                    $climateData->release($record);
                    $this->refreshFormData(['climate_status']);

                    Notification::make()->title('Klimadaten freigegeben')->success()->send();
                }),
            Actions\DeleteAction::make(),
        ];
    }
}
