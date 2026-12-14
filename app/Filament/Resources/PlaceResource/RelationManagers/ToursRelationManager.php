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
use App\Services\Tours\GetYourGuideClient;
use App\Services\Tours\GygTourUrl;
use App\Services\Tours\SeasonPeriod;
use App\Services\Tours\TourAlertService;
use App\Services\Tours\TourCheckService;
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
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Locked;
use Throwable;

/**
 * Tours per season page of a place (C3, M1, M3, D64): provider search, hand-entered GYG tours, order, checks and the
 * manual review. Every change updates the tour alerts and pushes the place in both languages.
 */
class ToursRelationManager extends RelationManager
{
    protected static string $relationship = 'tours';

    protected static ?string $title = 'Touren';

    protected static ?string $modelLabel = 'Tour';

    protected static ?string $pluralModelLabel = 'Touren';

    protected static ?string $recordTitleAttribute = 'product_code';

    public const GYG_PARTNER_HINT = 'Ohne GYG_PARTNER_ID erscheinen keine GYG-Karten.';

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
     * One tab per season page; reordering works within the active tab, so positions stay per season.
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $counts = $this->getOwnerRecord()->tours()->toBase()
            ->reorder()
            ->selectRaw('season, count(*) as aggregate')
            ->groupBy('season')
            ->pluck('aggregate', 'season');

        $tabs = [];

