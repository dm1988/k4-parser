<?php

namespace App\Filament\Resources\Fleets\RelationManagers;

use Filament\Actions\AssociateAction;
use Filament\Actions\DissociateAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * The aircraft in a fleet. Aircraft are created in the Aircraft resource; here an admin adds an
 * existing aircraft to the fleet or removes it, which leaves the aircraft without a fleet.
 */
class AircraftRelationManager extends RelationManager
{
    protected static string $relationship = 'aircraft';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('tail_number')
            ->defaultSort('tail_number')
            ->columns([
                TextColumn::make('tail_number')->label('Tail')->searchable(),
                TextColumn::make('type'),
                TextColumn::make('model'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->headerActions([
                AssociateAction::make()
                    ->label('Add aircraft')
                    ->recordSelectOptionsQuery(fn ($query) => $query->whereNull('fleet_id'))
                    ->recordSelectSearchColumns(['tail_number', 'model'])
                    ->preloadRecordSelect(),
            ])
            ->recordActions([
                DissociateAction::make()->label('Remove from fleet'),
            ]);
    }
}
