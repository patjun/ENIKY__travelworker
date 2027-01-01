<?php

namespace App\Filament\Resources\PlaceResource\RelationManagers;

use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Livewire\Attributes\On;

/**
 * Dated events of a place; the start date decides the month page they appear on.
 */
class EventsRelationManager extends RelationManager
{
    protected static string $relationship = 'events';

    protected static ?string $title = 'Events';

    protected static ?string $modelLabel = 'Event';

    protected static ?string $pluralModelLabel = 'Events';

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\DatePicker::make('date_start')
                    ->label('Beginn')
                    ->required(),
                Forms\Components\DatePicker::make('date_end')
                    ->label('Ende')
                    ->required()
                    ->afterOrEqual('date_start'),
                Forms\Components\TextInput::make('title_de')
                    ->label('Titel (DE)')
                    ->required()
                    ->maxLength(255),
                Forms\Components\TextInput::make('title_en')
                    ->label('Titel (EN)')
                    ->maxLength(255),
            ]);
    }

    /**
     * Shows the values the research import just wrote.
     */
    #[On('research-imported')]
    public function refreshAfterResearchImport(): void {}

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('date_start')
                    ->label('Beginn')
                    ->date('d.m.Y')
                    ->sortable(),
                Tables\Columns\TextColumn::make('date_end')
                    ->label('Ende')
                    ->date('d.m.Y'),
                Tables\Columns\TextColumn::make('title_de')
                    ->label('Titel (DE)')
                    ->searchable(),
            ])
            ->defaultSort('date_start')
            ->headerActions([
                Tables\Actions\CreateAction::make(),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ]);
    }
}
