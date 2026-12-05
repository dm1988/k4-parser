<?php

namespace App\Filament\Resources\PayCalendars;

use App\Filament\Resources\PayCalendars\Pages\CreatePayCalendar;
use App\Filament\Resources\PayCalendars\Pages\EditPayCalendar;
use App\Filament\Resources\PayCalendars\Pages\ListPayCalendars;
use App\Filament\Resources\PayCalendars\RelationManagers\DocumentsRelationManager;
use App\Filament\Resources\PayCalendars\RelationManagers\PeriodsRelationManager;
use App\Filament\Resources\PayCalendars\Schemas\PayCalendarForm;
use App\Filament\Resources\PayCalendars\Tables\PayCalendarsTable;
use App\Models\PayCalendar;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Official payroll calendars for the pilot pay audit: each year's source PDF versions and its
 * compensation-month definitions. Pilots only read published versions from the audit page.
 */
class PayCalendarResource extends Resource
{
    protected static ?string $model = PayCalendar::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDateRange;

    protected static string|UnitEnum|null $navigationGroup = 'Pay audit';

    protected static ?string $navigationLabel = 'Payroll calendars';

    protected static ?string $modelLabel = 'payroll calendar';

    public static function form(Schema $schema): Schema
    {
        return PayCalendarForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PayCalendarsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            PeriodsRelationManager::class,
            DocumentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPayCalendars::route('/'),
            'create' => CreatePayCalendar::route('/create'),
            'edit' => EditPayCalendar::route('/{record}/edit'),
        ];
    }
}
