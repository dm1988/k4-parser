<?php

namespace App\Filament\Resources\Fleets;

use App\Filament\Resources\Fleets\Pages\CreateFleet;
use App\Filament\Resources\Fleets\Pages\EditFleet;
use App\Filament\Resources\Fleets\Pages\ListFleets;
use App\Filament\Resources\Fleets\RelationManagers\AircraftRelationManager;
use App\Filament\Resources\Fleets\Schemas\FleetForm;
use App\Filament\Resources\Fleets\Tables\FleetsTable;
use App\Models\Fleet;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Operator fleets and the aircraft in each. Pilots choose their fleet in their profile, and the pay
 * audit records it with each saved run.
 */
class FleetResource extends Resource
{
    protected static ?string $model = Fleet::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static ?string $recordTitleAttribute = 'code';

    public static function form(Schema $schema): Schema
    {
        return FleetForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return FleetsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            AircraftRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListFleets::route('/'),
            'create' => CreateFleet::route('/create'),
            'edit' => EditFleet::route('/{record}/edit'),
        ];
    }
}
