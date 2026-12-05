<?php

namespace App\Filament\Resources\Fleets\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class FleetsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount(['aircraft', 'pilots']))
            ->defaultSort('code')
            ->columns([
                TextColumn::make('code')->label('Fleet')->searchable()->sortable(),
                TextColumn::make('name')->searchable(),
                IconColumn::make('is_active')->label('Active')->boolean(),
                TextColumn::make('aircraft_count')->label('Aircraft')->numeric(),
                TextColumn::make('pilots_count')->label('Pilots')->numeric(),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
