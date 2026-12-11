<?php

namespace App\Filament\Resources\PlaceResource\Pages;

use App\Enums\ClimateStatus;
use App\Filament\Resources\PlaceResource;
use App\Models\Place;
use App\Services\ClimateDataService;
use App\Services\ClimateFetchService;
use App\Services\PlacePayloadBuilder;
use App\Services\PlacePushService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\HtmlString;
use Throwable;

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
            Actions\ActionGroup::make([
                Actions\Action::make('viewJson')
                    ->label('JSON ansehen')
                    ->icon('heroicon-o-code-bracket')
                    ->modalHeading('JSON für WordPress')
                    ->modalContent(fn (Place $record, PlacePayloadBuilder $builder): HtmlString => new HtmlString(
                        collect(PlacePushService::LANGUAGES)->map(fn (string $language): string => '<h3 class="mb-2 text-sm font-semibold">'.strtoupper($language).'</h3>'
                            .'<pre class="mb-4 max-h-[60vh] overflow-auto rounded-lg bg-gray-50 p-4 text-xs dark:bg-gray-900">'
                            .e((string) json_encode($builder->build($record, $language), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
                            .'</pre>')->implode('')
                    ))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Schließen'),
                Actions\Action::make('pushToWordPress')
                    ->label('An WordPress senden')
                    ->icon('heroicon-o-paper-airplane')
                    ->visible(fn (Place $record): bool => PlaceResource::canEdit($record))
                    ->requiresConfirmation()
                    ->modalDescription(fn (Place $record): string => $record->climate_status->isPublishable()
                        ? 'Sendet Ort, Klimadaten, Monatsbewertungen und Events an WordPress.'
                        : 'Die Klimadaten sind nicht freigegeben und werden nicht mitgesendet. WordPress behält die zuletzt gesendeten Klimawerte.')
                    ->action(function (Place $record, PlacePushService $pushService): void {
                        try {
                            $pushService->push($record);
                        } catch (Throwable $exception) {
                            Notification::make()->title('Senden fehlgeschlagen')->body($exception->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()->title('An WordPress gesendet')->success()->send();
                    }),
            ])
                ->label('WordPress')
                ->icon('heroicon-o-globe-alt')
                ->button()
                ->color('gray'),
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
