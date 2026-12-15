<?php

namespace App\Filament\Resources;

use App\Enums\ClimateStatus;
use App\Filament\Resources\PlaceResource\Pages;
use App\Filament\Resources\PlaceResource\RelationManagers;
use App\Models\Place;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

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
                    ->description('Land-Koordinate für Temperatur und Niederschlag, Meer-Koordinate für die Wassertemperatur. Ohne Meer-Koordinate gibt es keine Wassertemperatur.')
                    ->columns(2)
                    ->schema([
                        Forms\Components\TextInput::make('land_lat')
                            ->label('Land: Breite')
                            ->required()
                            ->numeric()
                            ->minValue(-90)
                            ->maxValue(90),
                        Forms\Components\TextInput::make('land_lon')
                            ->label('Land: Länge')
                            ->required()
                            ->numeric()
                            ->minValue(-180)
                            ->maxValue(180),
                        Forms\Components\TextInput::make('sea_lat')
                            ->label('Meer: Breite')
                            ->numeric()
                            ->minValue(-90)
                            ->maxValue(90)
                            ->requiredWith('sea_lon'),
                        Forms\Components\TextInput::make('sea_lon')
                            ->label('Meer: Länge')
                            ->numeric()
                            ->minValue(-180)
                            ->maxValue(180)
                            ->requiredWith('sea_lat'),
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
