<?php

namespace App\Filament\Resources\PayCalendars\Schemas;

use App\Enums\CompensationContext;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class PayCalendarForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('context')
                    ->label('Compensation context')
                    ->options(CompensationContext::options())
                    ->default(CompensationContext::Kalitta->value)
                    ->required()
                    ->disabledOn('edit'),
                TextInput::make('year')
                    ->integer()
                    ->minValue(2020)
                    ->maxValue(2100)
                    ->required()
                    ->disabledOn('edit')
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule->where('context', $get('context'))),
                Textarea::make('notes')
                    ->label('Provenance')
                    ->helperText('Where the calendar and month definitions come from. A payroll calendar PDF shows check dates; it does not by itself set compensation-month bounds.')
                    ->rows(3)
                    ->maxLength(2000)
                    ->columnSpanFull(),
            ]);
    }
}
