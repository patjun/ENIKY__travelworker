<?php

namespace App\Filament\Resources;

use App\Enums\ClimateStatus;
use App\Filament\Resources\PlaceResource\Pages;
use App\Filament\Resources\PlaceResource\RelationManagers;
use App\Filament\Support\MapPicker;
use App\Models\Country;
use App\Models\Place;
use App\Services\ClimateFetchService;
use Dotswan\MapPicker\Fields\Map;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\HtmlString;
use Livewire\Component;

/**
 * Places with travel season pages: coordinates for the climate data and settings for the provider widgets.
 */
class PlaceResource extends Resource
{
    protected static ?string $model = Place::class;

    protected static ?string $navigationIcon = 'heroicon-o-sun';

    protected static ?string $navigationGroup = 'Places Management';

    protected static ?string $navigationLabel = 'Reisezeit-Orte';

    protected static ?string $modelLabel = 'Reisezeit-Ort';

    protected static ?string $pluralModelLabel = 'Reisezeit-Orte';

    protected static ?int $navigationSort = 30;

    /**
     * Four decimals are about 10 m, far finer than the climate grids.
     */
    private const COORDINATE_DECIMALS = 4;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Klimadaten')
                    ->visible(fn (?Place $record): bool => $record !== null)
                    ->columns(2)
                    ->schema([
                        Forms\Components\Placeholder::make('climate_status_display')
                            ->label('Status')
                            ->content(fn (Place $record): HtmlString => new HtmlString(Blade::render(
                                '<x-filament::badge :color="$color" class="w-fit">{{ $label }}</x-filament::badge>',
                                ['color' => $record->climate_status->color(), 'label' => $record->climate_status->label()],
                            ))),
                        Forms\Components\Placeholder::make('climate_computed_at_display')
                            ->label('Berechnet am')
                            ->content(fn (Place $record): string => $record->climate_computed_at?->format('d.m.Y H:i') ?? '–'),
                        Forms\Components\Placeholder::make('climate_notes_display')
                            ->label('Hinweise der Prüfung')
                            ->columnSpanFull()
                            ->visible(fn (Place $record): bool => ! empty($record->climate_notes))
                            ->content(fn (Place $record): HtmlString => new HtmlString(
                                '<ul class="list-disc ps-5">'.collect($record->climate_notes)->map(fn (string $note): string => '<li>'.e($note).'</li>')->implode('').'</ul>'
                            )),
                    ]),
                Forms\Components\Section::make('Ort')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('key')
                            ->label('Schlüssel')
                            ->helperText('Kleinbuchstaben, Ziffern und Bindestriche, z. B. korfu. Verbindet den Ort mit WordPress und lässt sich später nicht mehr ändern, ohne die Seiten neu zuzuordnen.')
                            ->required()
                            ->maxLength(64)
                            ->regex('/^[a-z0-9]+(-[a-z0-9]+)*$/')
                            ->unique(ignoreRecord: true),
                        Forms\Components\Select::make('country_id')
                            ->label('Land')
                            ->relationship('country', 'name_de')
                            ->searchable()
                            ->preload(),
                        Forms\Components\TextInput::make('name_de')
                            ->label('Name (DE)')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\TextInput::make('name_en')
                            ->label('Name (EN)')
                            ->required()
                            ->maxLength(255),
                        Forms\Components\Select::make('timezone')
                            ->label('Zeitzone')
                            ->options(fn (): array => array_combine(timezone_identifiers_list(), timezone_identifiers_list()))
                            ->searchable()
                            ->required()
                            ->rules(['timezone:all']),
                        Forms\Components\TextInput::make('wp_category_slug')
                            ->label('WordPress-Kategorie DE (Slug)')
                            ->helperText('Nur der Slug der Ortskategorie selbst, z. B. korfu, nicht griechenland/korfu. Zu finden in WordPress auf vonortzuort.reisen unter Beiträge → Kategorien, Spalte „Titelform“. Nur Kleinbuchstaben, Ziffern und Bindestriche.')
                            ->regex('/^[a-z0-9-]+$/')
                            ->maxLength(255),
                        Forms\Components\TextInput::make('wp_category_slug_en')
                            ->label('WordPress-Kategorie EN (Slug)')
                            ->helperText('Nur der Slug der Ortskategorie selbst, z. B. corfu, nicht greece/corfu. Zu finden in WordPress auf fromplacetoplace.travel unter Posts → Categories, Spalte „Slug“. Nur Kleinbuchstaben, Ziffern und Bindestriche.')
                            ->regex('/^[a-z0-9-]+$/')
                            ->maxLength(255),
                    ]),
                Forms\Components\Section::make('Koordinaten')
                    ->description('Land-Koordinate für Temperatur und Niederschlag, Meer-Koordinate für die Wassertemperatur. Ohne Meer-Koordinate gibt es keine Wassertemperatur und keine Baden-Ampel.')
                    ->columns(2)
                    ->schema([
                        Forms\Components\Actions::make([
                            Forms\Components\Actions\Action::make('find_coordinates')
                                ->label('Koordinaten suchen')
                                ->icon('heroicon-o-magnifying-glass')
                                ->action(fn (Get $get, Set $set, Component $livewire) => static::findCoordinates($get, $set, $livewire)),
                        ])
                            ->columnSpanFull(),
                        Forms\Components\TextInput::make('land_lat')
                            ->label('Land: Breite')
                            ->required()
                            ->numeric()
                            ->minValue(-90)
                            ->maxValue(90)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set, Component $livewire) => static::moveMapsToFields($get, $set, $livewire)),
                        Forms\Components\TextInput::make('land_lon')
                            ->label('Land: Länge')
                            ->required()
                            ->numeric()
                            ->minValue(-180)
                            ->maxValue(180)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set, Component $livewire) => static::moveMapsToFields($get, $set, $livewire)),
                        Forms\Components\TextInput::make('sea_lat')
                            ->label('Meer: Breite')
                            ->numeric()
                            ->minValue(-90)
                            ->maxValue(90)
                            ->requiredWith('sea_lon')
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set, Component $livewire) => static::moveMapsToFields($get, $set, $livewire)),
                        Forms\Components\TextInput::make('sea_lon')
                            ->label('Meer: Länge')
                            ->numeric()
                            ->minValue(-180)
                            ->maxValue(180)
                            ->requiredWith('sea_lat')
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set, Component $livewire) => static::moveMapsToFields($get, $set, $livewire)),
                        Forms\Components\Group::make([
                            static::pointMap('land_map', 'Landpunkt', 'land', '#16a34a')
                                ->helperText('Karte verschieben: Die Mitte wird als Landpunkt übernommen.'),
                        ])
                            ->visible(fn (Get $get): bool => filled($get('land_lat')) && filled($get('land_lon')))
                            ->extraAttributes(['x-init' => MapPicker::buildWhenVisibleScript().'; '.MapPicker::ctrlWheelZoomScript()]),
                        Forms\Components\Group::make([
                            static::pointMap('sea_map', 'Meerpunkt', 'sea', '#2563eb')
                                ->helperText(fn (Get $get): HtmlString => static::seaMapHelp($get)),
                        ])
                            ->visible(fn (Get $get): bool => filled($get('land_lat')) && filled($get('land_lon')))
                            ->extraAttributes(['x-init' => MapPicker::buildWhenVisibleScript().'; '.MapPicker::ctrlWheelZoomScript()]),
                    ]),
                Forms\Components\Section::make('Anbieter')
                    ->columns(3)
                    ->schema([
                        Forms\Components\TextInput::make('viator_destination_id')
                            ->label('Viator: Destination-ID')
                            ->maxLength(255),
                        Forms\Components\TagsInput::make('viator_tags')
                            ->label('Viator: Tags'),
                        Forms\Components\TextInput::make('gyg_radius_km')
                            ->label('GetYourGuide: Umkreis (km)')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(500),
                    ]),
            ]);
    }

    /**
     * Map whose centre is the land or sea point ("$prefix"_lat/_lon). Its group is only shown once a land
     * point exists, so it never opens at 0/0 or asks the browser for its location. The mouse wheel scrolls
     * the page; Ctrl or Cmd plus wheel zooms (MapPicker::ctrlWheelZoomScript()), and the isolated stacking context keeps Leaflet's high z-indexes below
     * Filament's slide-overs and modals.
     */
    protected static function pointMap(string $name, string $label, string $prefix, string $markerColor): Map
    {
        return Map::make($name)
            ->label($label)
            ->dehydrated(false)
            ->afterStateHydrated(fn (Get $get, Set $set) => static::syncMapsFromFields($get, $set))
            ->afterStateUpdated(function (Get $get, Set $set, ?array $state) use ($prefix): void {
                if (! isset($state['lat'], $state['lng'])) {
                    return;
                }

                if ($prefix === 'sea' && static::isUnmovedSeaMap($get, $state)) {
                    return;
                }

                $set("{$prefix}_lat", round((float) $state['lat'], self::COORDINATE_DECIMALS));
                $set("{$prefix}_lon", round((float) $state['lng'], self::COORDINATE_DECIMALS));

                if ($prefix === 'land' && static::point($get('sea_lat'), $get('sea_lon')) === null) {
                    $set('sea_map', static::point($get('land_lat'), $get('land_lon')));
                }
            })
            ->showMarker()
            ->markerColor($markerColor)
            ->draggable()
            ->showZoomControl()
            ->showFullscreenControl()
            ->tilesUrl('https://tile.openstreetmap.de/{z}/{x}/{y}.png')
            ->zoom(10)
            ->detectRetina()
            ->extraControl(['scrollWheelZoom' => false])
            ->extraStyles(['min-height: 40vh', 'isolation: isolate']);
    }

    /**
     * Help below the sea map, naming the ERA5 grid point Copernicus actually uses for the water temperature.
     */
    protected static function seaMapHelp(Get $get): HtmlString
    {
        $help = 'Karte verschieben: Die Mitte wird als Meerpunkt übernommen. Ohne Meerpunkt startet die Karte am Landpunkt. '
            .'Copernicus nimmt für die Wassertemperatur den nächsten Punkt seines Rasters (alle 0,25°, etwa 25 km). Liegt der an Land, gibt es keine Wassertemperatur.';
        $sea = static::point($get('sea_lat'), $get('sea_lon'));

        if ($sea === null) {
            return new HtmlString(e($help));
        }

        $grid = ClimateFetchService::seaGridPoint($sea['lat'], $sea['lng']);
        $url = 'https://www.openstreetmap.org/?'.http_build_query(['mlat' => $grid['lat'], 'mlon' => $grid['lon'], 'zoom' => 10]);

        return new HtmlString(e($help).'<br><strong>Rasterpunkt '.e(ClimateFetchService::formatGridPoint($grid)).'</strong> – '
            .'<a href="'.e($url).'" target="_blank" rel="noopener" class="underline">auf der Karte prüfen, ob er im Wasser liegt</a>');
    }

    /**
     * Points the land map at the land point and the sea map at the sea point, or at the land point while
     * there is no sea point yet.
     */
    protected static function syncMapsFromFields(Get $get, Set $set): void
    {
        $land = static::point($get('land_lat'), $get('land_lon'));
        $sea = static::point($get('sea_lat'), $get('sea_lon'));

        $set('land_map', $land);
        $set('sea_map', $sea ?? $land);
    }

    /**
     * True while there is no sea point and the sea map only reports its start at the land point: the map
     * picker sends its centre on every load, which must not turn the land point into a sea point.
     *
     * @param  array{lat: mixed, lng: mixed}  $state
     */
    protected static function isUnmovedSeaMap(Get $get, array $state): bool
    {
        $land = static::point($get('land_lat'), $get('land_lon'));

        return static::point($get('sea_lat'), $get('sea_lon')) === null
            && $land !== null
            && abs((float) $state['lat'] - $land['lat']) < 0.00001
            && abs((float) $state['lng'] - $land['lng']) < 0.00001;
    }

    /**
     * Sets the map states and makes maps already on the page fly there; the map picker ignores server-side
     * state changes otherwise.
     */
    protected static function moveMapsToFields(Get $get, Set $set, Component $livewire): void
    {
        static::syncMapsFromFields($get, $set);
        $livewire->dispatch('refreshMap');
    }

    /**
     * @return array{lat: float, lng: float}|null
     */
    protected static function point(mixed $lat, mixed $lon): ?array
    {
        if (! is_numeric($lat) || ! is_numeric($lon)) {
            return null;
        }

        return ['lat' => (float) $lat, 'lng' => (float) $lon];
    }

    /**
     * Looks up the place by its English name and country in OpenStreetMap (Nominatim) and sets the land point.
     */
    protected static function findCoordinates(Get $get, Set $set, Component $livewire): void
    {
        $name = trim((string) $get('name_en'));

        if ($name === '') {
            Notification::make()->title('Name (EN) fehlt')->body('Die Suche braucht den englischen Namen des Orts.')->warning()->send();

            return;
        }

        $country = filled($get('country_id')) ? Country::query()->find($get('country_id'))?->name_en : null;
        $query = implode(', ', array_filter([$name, $country]));

        try {
            $response = Http::withUserAgent('TravelWorker Place Finder')
                ->timeout(10)
                ->get('https://nominatim.openstreetmap.org/search', [
                    'q' => $query,
                    'format' => 'json',
                    'limit' => 1,
                    'accept-language' => 'en',
                ]);
        } catch (ConnectionException) {
            $response = null;
        }

        if (! $response?->successful()) {
            Notification::make()->title('Suche fehlgeschlagen')->body('OpenStreetMap hat nicht geantwortet. Bitte später noch einmal versuchen.')->danger()->send();

            return;
        }

        $result = $response->json('0');

        if (! is_array($result) || ! is_numeric($result['lat'] ?? null) || ! is_numeric($result['lon'] ?? null)) {
            Notification::make()->title('Nichts gefunden')->body("Kein Treffer für „{$query}“. Name (EN) und Land prüfen.")->warning()->send();

            return;
        }

        $set('land_lat', round((float) $result['lat'], self::COORDINATE_DECIMALS));
        $set('land_lon', round((float) $result['lon'], self::COORDINATE_DECIMALS));
        static::moveMapsToFields($get, $set, $livewire);

        Notification::make()->title('Koordinaten gefunden')->body("Landpunkt für „{$query}“ gesetzt. Bitte auf der Karte prüfen und den Meerpunkt setzen.")->success()->send();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name_de')
                    ->label('Name (DE)')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('key')
                    ->label('Schlüssel')
                    ->searchable()
                    ->sortable(),
                Tables\Columns\TextColumn::make('country.name_de')
                    ->label('Land')
                    ->sortable(),
                Tables\Columns\TextColumn::make('climate_status')
                    ->label('Klimadaten')
                    ->badge()
                    ->formatStateUsing(fn (ClimateStatus $state): string => $state->label())
                    ->color(fn (ClimateStatus $state): string => $state->color()),
                Tables\Columns\TextColumn::make('climate_computed_at')
                    ->label('Berechnet am')
                    ->date('d.m.Y')
                    ->placeholder('–')
                    ->sortable(),
                Tables\Columns\TextColumn::make('months_count')
                    ->counts('months')
                    ->label('Monate bewertet'),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (Place $record): bool => static::canDelete($record)),
            ])
            ->defaultSort('name_de');
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\ClimateNormalsRelationManager::class,
            RelationManagers\ClimateImportsRelationManager::class,
            RelationManagers\MonthsRelationManager::class,
            RelationManagers\EventsRelationManager::class,
            RelationManagers\ClimateReferencesRelationManager::class,
            RelationManagers\ToursRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPlaces::route('/'),
            'create' => Pages\CreatePlace::route('/create'),
            'edit' => Pages\EditPlace::route('/{record}/edit'),
        ];
    }

    public static function canViewAny(): bool
    {
        return auth()->user()?->can('view places') ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->can('create places') ?? false;
    }

    public static function canEdit($record): bool
    {
        return auth()->user()?->can('edit places') ?? false;
    }

    public static function canDelete($record): bool
    {
        return auth()->user()?->can('delete places') ?? false;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canViewAny();
    }
}
