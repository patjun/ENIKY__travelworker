<?php

namespace App\Filament\Resources\PlaceResource\RelationManagers;

use App\Enums\TourEntry;
use App\Enums\TourProvider;
use App\Enums\TourStatus;
use App\Enums\TravelSeason;
use App\Exceptions\TourProviderException;
use App\Jobs\PushPlaceToWordPress;
use App\Models\Place;
use App\Models\PlaceTour;
use App\Models\PlaceTourSlot;
use App\Services\Tours\GetYourGuideClient;
use App\Services\Tours\GygTourUrl;
use App\Services\Tours\SeasonPeriod;
use App\Services\Tours\TourAlertService;
use App\Services\Tours\TourCheckService;
use App\Services\Tours\TourDescription;
use App\Services\Tours\TourOffer;
use App\Services\Tours\TourProviderClient;
use App\Services\Tours\ViatorClient;
use Closure;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Components\Tab;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Enums\MaxWidth;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Throwable;

/**
 * Tours of a place (C3, M1, M3, D64, D2 variant c): the tab "Alle Touren" lists every tour once, one tab per page and
 * language lists the tours placed there in their order. Provider search, hand-entered GYG tours, descriptions, pages,
 * order, checks and the manual review. Every change updates the tour alerts and pushes the place in both languages.
 */
class ToursRelationManager extends RelationManager
{
    protected static string $relationship = 'tours';

    protected static ?string $title = 'Touren';

    protected static ?string $modelLabel = 'Tour';

    protected static ?string $pluralModelLabel = 'Touren';

    protected static ?string $recordTitleAttribute = 'product_code';

    public const GYG_PARTNER_HINT = 'Ohne GYG_PARTNER_ID erscheinen keine GYG-Karten.';

    public const ALL_TAB = 'all';

    private const SEARCH_LANGUAGE = 'de';

