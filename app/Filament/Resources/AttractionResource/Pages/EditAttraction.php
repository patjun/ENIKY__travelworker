<?php

namespace App\Filament\Resources\AttractionResource\Pages;

use App\Filament\Actions\CopyAttractionAction;
use App\Filament\Actions\SyncAttractionsAction;
use App\Filament\Resources\AttractionResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditAttraction extends EditRecord
{
    protected static string $resource = AttractionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            SyncAttractionsAction::page(),
            CopyAttractionAction::page(),
            Actions\DeleteAction::make(),
        ];
    }

    protected function afterValidate(): void
    {
        AttractionResource::validateFactsTopics(clone $this->getRecord(), $this->form->getRawState());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['facts_topics'] = AttractionResource::normalizeFactsTopics($data['facts_topics'] ?? null);

        return $data;
    }

    protected function afterSave(): void
    {
        // Generate widgets after saving
        $this->record->generateWidgets();
        $this->record->save();
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Attraction saved and widgets generated';
    }
}
