<?php

namespace App\Filament\Resources\PayCalendars\Tables;

use App\Models\PayCalendar;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PayCalendarsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('periods')->with('publishedDocument'))
            ->defaultSort('year', 'desc')
            ->columns([
                TextColumn::make('context')
                    ->formatStateUsing(fn (PayCalendar $record): string => $record->context->label()),
                TextColumn::make('year')
                    ->sortable(),
                TextColumn::make('periods_count')
                    ->label('Months'),
                TextColumn::make('publishedDocument.original_name')
                    ->label('Published PDF')
                    ->placeholder('None published'),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
