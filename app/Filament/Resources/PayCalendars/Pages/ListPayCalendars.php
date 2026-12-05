<?php

namespace App\Filament\Resources\PayCalendars\Pages;

use App\Filament\Resources\PayCalendars\PayCalendarResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPayCalendars extends ListRecords
{
    protected static string $resource = PayCalendarResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
