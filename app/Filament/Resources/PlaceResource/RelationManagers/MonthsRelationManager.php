<?php

namespace App\Filament\Resources\PlaceResource\RelationManagers;

use App\Enums\Crowds;
use App\Enums\TrafficLight;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Validation\Rules\Unique;

/**
 * Editorial traffic lights per month; each month can be rated once per place.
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
    private static function monthOptions(): array
    {
        $months = [];

        foreach (range(1, 12) as $month) {
            $months[$month] = now()->locale('de')->month($month)->day(1)->translatedFormat('F');
        }

        return $months;
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Select::make('month')
                    ->label('Monat')
                    ->options(self::monthOptions())
                    ->required()
                    ->unique(
                        ignoreRecord: true,
                        modifyRuleUsing: fn (Unique $rule, RelationManager $livewire): Unique => $rule->where('place_id', $livewire->getOwnerRecord()->getKey()),
                    ),
                Forms\Components\Select::make('rating_weather')
                    ->label('Wetter')
                    ->options(TrafficLight::options())
                    ->required(),
                Forms\Components\Select::make('rating_swim')
                    ->label('Baden')
                    ->options(TrafficLight::options())
                    ->required(),
                Forms\Components\Select::make('crowds')
                    ->label('Andrang')
                    ->options(Crowds::options())
                    ->required(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('month')
                    ->label('Monat')
                    ->formatStateUsing(fn (int $state): string => self::monthOptions()[$state] ?? (string) $state),
                Tables\Columns\TextColumn::make('rating_weather')
                    ->label('Wetter')
                    ->formatStateUsing(fn (TrafficLight $state): string => $state->label()),
                Tables\Columns\TextColumn::make('rating_swim')
                    ->label('Baden')
                    ->formatStateUsing(fn (TrafficLight $state): string => $state->label()),
                Tables\Columns\TextColumn::make('crowds')
                    ->label('Andrang')
                    ->formatStateUsing(fn (Crowds $state): string => $state->label()),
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
