<?php

namespace App\Filament\Resources\Fleets\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class FleetForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->label('Fleet code')
                    ->helperText('Matches the fleet code in bid packages, such as 777.')
                    ->required()
                    ->regex('/\A[0-9A-Z]{3}\z/')
                    ->validationMessages(['regex' => 'Use three capital letters or digits, such as 777.'])
                    ->unique(ignoreRecord: true),
                TextInput::make('name')
                    ->placeholder('Boeing 777')
                    ->required()
                    ->maxLength(100),
                Toggle::make('is_active')
                    ->label('Active')
                    ->helperText('Pilots can choose only active fleets.')
                    ->default(true),
                Textarea::make('notes')
                    ->maxLength(1000)
                    ->columnSpanFull(),
            ]);
    }
}
