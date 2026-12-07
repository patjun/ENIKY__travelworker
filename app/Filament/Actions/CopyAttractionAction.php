<?php

namespace App\Filament\Actions;

use App\Filament\Resources\AttractionResource;
use App\Models\Attraction;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Tables\Actions\Action as TableAction;

class CopyAttractionAction
{
    private const MODAL_DESCRIPTION = 'Legt eine neue Attraktion mit allen Daten an. Vor dem Titel steht „Kopie “ bzw. „Copy “. Danach öffnet sich die Kopie.';

    /**
     * Button on the edit page that copies the attraction and opens the copy.
     */
    public static function page(): Action
    {
        return Action::make('copy')
            ->label('Kopieren')
            ->icon('heroicon-o-document-duplicate')
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading('Attraktion kopieren?')
            ->modalDescription(self::MODAL_DESCRIPTION)
            ->modalSubmitActionLabel('Kopieren')
            ->visible(fn (): bool => AttractionResource::canCreate())
            ->action(fn (Attraction $record, Action $action) => static::copy($record, $action));
    }

    /**
     * Row button in the list that copies the attraction and opens the copy.
     */
    public static function row(): TableAction
    {
        return TableAction::make('copy')
            ->label('Kopieren')
            ->icon('heroicon-o-document-duplicate')
            ->color('gray')
            ->requiresConfirmation()
            ->modalHeading('Attraktion kopieren?')
            ->modalDescription(self::MODAL_DESCRIPTION)
            ->modalSubmitActionLabel('Kopieren')
            ->visible(fn (): bool => AttractionResource::canCreate())
            ->action(fn (Attraction $record, TableAction $action) => static::copy($record, $action));
    }

    private static function copy(Attraction $record, Action|TableAction $action): void
    {
        $copy = $record->duplicate();

        Notification::make()
            ->title("„{$copy->name}“ angelegt")
            ->success()
            ->send();

        $action->redirect(AttractionResource::getUrl('edit', ['record' => $copy]));
    }
}
