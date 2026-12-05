<?php

namespace App\Filament\Resources\Aircraft\Schemas;

use App\Models\Fleet;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class AircraftForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('tail_number')
                    ->required(),
                TextInput::make('manufacturer'),
                TextInput::make('type'),
                TextInput::make('model'),
                Select::make('fleet_id')
                    ->label('Fleet')
                    ->relationship('fleet', 'code')
                    ->getOptionLabelFromRecordUsing(fn (Fleet $record): string => $record->label())
                    ->preload(),
                Toggle::make('is_active')
                    ->required(),
                TextInput::make('airline'),
                TextInput::make('max_ramp_weight')
                    ->label('Maximum Ramp Weight')
                    ->integer()
                    ->minValue(0)
                    ->suffix('lb'),
                TextInput::make('max_zero_fuel_weight')
                    ->label('Maximum Zero Fuel Weight')
                    ->integer()
                    ->minValue(0)
                    ->suffix('lb'),
                TextInput::make('max_takeoff_weight')
                    ->label('Maximum Takeoff Weight')
                    ->integer()
                    ->minValue(0)
                    ->suffix('lb'),
                TextInput::make('max_landing_weight')
                    ->label('Maximum Landing Weight')
                    ->integer()
                    ->minValue(0)
                    ->suffix('lb'),
                TextInput::make('minimum_flight_weight')
                    ->label('Minimum Flight Weight')
                    ->integer()
                    ->minValue(0)
                    ->suffix('lb'),
            ]);
    }
}
