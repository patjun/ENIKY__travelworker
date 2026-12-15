<?php

namespace App\Filament\Resources\PlaceResource\RelationManagers;

use App\Models\ClimateNormal;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;

/**
 * Read-only view of the computed monthly values for both periods, so editors can check them before releasing.
 */
class ClimateNormalsRelationManager extends RelationManager
{
    protected static string $relationship = 'climateNormals';

    protected static ?string $title = 'Klimawerte';

    protected static ?string $modelLabel = 'Klimawert';

    protected static ?string $pluralModelLabel = 'Klimawerte';

    public function isReadOnly(): bool
    {
        return true;
    }

    public static function periodLabel(string $period): string
    {
        return $period === ClimateNormal::PERIOD_RECENT ? 'Letzte 5 Jahre (Hauptwert)' : 'Langjähriges Mittel 1991–2020';
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('month')
                    ->label('Monat')
                    ->formatStateUsing(fn (int $state): string => MonthsRelationManager::monthOptions()[$state] ?? (string) $state),
                Tables\Columns\TextColumn::make('year_from')
                    ->label('Jahre')
                    ->formatStateUsing(fn (ClimateNormal $record): string => "{$record->year_from}–{$record->year_to}"),
                Tables\Columns\TextColumn::make('temp_max')
                    ->label('Höchst')
                    ->suffix(' °C')
                    ->placeholder('–'),
                Tables\Columns\TextColumn::make('temp_min')
                    ->label('Tiefst')
                    ->suffix(' °C')
                    ->placeholder('–'),
                Tables\Columns\TextColumn::make('precip_mm')
                    ->label('Niederschlag')
                    ->suffix(' mm')
                    ->placeholder('–'),
                Tables\Columns\TextColumn::make('rain_days')
                    ->label('Regentage')
                    ->placeholder('–'),
                Tables\Columns\TextColumn::make('sea_temp')
                    ->label('Wasser')
                    ->suffix(' °C')
                    ->placeholder('–'),
            ])
            ->groups([
                Group::make('period')
                    ->label('Zeitraum')
                    ->getTitleFromRecordUsing(fn (ClimateNormal $record): string => self::periodLabel($record->period))
                    ->orderQueryUsing(fn ($query, string $direction) => $query->orderBy('period', $direction === 'asc' ? 'desc' : 'asc')),
            ])
            ->defaultGroup('period')
            ->defaultSort('month')
            ->filters([
                Tables\Filters\SelectFilter::make('period')
                    ->label('Zeitraum')
                    ->options([
                        ClimateNormal::PERIOD_RECENT => self::periodLabel(ClimateNormal::PERIOD_RECENT),
                        ClimateNormal::PERIOD_REFERENCE => self::periodLabel(ClimateNormal::PERIOD_REFERENCE),
                    ]),
            ])
            ->paginated(false);
    }
}
