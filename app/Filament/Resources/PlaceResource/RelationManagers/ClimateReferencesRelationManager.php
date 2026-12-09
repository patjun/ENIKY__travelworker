<?php

namespace App\Filament\Resources\PlaceResource\RelationManagers;

use App\Enums\ClimateMetric;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

/**
 * Known 1991–2020 values per month and metric, used to check the computed climate normals.
 */
class ClimateReferencesRelationManager extends RelationManager
{
    protected static string $relationship = 'climateReferences';

    protected static ?string $title = 'Referenzwerte 1991–2020';

    protected static ?string $modelLabel = 'Referenzwert';

    protected static ?string $pluralModelLabel = 'Referenzwerte';

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Select::make('month')
                    ->label('Monat')
                    ->options(array_combine(range(1, 12), range(1, 12)))
                    ->required(),
                Forms\Components\Select::make('metric')
                    ->label('Kennzahl')
                    ->options(ClimateMetric::options())
                    ->required()
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule, RelationManager $livewire, Forms\Get $get): Unique => $rule
                            ->where('place_id', $livewire->getOwnerRecord()->getKey())
                            ->where('month', $get('month')),
                    ),
                Forms\Components\TextInput::make('value')
                    ->label('Wert')
                    ->required()
                    ->numeric(),
                Forms\Components\TextInput::make('source')
                    ->label('Quelle')
                    ->maxLength(255),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('month')
                    ->label('Monat')
                    ->sortable(),
                Tables\Columns\TextColumn::make('metric')
                    ->label('Kennzahl')
                    ->formatStateUsing(fn (ClimateMetric $state): string => $state->label()),
                Tables\Columns\TextColumn::make('value')
                    ->label('Wert'),
                Tables\Columns\TextColumn::make('source')
                    ->label('Quelle')
                    ->toggleable(),
            ])
            ->defaultSort('month')
            ->headerActions([
                Tables\Actions\CreateAction::make(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ]);
    }
}
