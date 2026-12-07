<?php

namespace App\Filament\Resources\AttractionResource\Pages;

use App\Filament\Resources\AttractionResource;
use App\Models\Attraction;
use Filament\Resources\Pages\CreateRecord;

class CreateAttraction extends CreateRecord
{
    protected static string $resource = AttractionResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->record]);
    }

    protected function afterValidate(): void
    {
        AttractionResource::validateFactsTopics(new Attraction, $this->form->getRawState());
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['facts_topics'] = AttractionResource::normalizeFactsTopics($data['facts_topics'] ?? null);

        return $data;
    }

    protected function afterCreate(): void
    {
        // Generate widgets after creating
        $this->record->generateWidgets();
        $this->record->save();
    }
}
