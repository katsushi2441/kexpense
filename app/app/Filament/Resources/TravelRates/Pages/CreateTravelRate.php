<?php

namespace App\Filament\Resources\TravelRates\Pages;

use App\Filament\Resources\TravelRates\TravelRateResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTravelRate extends CreateRecord
{
    protected static string $resource = TravelRateResource::class;

    protected function getRedirectUrl(): string { return TravelRateResource::getUrl('index'); }
}
