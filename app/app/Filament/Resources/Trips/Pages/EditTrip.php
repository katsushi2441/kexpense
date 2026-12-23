<?php

namespace App\Filament\Resources\Trips\Pages;

use App\Filament\Resources\Trips\TripResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditTrip extends EditRecord
{
    protected static string $resource = TripResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()->label('下書きを消す')];
    }

    protected function getRedirectUrl(): string
    {
        return TripResource::getUrl('view', ['record' => $this->record]);
    }
}
