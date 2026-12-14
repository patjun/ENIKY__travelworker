<?php

namespace App\Filament\Resources\PlaceResource\RelationManagers;

use App\Models\ClimateImport;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;

/**
 * Read-only list of the CDS requests of a place with their status and errors.
 */
class ClimateImportsRelationManager extends RelationManager
{
    protected static string $relationship = 'climateImports';

    protected static ?string $title = 'Abrufe';

    protected static ?string $modelLabel = 'Abruf';

    protected static ?string $pluralModelLabel = 'Abrufe';

    private const STATUS_LABELS = [
        ClimateImport::STATUS_SUBMITTED => ['Abgeschickt', 'info'],
        ClimateImport::STATUS_DOWNLOADING => ['Wird geladen', 'info'],
        ClimateImport::STATUS_DOWNLOADED => ['Geladen', 'info'],
        ClimateImport::STATUS_IMPORTED => ['Eingelesen', 'success'],
        ClimateImport::STATUS_FAILED => ['Fehlgeschlagen', 'danger'],
    ];

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('created_at')
                    ->label('Gestartet')
                    ->dateTime('d.m.Y H:i')
                    ->sortable(),
                Tables\Columns\TextColumn::make('target')
                    ->label('Ziel')
                    ->formatStateUsing(fn (string $state): string => $state === ClimateImport::TARGET_SEA ? 'Meer' : 'Land'),
                Tables\Columns\TextColumn::make('date_from')
                    ->label('Zeitraum')
                    ->formatStateUsing(fn (ClimateImport $record): string => $record->date_from->format('d.m.Y').' – '.$record->date_to->format('d.m.Y')),
                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::STATUS_LABELS[$state][0] ?? $state)
                    ->color(fn (string $state): string => self::STATUS_LABELS[$state][1] ?? 'gray'),
                Tables\Columns\TextColumn::make('error')
                    ->label('Fehler')
                    ->wrap()
                    ->placeholder('–'),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
