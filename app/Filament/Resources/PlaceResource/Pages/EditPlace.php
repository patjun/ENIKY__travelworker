<?php

namespace App\Filament\Resources\PlaceResource\Pages;

use App\Enums\ClimateMetric;
use App\Enums\ClimateStatus;
use App\Enums\TravelSeason;
use App\Exceptions\ResearchImportException;
use App\Filament\Resources\PlaceResource;
use App\Models\Place;
use App\Services\ClimateDataService;
use App\Services\ClimateFetchService;
use App\Services\PlacePayloadBuilder;
use App\Services\PlacePushService;
use App\Services\ResearchImporter;
use App\Services\ResearchPromptBuilder;
use Filament\Actions;
use Filament\Forms;
use Filament\Forms\Get;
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
                Actions\Action::make('researchPrompt')
                    ->label('Recherche-Prompt')
                    ->icon('heroicon-o-magnifying-glass')
                    ->modalHeading('Recherche-Prompt')
                    ->modalDescription('Prompt für eine KI-Recherche der Reisezeit-Seiten. Vorhandene Klimawerte stehen schon drin, fehlende fragt die KI zuerst ab.')
                    ->fillForm(fn (): array => [
                        'language' => 'de',
                        'with_ratings' => true,
                        'seasons' => TravelSeason::values(),
                        'year' => now()->year + 1,
                    ])
                    ->form([
                        Forms\Components\Grid::make(2)->schema([
                            Forms\Components\Radio::make('language')
                                ->label('Sprache')
                                ->options(['de' => 'Deutsch', 'en' => 'Englisch'])
                                ->inline()
                                ->live()
                                ->afterStateUpdated(fn (Forms\Set $set, ?string $state) => $set('with_ratings', $state !== 'en')),
                            Forms\Components\TextInput::make('year')
                                ->label('Reisejahr')
                                ->numeric()
                                ->minValue(2000)
                                ->maxValue(2100)
                                ->live(onBlur: true),
                        ]),
                        Forms\Components\Checkbox::make('with_ratings')
                            ->label('Teil A (Bewertungen und Events) abfragen')
                            ->helperText('Nur in einem Durchlauf je Ort nötig, sonst kommt Teil A doppelt.')
                            ->live(),
                        Forms\Components\CheckboxList::make('seasons')
                            ->label('Seiten')
                            ->options(TravelSeason::options())
                            ->columns(5)
                            ->live(),
                        Forms\Components\Placeholder::make('prompt')
                            ->hiddenLabel()
                            ->content(fn (Get $get, Place $record, ResearchPromptBuilder $builder): HtmlString => $this->researchPromptView(
                                $builder->build(
                                    $record,
                                    $get('language') === 'en' ? 'en' : 'de',
                                    array_values(array_filter(array_map(fn (mixed $season): ?TravelSeason => TravelSeason::tryFrom((string) $season), (array) $get('seasons')))),
                                    (int) ($get('year') ?: now()->year + 1),
                                    (bool) $get('with_ratings'),
                                )
                            )),
                    ])
                    ->modalWidth('5xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Schließen'),
                Actions\Action::make('importResearch')
                    ->label('Recherche importieren')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (Place $record): bool => PlaceResource::canEdit($record))
                    ->modalHeading('Recherche importieren')
                    ->modalDescription('Übernimmt Teil A der KI-Antwort: Monatsbewertungen und Events. Nur leere Werte werden gefüllt, vorhandene Events bleiben. Danach wie gewohnt an WordPress senden.')
                    ->form([
                        Forms\Components\Textarea::make('text')
                            ->label('Abschnitt „E. Import“ oder der Travelworker-Block')
                            ->required()
                            ->rows(14),
                    ])
                    ->modalSubmitActionLabel('Importieren')
                    ->action(function (array $data, Place $record, ResearchImporter $importer): void {
                        try {
                            $result = $importer->import($record, (string) $data['text']);
                        } catch (ResearchImportException $exception) {
                            Notification::make()->title('Import fehlgeschlagen')->body($exception->getMessage())->danger()->persistent()->send();

                            return;
                        }

                        $this->dispatch('research-imported');

                        Notification::make()
                            ->title('Recherche importiert')
                            ->body(new HtmlString(nl2br(e($result->summary()))))
                            ->color($result->problems === [] ? 'success' : 'warning')
                            ->icon($result->problems === [] ? 'heroicon-o-check-circle' : 'heroicon-o-exclamation-triangle')
                            ->persistent()
                            ->send();
                    }),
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
                ->label('Recherche & WordPress')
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
            Actions\Action::make('completeReferences')
                ->label('Referenzwerte ergänzen')
                ->icon('heroicon-o-plus-circle')
                ->color('gray')
                ->visible(fn (Place $record, ClimateDataService $climateData): bool => $record->climate_status !== ClimateStatus::Review
                    && PlaceResource::canEdit($record)
                    && $climateData->missingReferenceMetrics($record) !== [])
                ->requiresConfirmation()
                ->modalHeading('Referenzwerte ergänzen?')
                ->modalDescription(fn (Place $record, ClimateDataService $climateData): string => 'Für '.static::metricNames($climateData->missingReferenceMetrics($record))
                    .' gibt es noch keine Referenzwerte. Die berechneten Werte 1991–2020 werden übernommen, damit spätere Berechnungen auch dagegen geprüft werden. Vorhandene Referenzwerte bleiben unverändert.')
                ->action(function (Place $record, ClimateDataService $climateData): void {
                    $metrics = $climateData->missingReferenceMetrics($record);
                    $climateData->completeReferences($record);

                    Notification::make()->title('Referenzwerte ergänzt: '.static::metricNames($metrics))->success()->send();
                }),
            Actions\DeleteAction::make(),
        ];
    }

    private function researchPromptView(string $prompt): HtmlString
    {
        return new HtmlString(
            '<div x-data="{ copied: false }" class="space-y-2">'
            .'<button type="button" class="rounded-lg bg-primary-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-primary-500"'
            .' x-on:click="navigator.clipboard.writeText($refs.prompt.innerText); copied = true; setTimeout(() => copied = false, 2000)"'
            .' x-text="copied ? \'Kopiert\' : \'Kopieren\'">Kopieren</button>'
            .'<pre x-ref="prompt" class="max-h-[60vh] overflow-auto whitespace-pre-wrap rounded-lg bg-gray-50 p-4 text-xs dark:bg-gray-900">'
            .e($prompt)
            .'</pre></div>'
        );
    }

    /**
     * @param  list<ClimateMetric>  $metrics
     */
    protected static function metricNames(array $metrics): string
    {
        return implode(', ', array_map(fn (ClimateMetric $metric): string => $metric->label(), $metrics));
    }
}
