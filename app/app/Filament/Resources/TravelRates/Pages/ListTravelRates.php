<?php

namespace App\Filament\Resources\TravelRates\Pages;

use App\Filament\Resources\TravelRates\TravelRateResource;
use Filament\Resources\Pages\ListRecords;

class ListTravelRates extends ListRecords
{
    protected static string $resource = TravelRateResource::class;

    protected function getHeaderActions(): array { return [\Filament\Actions\CreateAction::make()->label('規程の行を足す')]; }
}
