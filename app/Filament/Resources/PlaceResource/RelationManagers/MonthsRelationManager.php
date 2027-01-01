<?php

namespace App\Filament\Resources\PlaceResource\RelationManagers;

use App\Enums\Crowds;
use App\Enums\TrafficLight;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Livewire\Attributes\On;

/**
 * Editorial traffic lights for all twelve months of a place, edited straight in the list.
 */
class MonthsRelationManager extends RelationManager
{
    protected static string $relationship = 'months';

    protected static ?string $title = 'Monatsbewertungen';

    protected static ?string $modelLabel = 'Monatsbewertung';

    protected static ?string $pluralModelLabel = 'Monatsbewertungen';

    /**
     * @return array<int, string>
     */
    public static function monthOptions(): array
    {
        $months = [];

        foreach (range(1, 12) as $month) {
            $months[$month] = now()->locale('de')->month($month)->day(1)->translatedFormat('F');
        }

        return $months;
    }

    /**
     * Shows the values the research import just wrote.
     */
    #[On('research-imported')]
    public function refreshAfterResearchImport(): void {}

    public function table(Table $table): Table
    {
        return $table
            ->description('Alle 12 Monate. Änderungen werden sofort gespeichert. Nur Monate mit allen drei Werten gehen an WordPress.')
            ->columns([
                Tables\Columns\TextColumn::make('month')
                    ->label('Monat')
                    ->formatStateUsing(fn (int $state): string => self::monthOptions()[$state] ?? (string) $state),
                Tables\Columns\SelectColumn::make('rating_weather')
                    ->label('Wetter')
                    ->options(TrafficLight::options())
                    ->placeholder('–')
                    ->rules(['nullable']),
                Tables\Columns\SelectColumn::make('rating_swim')
                    ->label('Baden')
                    ->options(TrafficLight::options())
                    ->placeholder('–')
                    ->rules(['nullable']),
                Tables\Columns\SelectColumn::make('crowds')
                    ->label('Andrang')
                    ->options(Crowds::options())
                    ->placeholder('–')
                    ->rules(['nullable']),
            ])
            ->defaultSort('month')
            ->paginated(false);
    }
}