        foreach (TravelSeason::cases() as $season) {
            $tabs[$season->value] = Tab::make($season->label())
                ->badge((int) ($counts[$season->value] ?? 0) ?: null)
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('season', $season->value));
        }

        return $tabs;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('place.tours'))
            ->description(fn (): ?string => $this->hasGygPartnerId() ? null : self::GYG_PARTNER_HINT)
            ->reorderable('position')
            ->defaultSort('position')
            ->paginated(false)
            ->columns([
                Tables\Columns\TextColumn::make('season')
                    ->label('Saison')
                    ->formatStateUsing(fn (TravelSeason $state): string => $state->label())
                    ->toggleable(isToggledHiddenByDefault: true),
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
                Tables\Columns\IconColumn::make('shown_de')
                    ->label('gezeigt DE')
                    ->boolean()
                    ->getStateUsing(fn (PlaceTour $record): bool => $record->isShown('de')),
                Tables\Columns\IconColumn::make('shown_en')
                    ->label('gezeigt EN')
                    ->boolean()
                    ->getStateUsing(fn (PlaceTour $record): bool => $record->isShown('en')),
            ])
            ->headerActions([
                $this->searchToursAction(),
                $this->addGygTourAction(),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->label('Bearbeiten')
                    ->visible(fn (PlaceTour $record): bool => $record->entry === TourEntry::Manual)
                    ->form(fn (PlaceTour $record): array => $this->gygTourSchema($record))
                    ->mutateRecordDataUsing(fn (array $data, PlaceTour $record): array => [
                        'url_de' => $record->contentFor('de')['url'] ?? null,
                        'title_de' => $record->contentFor('de')['title'] ?? null,
                        'url_en' => $record->contentFor('en')['url'] ?? null,
                        'title_en' => $record->contentFor('en')['title'] ?? null,
                    ])
                    ->using(fn (PlaceTour $record, array $data): PlaceTour => $this->updateManualTour($record, $data)),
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
                Tables\Actions\DeleteAction::make()
                    ->after(fn () => $this->afterToursChanged()),
            ]);
    }

    /**
     * Writes the new order of the active season tab, then regenerates alerts and the season pages.
     *
     * @param  array<int | string>  $order
     */
    public function reorderTable(array $order): void
    {
        parent::reorderTable($order);

        $this->afterToursChanged();
    }

    private function searchToursAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('searchTours')
            ->label('Touren suchen')
            ->icon('heroicon-o-magnifying-glass')
            ->modalHeading(fn (): string => 'Touren suchen: '.$this->activeSeason()->label())
            ->modalSubmitActionLabel('Hinzufügen')
            ->modalWidth(MaxWidth::FourExtraLarge)
            ->mountUsing(function (Form $form): void {
                $this->tourSearchCache = [];
                $form->fill();
            })
            ->form(fn (): array => $this->searchSchema($this->activeSeason()))
            ->action(fn (array $data) => $this->addChosenTours($this->activeSeason(), $data));
    }

    /**
     * @return array<int, Forms\Components\Component>
     */
    private function searchSchema(TravelSeason $season): array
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
            ])->visible(fn (Get $get): bool => $usesDates($get) && $this->searchResult($season, true)['failed']),
            Forms\Components\CheckboxList::make('selected')
                ->label('Treffer')
                ->options(fn (Get $get): array => $this->searchResult($season, $usesDates($get))['options'])
                ->disableOptionWhen(fn (string $value): bool => in_array($value, $this->chosenKeys($season), true))
                ->helperText(fn (Get $get): ?string => $this->searchResult($season, $usesDates($get))['options'] === [] ? 'Keine Treffer.' : null),
        ];
    }

    /**
     * Search result for the season with or without its period, cached for the open dialog.
     *
     * @return array{options: array<string, string>, contents: array<string, array<string, mixed>>, failed: bool}
     */
    private function searchResult(TravelSeason $season, bool $withDates): array
    {
        $key = $season->value.'|'.(int) $withDates;

        return $this->tourSearchCache[$key] ??= $this->search($season, $withDates);
    }

    /**
     * @return array{options: array<string, string>, contents: array<string, array<string, mixed>>, failed: bool}
     */
    private function search(TravelSeason $season, bool $withDates): array
    {
        $period = $withDates ? SeasonPeriod::next($season, now()) : null;
        $chosen = $this->chosenKeys($season);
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
                $result['contents'][$key] = $offer->toContent();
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
     * Appends the chosen hits at the end of the season, then checks each in both languages (C3).
     *
     * @param  array{selected?: list<string>, season_only?: bool}  $data
     */
    private function addChosenTours(TravelSeason $season, array $data): void
    {
        $withDates = $season !== TravelSeason::Overview && (bool) ($data['season_only'] ?? false);
        $contents = $this->searchResult($season, $withDates)['contents'];
        $chosen = $this->chosenKeys($season);
        $added = collect();

        foreach ($data['selected'] ?? [] as $key) {
            [$provider, $productCode] = array_pad(explode(':', (string) $key, 2), 2, '');
            $provider = TourProvider::tryFrom($provider);

            if ($provider === null || $productCode === '' || in_array($key, $chosen, true)) {
                continue;
            }

            $added->push($this->getOwnerRecord()->tours()->create([
                'season' => $season,
                'provider' => $provider,
                'product_code' => $productCode,
                'entry' => TourEntry::Api,
                'position' => $this->nextPosition($season),
                'content' => isset($contents[$key]) ? [self::SEARCH_LANGUAGE => $contents[$key]] : null,
            ]));
        }

        if ($added->isEmpty()) {
            Notification::make()->warning()->title('Keine neue Tour gewählt')->send();

            return;
        }

        $this->checkTours($added);
        $this->afterToursChanged();

        Notification::make()
            ->success()
            ->title($added->count() === 1 ? '1 Tour hinzugefügt' : "{$added->count()} Touren hinzugefügt")
            ->body($this->statusSummary($added))
            ->send();
    }

    private function addGygTourAction(): Tables\Actions\Action
    {
        return Tables\Actions\Action::make('addGygTour')
            ->label('GYG-Tour hinzufügen')
            ->icon('heroicon-o-plus')
            ->visible(fn (): bool => ! app(GetYourGuideClient::class)->isEnabled())
            ->modalSubmitActionLabel('Hinzufügen')
            ->fillForm(fn (): array => ['season' => $this->activeSeason()->value])
            ->form(fn (): array => $this->gygTourSchema(null))
            ->action(fn (array $data) => $this->createManualTour($data));
    }

    /**
     * Fields of a hand-entered GYG tour (M1); with a record the season is fixed and the tour itself is no duplicate.
     *
     * @return array<int, Forms\Components\Component>
     */
    private function gygTourSchema(?PlaceTour $record): array
    {
        $season = fn (Get $get): ?TravelSeason => $record?->season ?? TravelSeason::tryFrom((string) $get('season'));

        return [
            Forms\Components\Placeholder::make('partner_hint')
                ->hiddenLabel()
                ->content(self::GYG_PARTNER_HINT)
                ->visible(fn (): bool => ! $this->hasGygPartnerId()),
            Forms\Components\Select::make('season')
                ->label('Saison')
                ->options(TravelSeason::options())
                ->required()
                ->visible($record === null),
            Forms\Components\TextInput::make('url_de')
                ->label('Tour-Adresse DE')
                ->placeholder('https://www.getyourguide.de/…-t123456/')
                ->required()
                ->maxLength(500)
                ->rules([fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $season, $record): void {
                    $problem = GygTourUrl::problem((string) $value, 'de');

                    if ($problem !== null) {
                        $fail($problem);

                        return;
                    }

                    if ($this->isDuplicateGygTour($season($get), (string) GygTourUrl::productCode((string) $value, 'de'), $record)) {
                        $fail('Diese Tour ist für die Saison schon eingetragen.');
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
     * @param  array{season: string, url_de: string, title_de: string, url_en?: ?string, title_en?: ?string}  $data
     */
    private function createManualTour(array $data): void
    {
        $season = TravelSeason::from($data['season']);

        $tour = $this->getOwnerRecord()->tours()->create([
            'season' => $season,
            'provider' => TourProvider::Gyg,
            'product_code' => GygTourUrl::productCode($data['url_de'], 'de'),
            'entry' => TourEntry::Manual,
            'position' => $this->nextPosition($season),
            'content' => $this->manualContent($data),
        ]);

        $this->checkTours(collect([$tour]));
        $this->afterToursChanged();

        Notification::make()->success()->title('GYG-Tour hinzugefügt')->body($this->statusSummary(collect([$tour])))->send();
    }

    /**
     * Saves titles and addresses; a language whose address changed starts over as unknown and is checked again.
     *
     * @param  array{url_de: string, title_de: string, url_en?: ?string, title_en?: ?string}  $data
     */
    private function updateManualTour(PlaceTour $tour, array $data): PlaceTour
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
        $tour->save();

        if ($changedLanguages !== []) {
            $this->checkTours(collect([$tour]));
        }

        $this->afterToursChanged();

        return $tour;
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

    private function isDuplicateGygTour(?TravelSeason $season, string $productCode, ?PlaceTour $record): bool
    {
        if ($season === null || $productCode === '') {
            return false;
        }

        return $this->getOwnerRecord()->tours()
            ->where('season', $season->value)
            ->where('provider', TourProvider::Gyg->value)
            ->where('product_code', $productCode)
            ->when($record !== null, fn (Builder $query) => $query->whereKeyNot($record->getKey()))
            ->exists();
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
     * @return list<string> keys "provider:product_code" of the tours already chosen for the season
     */
    private function chosenKeys(TravelSeason $season): array
    {
        return $this->getOwnerRecord()->tours()
            ->where('season', $season->value)
            ->get(['provider', 'product_code'])
            ->map(fn (PlaceTour $tour): string => "{$tour->provider->value}:{$tour->product_code}")
            ->all();
    }

    private function nextPosition(TravelSeason $season): int
    {
        return (int) $this->getOwnerRecord()->tours()->where('season', $season->value)->max('position') + 1;
    }

    private function activeSeason(): TravelSeason
    {
        return TravelSeason::tryFrom((string) $this->activeTab) ?? TravelSeason::Overview;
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
