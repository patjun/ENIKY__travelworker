<?php

namespace App\Filament\Resources\PlaceResource\Pages;

use App\Enums\ClimateStatus;
use App\Filament\Resources\PlaceResource;
use App\Models\Place;
use App\Services\ClimateDataService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditPlace extends EditRecord
{
    protected static string $resource = PlaceResource::class;

    protected function getHeaderActions(): array
    {
        return [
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