    /**
     * Search results of the open "Touren suchen" dialog per season and filter state, so re-renders do not search again.
     * Locked, because the chosen tours are stored from it: the browser must not change it.
     *
     * @var array<string, array{options: array<string, string>, contents: array<string, array<string, mixed>>, failed: bool}>
     */
    #[Locked]
    public array $tourSearchCache = [];

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('edit places') ?? false;
    }

    /**
     * "Alle Touren" plus one tab per page and language ("{season}-{language}"); the badges count the slots.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $place = $this->getOwnerRecord();
        $counts = PlaceTourSlot::query()
            ->whereIn('place_tour_id', $place->tours()->reorder()->select('id'))
            ->toBase()
            ->selectRaw('season, language, count(*) as aggregate')
            ->groupBy('season', 'language')
            ->get()
            ->mapWithKeys(fn (object $row): array => [self::pageKey(TravelSeason::from($row->season), $row->language) => (int) $row->aggregate]);

        $tabs = [self::ALL_TAB => Tab::make('Alle Touren')->badge($place->tours()->count() ?: null)];

        foreach (TravelSeason::cases() as $season) {
            foreach (TourCheckService::LANGUAGES as $language) {
                $key = self::pageKey($season, $language);
                $tabs[$key] = Tab::make(self::pageLabel($season, $language))
                    ->badge($counts[$key] ?? null)
                    ->modifyQueryUsing(fn (Builder $query): Builder => $query
                        ->whereHas('slots', fn (Builder $slots): Builder => $slots->where('season', $season->value)->where('language', $language))
                        ->addSelect(['slot_position' => PlaceTourSlot::query()
                            ->select('position')
                            ->whereColumn('place_tour_id', 'place_tours.id')
                            ->where('season', $season->value)
                            ->where('language', $language)
                            ->limit(1)]));
            }
        }

        return $tabs;
    }

    /**
     * The page and language of the active tab, or null on "Alle Touren".
     *
     * @return array{0: TravelSeason, 1: string}|null
     */
    private function activePage(): ?array
    {
        [$season, $language] = array_pad(explode('-', (string) $this->activeTab, 2), 2, null);
        $season = TravelSeason::tryFrom((string) $season);

        if ($season === null || ! in_array($language, TourCheckService::LANGUAGES, true)) {
            return null;
        }

        return [$season, $language];
    }

    public static function pageKey(TravelSeason $season, string $language): string
    {
        return "{$season->value}-{$language}";
    }

    public static function pageLabel(TravelSeason $season, string $language): string
    {
        return $season->label().' '.strtoupper($language);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->reorder()->with(['slots', 'place.tours.slots']))
            ->description(fn (): ?string => $this->tableHint())
            ->reorderable('slot_position', fn (): bool => $this->activePage() !== null)
            ->defaultSort(fn (): string => $this->activePage() === null ? 'id' : 'slot_position')
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('provider_label')
                    ->label('Anbieter')
                    ->getStateUsing(fn (PlaceTour $record): string => $record->provider->label()
                        .($record->entry === TourEntry::Manual ? ' (manuell)' : '')),
                Tables\Columns\TextColumn::make('title')
                    ->label('Titel')
                    ->getStateUsing(fn (PlaceTour $record): string => $record->contentFor('de')['title']
                        ?? $record->contentFor('en')['title']
                        ?? $record->product_code)
                    ->description(fn (PlaceTour $record): ?string => $this->isMachineTranslated($record->contentFor('de')) ? 'maschinell übersetzt' : null)
                    ->wrap(),
                Tables\Columns\TextColumn::make('status_de')
                    ->label('Status DE')
                    ->badge()
                    ->formatStateUsing(fn (TourStatus $state): string => $state->label())
                    ->color(fn (TourStatus $state): string => $state->color()),
                Tables\Columns\TextColumn::make('status_en')
                    ->label('Status EN')
                    ->badge()
                    ->formatStateUsing(fn (TourStatus $state): string => $state->label())
                    ->color(fn (TourStatus $state): string => $state->color()),
                Tables\Columns\TextColumn::make('checked')
                    ->label('zuletzt geprüft')
                    ->getStateUsing(fn (PlaceTour $record): string => $this->datesPerLanguage($record, 'checked_at')),
                Tables\Columns\TextColumn::make('unavailable_since')
                    ->label('weg seit')
                    ->getStateUsing(fn (PlaceTour $record): string => $this->datesPerLanguage($record, 'unavailable_since')),
                Tables\Columns\TextColumn::make('pages')
                    ->label('Seiten')
                    ->getStateUsing(fn (PlaceTour $record): string => $this->pagesSummary($record))
                    ->visible(fn (): bool => $this->activePage() === null)
                    ->wrap(),
                Tables\Columns\IconColumn::make('shown')
                    ->label('gezeigt')
                    ->boolean()
                    ->getStateUsing(fn (PlaceTour $record): bool => $this->activePage() !== null && $record->isShown(...$this->activePage()))
                    ->visible(fn (): bool => $this->activePage() !== null),
            ])
            ->headerActions([
                $this->searchToursAction(),
                $this->addGygTourAction(),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->label('Bearbeiten')
                    ->form(fn (PlaceTour $record): array => $this->editSchema($record))
                    ->mutateRecordDataUsing(fn (array $data, PlaceTour $record): array => $this->editData($record))
                    ->using(fn (PlaceTour $record, array $data): PlaceTour => $this->updateTour($record, $data)),
                Tables\Actions\Action::make('check')
                    ->label(fn (PlaceTour $record): string => $record->entry === TourEntry::Manual ? 'Link jetzt prüfen' : 'Jetzt prüfen')
                    ->icon('heroicon-o-arrow-path')
                    ->action(fn (PlaceTour $record) => $this->checkNow($record)),
                Tables\Actions\Action::make('confirmOffered')
                    ->label('noch da')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (PlaceTour $record): bool => $this->isManualGyg($record))
                    ->action(fn (PlaceTour $record) => $this->confirmManual($record, true)),
                Tables\Actions\Action::make('confirmGone')
                    ->label('weg')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription('Die Tour gilt in allen Sprachen mit Adresse als nicht mehr angeboten; die nächste Tour rückt nach.')
                    ->visible(fn (PlaceTour $record): bool => $this->isManualGyg($record))
                    ->action(fn (PlaceTour $record) => $this->confirmManual($record, false)),
                Tables\Actions\Action::make('loadViatorDescription')
                    ->label('Beschreibung von Viator laden')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (PlaceTour $record): bool => $record->provider === TourProvider::Viator)
                    ->requiresConfirmation()
                    ->modalDescription('Beschreibung DE und EN werden durch den Text von Viator aus der letzten Prüfung ersetzt.')
                    ->action(fn (PlaceTour $record) => $this->loadViatorDescription($record)),
                Tables\Actions\Action::make('removeFromPage')
                    ->label('Von dieser Seite entfernen')
                    ->icon('heroicon-o-minus-circle')
                    ->color('gray')
                    ->visible(fn (): bool => $this->activePage() !== null)
                    ->action(fn (PlaceTour $record) => $this->removeFromActivePage($record)),
                Tables\Actions\DeleteAction::make()
                    ->after(fn () => $this->afterToursChanged()),
            ]);
    }

    /**
     * Writes the new order of the active page tab into the slots of that page and language, only for tours of this
     * place, then regenerates alerts and pages.
     *
     * @param  array<int | string>  $order
     */
    public function reorderTable(array $order): void
    {
        $page = $this->activePage();

        if ($page === null) {
            return;
        }

        [$season, $language] = $page;
        $ownTourIds = $this->getOwnerRecord()->tours()->whereKey(array_values($order))->pluck('id')->all();

        DB::transaction(function () use ($order, $ownTourIds, $season, $language): void {
            $position = 0;

            foreach ($order as $tourId) {
                if (! in_array((int) $tourId, $ownTourIds, true)) {
                    continue;
                }

                PlaceTourSlot::query()
                    ->where('place_tour_id', (int) $tourId)
                    ->where('season', $season->value)
                    ->where('language', $language)
                    ->update(['position' => ++$position]);
            }
        });

        $this->afterToursChanged();
    }

    private function tableHint(): ?string
    {
        $hints = [];

        if ($this->activePage() === null) {
            $hints[] = 'Touren im Reiter einer Seite suchen und hinzufügen; weitere Seiten je Sprache im Dialog „Bearbeiten“.';
        }

        if (! $this->hasGygPartnerId()) {
            $hints[] = self::GYG_PARTNER_HINT;
        }

        return $hints === [] ? null : implode(' ', $hints);
    }

    private function searchToursAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('searchTours')
            ->label('Touren suchen')
            ->icon('heroicon-o-magnifying-glass')
            ->visible(fn (): bool => $this->activePage() !== null)
            ->modalHeading(fn (): string => 'Touren suchen: '.self::pageLabel(...$this->activePage()))
            ->modalSubmitActionLabel('Hinzufügen')
            ->modalWidth(MaxWidth::FourExtraLarge)
            ->mountUsing(function (Form $form): void {
                $this->tourSearchCache = [];
                $form->fill();
            })
            ->form(fn (): array => $this->searchSchema(...$this->activePage()))
            ->action(function (array $data): void {
                [$season, $language] = $this->activePage();
                $this->addChosenTours($season, $language, $data);
            });
    }

    /**
     * @return array<int, Forms\Components\Component>
     */
    private function searchSchema(TravelSeason $season, string $language): array
    {
        $usesDates = fn (Get $get): bool => $season !== TravelSeason::Overview && (bool) $get('season_only');

        return [
            Forms\Components\Placeholder::make('provider_hints')
                ->hiddenLabel()
                ->content(fn (): string => implode(' ', $this->providerHints()))
                ->visible(fn (): bool => $this->providerHints() !== []),
            Forms\Components\Toggle::make('season_only')
                ->label('nur in dieser Saison')
                ->helperText(function () use ($season): ?string {
                    $period = SeasonPeriod::next($season, now());

                    return $period === null ? null : 'Verfügbar zwischen '.$period[0]->format('d.m.Y').' und '.$period[1]->format('d.m.Y').'.';
                })
                ->default(true)
                ->live()
                ->visible($season !== TravelSeason::Overview),
            Forms\Components\Actions::make([
                Forms\Components\Actions\Action::make('searchWithoutSeasonFilter')
                    ->label('ohne Saisonfilter suchen')
                    ->action(fn (Set $set) => $set('season_only', false)),
            ])->visible(fn (Get $get): bool => $usesDates($get) && $this->searchResult($season, $language, true)['failed']),
            Forms\Components\CheckboxList::make('selected')
                ->label('Treffer')
                ->options(fn (Get $get): array => $this->searchResult($season, $language, $usesDates($get))['options'])
                ->disableOptionWhen(fn (string $value): bool => in_array($value, $this->chosenKeys($season, $language), true))
                ->helperText(fn (Get $get): ?string => $this->searchResult($season, $language, $usesDates($get))['options'] === [] ? 'Keine Treffer.' : null),
        ];
    }

    /**
     * Search result for the page with or without its period, cached for the open dialog.
     *
     * @return array{options: array<string, string>, contents: array<string, array<string, mixed>>, failed: bool}
     */
    private function searchResult(TravelSeason $season, string $language, bool $withDates): array
    {
        $key = self::pageKey($season, $language).'|'.(int) $withDates;

        return $this->tourSearchCache[$key] ??= $this->search($season, $language, $withDates);
    }

    /**
     * @return array{options: array<string, string>, contents: array<string, array<string, mixed>>, failed: bool}
     */
    private function search(TravelSeason $season, string $language, bool $withDates): array
    {
        $period = $withDates ? SeasonPeriod::next($season, now()) : null;
        $chosen = $this->chosenKeys($season, $language);
        $result = ['options' => [], 'contents' => [], 'failed' => false];
        $failedProviders = [];

        foreach ($this->searchableProviders() as $provider => $client) {
            try {
                $offers = $client->search($this->getOwnerRecord(), self::SEARCH_LANGUAGE, $period[0] ?? null, $period[1] ?? null);
            } catch (TourProviderException $exception) {
                Log::warning("Tour search failed for {$this->getOwnerRecord()->key} ({$provider})", ['error' => $exception->getMessage()]);
                $failedProviders[] = TourProvider::from($provider)->label();

                continue;
            }

            foreach ($offers as $offer) {
                $key = "{$provider}:{$offer->productCode}";
                $result['options'][$key] = $this->offerLabel(TourProvider::from($provider), $offer)
                    .(in_array($key, $chosen, true) ? ' · schon gewählt' : '');
                $result['contents'][$key] = Arr::except($offer->toContent(), ['description']);
            }
        }

        if ($failedProviders !== []) {
            $result['failed'] = true;

            Notification::make()
                ->danger()
                ->title($period !== null ? 'Suche mit Saisonfilter fehlgeschlagen' : 'Suche fehlgeschlagen')
                ->body(implode(', ', $failedProviders).' hat nicht geantwortet.'
                    .($period !== null ? ' Mit „ohne Saisonfilter suchen“ ohne Datum erneut versuchen.' : ' Bitte später erneut versuchen.'))
                ->send();
        }

        return $result;
    }

    /**
     * Enabled providers whose search applies to this place (A7: GYG only with a search radius).
     *
     * @return array<string, TourProviderClient>
     */
    private function searchableProviders(): array
    {
        $providers = [];
        $viator = app(ViatorClient::class);
        $getYourGuide = app(GetYourGuideClient::class);

        if ($viator->isEnabled()) {
            $providers[TourProvider::Viator->value] = $viator;
        }

        if ($getYourGuide->isEnabled() && $this->getOwnerRecord()->gyg_radius_km) {
            $providers[TourProvider::Gyg->value] = $getYourGuide;
        }

        return $providers;
    }

    /**
     * @return list<string>
     */
    private function providerHints(): array
    {
        $hints = [];

        if (! app(ViatorClient::class)->isEnabled()) {
            $hints[] = 'Viator-Suche aus: kein VIATOR_API_KEY gesetzt.';
        }

        if (! app(GetYourGuideClient::class)->isEnabled()) {
            $hints[] = 'GYG-Touren über ‚GYG-Tour hinzufügen‘ eintragen.';
        } elseif (! $this->getOwnerRecord()->gyg_radius_km) {
            $hints[] = 'GYG-Suche aus: Für diesen Ort ist kein GYG-Umkreis eingetragen.';
        }

        return $hints;
    }

    private function offerLabel(TourProvider $provider, TourOffer $offer): string
    {
        $parts = [$provider->label(), $offer->title ?? $offer->productCode];

        if ($offer->rating !== null) {
            $parts[] = number_format($offer->rating, 1, ',', '.').'★'.($offer->reviewCount !== null ? " ({$offer->reviewCount})" : '');
        }

        if ($offer->priceFrom !== null) {
            $parts[] = 'ab '.number_format($offer->priceFrom, 0, ',', '.').' €';
        }

        if ($this->isMachineTranslated(['translation_source' => $offer->translationSource])) {
            $parts[] = 'maschinell übersetzt';
        }

        return implode(' · ', $parts);
    }

    /**
     * Puts the chosen hits at the end of the page in its language only (D5). A tour the place already has is reused
     * with its content (OV-6); a new one is created. Each placed tour is checked in both languages (D4), then new
     * Viator tours get their empty descriptions from the checked Viator text (D87).
     *
     * @param  array{selected?: list<string>, season_only?: bool}  $data
     */
    private function addChosenTours(TravelSeason $season, string $language, array $data): void
    {
        $withDates = $season !== TravelSeason::Overview && (bool) ($data['season_only'] ?? false);
        $contents = $this->searchResult($season, $language, $withDates)['contents'];
        $chosen = $this->chosenKeys($season, $language);
        $placed = collect();
        $created = collect();

        foreach ($data['selected'] ?? [] as $key) {
            [$provider, $productCode] = array_pad(explode(':', (string) $key, 2), 2, '');
            $provider = TourProvider::tryFrom($provider);

            if ($provider === null || $productCode === '' || in_array($key, $chosen, true)) {
                continue;
            }

            $tour = $this->existingTour($provider, $productCode);

            if ($tour === null) {
                $tour = $this->getOwnerRecord()->tours()->create([
                    'provider' => $provider,
                    'product_code' => $productCode,
                    'entry' => TourEntry::Api,
                    'content' => isset($contents[$key]) ? [self::SEARCH_LANGUAGE => $contents[$key]] : null,
                ]);
                $created->push($tour);
            }

            $tour->placeOn($season, $language);
            $placed->push($tour);
        }

        if ($placed->isEmpty()) {
            Notification::make()->warning()->title('Keine neue Tour gewählt')->send();

            return;
        }

        $this->checkTours($placed);
        $this->prefillDescriptions($created);
        $this->afterToursChanged();

        Notification::make()
            ->success()
            ->title($placed->count() === 1 ? '1 Tour hinzugefügt' : "{$placed->count()} Touren hinzugefügt")
            ->body($this->statusSummary($placed))
            ->send();
    }

    /**
     * Fills empty descriptions of new Viator tours from the Viator text stored by the check (D87, D3, D6).
     *
     * @param  Collection<int, PlaceTour>  $tours
     */
    private function prefillDescriptions(Collection $tours): void
    {
        foreach ($tours as $tour) {
            if ($tour->provider !== TourProvider::Viator) {
                continue;
            }

            foreach (TourCheckService::LANGUAGES as $language) {
                $description = $this->viatorDescription($tour, $language);

                if ($description !== null && blank($tour->descriptionFor($language))) {
                    $tour->{"description_{$language}"} = $description;
                }
            }

            $tour->save();
        }
    }

    /**
     * The Viator text of the last successful check in the language, converted and sanitized; null without text.
     */
    private function viatorDescription(PlaceTour $tour, string $language): ?string
    {
        $text = $tour->contentFor($language)['description'] ?? null;

        return is_string($text) ? TourDescription::sanitize(TourDescription::fromPlainText($text)) : null;
    }

    private function loadViatorDescription(PlaceTour $tour): void
    {
        $loaded = [];

        foreach (TourCheckService::LANGUAGES as $language) {
            $description = $this->viatorDescription($tour, $language);

            if ($description !== null) {
                $tour->{"description_{$language}"} = $description;
                $loaded[] = strtoupper($language);
            }
        }

        if ($loaded === []) {
            Notification::make()
                ->warning()
                ->title('Kein Text von Viator vorhanden')
                ->body('Die Tour wurde noch nicht erfolgreich geprüft. Bitte zuerst „Jetzt prüfen“.')
                ->send();

            return;
        }

        $tour->save();
        $this->afterToursChanged();

        Notification::make()->success()->title('Beschreibung von Viator geladen')->body(implode(', ', $loaded))->send();
    }

    private function removeFromActivePage(PlaceTour $tour): void
    {
        $page = $this->activePage();

        if ($page === null) {
            return;
        }

        $tour->removeFrom(...$page);
        $this->afterToursChanged();

        Notification::make()->success()->title('Tour von '.self::pageLabel(...$page).' entfernt')->send();
    }

    private function addGygTourAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('addGygTour')
            ->label('GYG-Tour hinzufügen')
            ->icon('heroicon-o-plus')
            ->visible(fn (): bool => ! app(GetYourGuideClient::class)->isEnabled() && $this->activePage() !== null)
            ->modalHeading(fn (): string => 'GYG-Tour hinzufügen: '.self::pageLabel(...$this->activePage()))
            ->modalSubmitActionLabel('Hinzufügen')
            ->form(fn (): array => $this->gygTourSchema(null))
            ->action(fn (array $data) => $this->createManualTour($data));
    }

    /**
     * Fields of a hand-entered GYG tour (M1). When editing, the address must not belong to another tour of the place;
     * when adding, such a tour is reused instead.
     *
     * @return array<int, Forms\Components\Component>
     */
    private function gygTourSchema(?PlaceTour $record): array
    {
        return [
            Forms\Components\Placeholder::make('partner_hint')
                ->hiddenLabel()
                ->content(self::GYG_PARTNER_HINT)
                ->visible(fn (): bool => ! $this->hasGygPartnerId()),
            Forms\Components\TextInput::make('url_de')
                ->label('Tour-Adresse DE')
                ->placeholder('https://www.getyourguide.de/…-t123456/')
                ->required()
                ->maxLength(500)
                ->rules([fn (): Closure => function (string $attribute, mixed $value, Closure $fail) use ($record): void {
                    $problem = GygTourUrl::problem((string) $value, 'de');

                    if ($problem !== null) {
                        $fail($problem);

                        return;
                    }

                    if ($record !== null && $this->isDuplicateGygTour((string) GygTourUrl::productCode((string) $value, 'de'), $record)) {
                        $fail('Diese Tour ist für den Ort schon eingetragen.');
                    }
                }]),
            Forms\Components\TextInput::make('title_de')
                ->label('Titel DE')
                ->required()
                ->maxLength(255),
            Forms\Components\TextInput::make('url_en')
                ->label('Tour-Adresse EN')
                ->placeholder('https://www.getyourguide.com/…-t123456/')
                ->maxLength(500)
                ->rules([fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                    $problem = GygTourUrl::problem((string) $value, 'en');

                    if ($problem !== null) {
                        $fail($problem);

                        return;
                    }

                    $germanCode = GygTourUrl::productCode((string) $get('url_de'), 'de');

                    if ($germanCode !== null && GygTourUrl::productCode((string) $value, 'en') !== $germanCode) {
                        $fail('Die EN-Adresse muss dieselbe Tour-Nummer wie die DE-Adresse haben.');
                    }
                }]),
            Forms\Components\TextInput::make('title_en')
                ->label('Titel EN')
                ->required(fn (Get $get): bool => filled($get('url_en')))
                ->maxLength(255),
        ];
    }

    /**
     * Adds the tour to the active page in its language only (D5); a GYG tour the place already has is reused with its
     * titles and addresses. The tour is checked in both languages (D4).
     *
     * @param  array{url_de: string, title_de: string, url_en?: ?string, title_en?: ?string}  $data
     */
    private function createManualTour(array $data): void
    {
        $page = $this->activePage();

        if ($page === null) {
            return;
        }

        $productCode = (string) GygTourUrl::productCode($data['url_de'], 'de');
        $tour = $this->existingTour(TourProvider::Gyg, $productCode);
        $reused = $tour !== null;

        $tour ??= $this->getOwnerRecord()->tours()->create([
            'provider' => TourProvider::Gyg,
            'product_code' => $productCode,
            'entry' => TourEntry::Manual,
            'content' => $this->manualContent($data),
        ]);

        $tour->placeOn(...$page);
        $this->checkTours(collect([$tour]));
        $this->afterToursChanged();

        Notification::make()
            ->success()
            ->title($reused ? 'Vorhandene GYG-Tour hinzugefügt' : 'GYG-Tour hinzugefügt')
            ->body(($reused ? "Die Tour war schon eingetragen; Titel und Adressen bleiben unverändert.\n" : '').$this->statusSummary(collect([$tour])))
            ->send();
    }

    /**
     * Fields of the edit dialog for every tour: GYG addresses for hand-entered tours, descriptions and pages.
     *
     * @return array<int, Forms\Components\Component>
     */
    private function editSchema(PlaceTour $record): array
    {
        $fields = $record->entry === TourEntry::Manual ? $this->gygTourSchema($record) : [];

        foreach (TourCheckService::LANGUAGES as $language) {
            $fields[] = Forms\Components\RichEditor::make("description_{$language}")
                ->label('Beschreibung '.strtoupper($language))
                ->toolbarButtons(['bold', 'link'])
                ->rules([fn (): Closure => TourDescription::httpsLinksRule()]);
        }

        foreach (['de' => 'Seiten Deutsch', 'en' => 'Seiten Englisch'] as $language => $label) {
            $fields[] = Forms\Components\CheckboxList::make("pages_{$language}")
                ->label($label)
                ->options(TravelSeason::options())
                ->columns(5);
        }

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    private function editData(PlaceTour $record): array
    {
        $data = [];

        if ($record->entry === TourEntry::Manual) {
            $data = [
                'url_de' => $record->contentFor('de')['url'] ?? null,
                'title_de' => $record->contentFor('de')['title'] ?? null,
                'url_en' => $record->contentFor('en')['url'] ?? null,
                'title_en' => $record->contentFor('en')['title'] ?? null,
            ];
        }

        foreach (TourCheckService::LANGUAGES as $language) {
            $data["description_{$language}"] = $record->descriptionFor($language);
            $data["pages_{$language}"] = array_map(fn (TravelSeason $season): string => $season->value, $record->seasonsIn($language));
        }

        return $data;
    }

    /**
     * Saves the dialog: GYG addresses (a changed address resets that language), sanitized descriptions and pages.
     * A new page or a changed address checks the tour in both languages.
     *
     * @param  array<string, mixed>  $data
     */
    private function updateTour(PlaceTour $tour, array $data): PlaceTour
    {
        $changedLanguages = $tour->entry === TourEntry::Manual ? $this->applyManualFields($tour, $data) : [];

        foreach (TourCheckService::LANGUAGES as $language) {
            $tour->{"description_{$language}"} = TourDescription::sanitize($data["description_{$language}"] ?? null);
        }

        $tour->save();
        $newPages = $this->syncPages($tour, $data);

        if ($changedLanguages !== [] || $newPages) {
            $this->checkTours(collect([$tour]));
        }

        $this->afterToursChanged();

        return $tour;
    }

    /**
     * Places the tour on the newly checked pages (at the end) and takes it off the unchecked ones.
     *
     * @param  array<string, mixed>  $data
     * @return bool whether the tour got a new page
     */
    private function syncPages(PlaceTour $tour, array $data): bool
    {
        $tour->load('slots');
        $added = false;

        foreach (TourCheckService::LANGUAGES as $language) {
            $wanted = array_filter(array_map(
                fn (mixed $value): ?TravelSeason => TravelSeason::tryFrom((string) $value),
                (array) ($data["pages_{$language}"] ?? []),
            ));
            $current = $tour->seasonsIn($language);

            foreach (TravelSeason::cases() as $season) {
                $isWanted = in_array($season, $wanted, true);
                $isCurrent = in_array($season, $current, true);

                if ($isWanted && ! $isCurrent) {
                    $tour->placeOn($season, $language);
                    $added = true;
                } elseif (! $isWanted && $isCurrent) {
                    $tour->removeFrom($season, $language);
                }
            }
        }

        return $added;
    }

    /**
     * Saves titles and addresses; a language whose address changed starts over as unknown.
     *
     * @param  array<string, mixed>  $data
     * @return list<string> languages whose address changed
     */
    private function applyManualFields(PlaceTour $tour, array $data): array
    {
        $content = $this->manualContent($data);
        $changedLanguages = array_values(array_filter(
            TourCheckService::LANGUAGES,
            fn (string $language): bool => ($tour->contentFor($language)['url'] ?? null) !== ($content[$language]['url'] ?? null),
        ));

        foreach ($changedLanguages as $language) {
            $this->resetLanguage($tour, $language);
        }

        $tour->product_code = (string) GygTourUrl::productCode($data['url_de'], 'de');
        $tour->content = $content;

        return $changedLanguages;
    }

    /**
     * @param  array{url_de: string, title_de: string, url_en?: ?string, title_en?: ?string}  $data
     * @return array<string, array{title: string, url: string}>
     */
    private function manualContent(array $data): array
    {
        $content = ['de' => ['title' => trim($data['title_de']), 'url' => GygTourUrl::normalize($data['url_de'])]];

        if (filled($data['url_en'] ?? null)) {
            $content['en'] = ['title' => trim((string) $data['title_en']), 'url' => GygTourUrl::normalize((string) $data['url_en'])];
        }

        return $content;
    }

    private function resetLanguage(PlaceTour $tour, string $language): void
    {
        $tour->{"status_{$language}"} = TourStatus::Unknown;
        $tour->{"checked_at_{$language}"} = null;
        $tour->{"check_attempted_at_{$language}"} = null;
        $tour->{"last_result_at_{$language}"} = null;
        $tour->{"unavailable_since_{$language}"} = null;
        $tour->{"missed_checks_{$language}"} = 0;
    }

    private function isDuplicateGygTour(string $productCode, PlaceTour $record): bool
    {
        if ($productCode === '') {
            return false;
        }

        return $this->getOwnerRecord()->tours()
            ->where('provider', TourProvider::Gyg->value)
            ->where('product_code', $productCode)
            ->whereKeyNot($record->getKey())
            ->exists();
    }

    private function existingTour(TourProvider $provider, string $productCode): ?PlaceTour
    {
        return $this->getOwnerRecord()->tours()
            ->where('provider', $provider->value)
            ->where('product_code', $productCode)
            ->first();
    }

    private function checkNow(PlaceTour $tour): void
    {
        $changed = $this->checkTours(collect([$tour]));

        app(TourAlertService::class)->update($this->getOwnerRecord(), 'de');
        app(TourAlertService::class)->update($this->getOwnerRecord(), 'en');

        if ($changed) {
            PushPlaceToWordPress::dispatchDelayedForAllLanguages($this->getOwnerRecord());
        }

        $checker = app(TourCheckService::class);
        $skipped = $tour->entry === TourEntry::Manual
            && ! $checker->canCheckManual($tour, 'de')
            && ! $checker->canCheckManual($tour, 'en');

        Notification::make()
            ->{$skipped ? 'warning' : 'success'}()
            ->title($skipped ? 'Prüfung nicht möglich' : 'Tour geprüft')
            ->body($skipped ? 'DataForSEO ist nicht eingerichtet; „noch da“ oder „weg“ von Hand setzen.' : $this->statusSummary(collect([$tour])))
            ->send();
    }

    private function confirmManual(PlaceTour $tour, bool $stillOffered): void
    {
        app(TourCheckService::class)->confirmManual($tour, $stillOffered);
        $this->afterToursChanged();

        Notification::make()
            ->success()
            ->title($stillOffered ? 'Tour als „noch da“ bestätigt' : 'Tour als „weg“ markiert')
            ->send();
    }

    /**
     * Checks the tours in both languages, ignoring the 7-day rule of manual tours; failures leave the tour unchanged.
     *
     * @param  Collection<int, PlaceTour>  $tours
     * @return bool whether any visible state changed
     */
    private function checkTours(Collection $tours): bool
    {
        $checker = app(TourCheckService::class);
        $changed = false;

        foreach ($tours as $tour) {
            foreach (TourCheckService::LANGUAGES as $language) {
                try {
                    $changed = $checker->check($tour, $language, force: true) || $changed;
                } catch (Throwable $exception) {
                    Log::warning("Tour check failed for {$this->getOwnerRecord()->key} {$tour->provider->value} {$tour->product_code} ({$language})", [
                        'error' => $exception->getMessage(),
                    ]);
                }
            }
        }

        return $changed;
    }

    private function afterToursChanged(): void
    {
        /** @var Place $place */
        $place = $this->getOwnerRecord();

        app(TourAlertService::class)->update($place, 'de');
        app(TourAlertService::class)->update($place, 'en');
        PushPlaceToWordPress::dispatchDelayedForAllLanguages($place);
    }

    /**
     * @param  Collection<int, PlaceTour>  $tours
     */
    private function statusSummary(Collection $tours): string
    {
        return $tours
            ->map(fn (PlaceTour $tour): string => ($tour->contentFor('de')['title'] ?? $tour->product_code)
                .': DE '.$tour->status_de->label().', EN '.$tour->status_en->label())
            ->implode("\n");
    }

    /**
     * @return list<string> keys "provider:product_code" of the tours already on the page in the language
     */
    private function chosenKeys(TravelSeason $season, string $language): array
    {
        return $this->getOwnerRecord()->tours()
            ->whereHas('slots', fn (Builder $slots): Builder => $slots->where('season', $season->value)->where('language', $language))
            ->get(['provider', 'product_code'])
            ->map(fn (PlaceTour $tour): string => "{$tour->provider->value}:{$tour->product_code}")
            ->all();
    }

    /**
     * Pages per language, e.g. "DE: Übersicht, Sommer · EN: Übersicht".
     */
    private function pagesSummary(PlaceTour $tour): string
    {
        $parts = [];

        foreach (TourCheckService::LANGUAGES as $language) {
            $seasons = $tour->seasonsIn($language);

            if ($seasons !== []) {
                $parts[] = strtoupper($language).': '.implode(', ', array_map(fn (TravelSeason $season): string => $season->label(), $seasons));
            }
        }

        return $parts === [] ? 'keine' : implode(' · ', $parts);
    }

    private function isManualGyg(PlaceTour $tour): bool
    {
        return $tour->entry === TourEntry::Manual && $tour->provider === TourProvider::Gyg;
    }

    /**
     * @param  array<string, mixed>  $content
     */
    private function isMachineTranslated(array $content): bool
    {
        return strtoupper((string) ($content['translation_source'] ?? '')) === 'MACHINE';
    }

    private function hasGygPartnerId(): bool
    {
        return filled(config('services.gyg.partner_id'));
    }

    private function datesPerLanguage(PlaceTour $tour, string $column): string
    {
        return collect(TourCheckService::LANGUAGES)
            ->map(function (string $language) use ($tour, $column): string {
                /** @var Carbon|null $date */
                $date = $tour->{"{$column}_{$language}"};

                return strtoupper($language).' '.($date?->format('d.m.Y') ?? '–');
            })
            ->implode(' · ');
    }
}
