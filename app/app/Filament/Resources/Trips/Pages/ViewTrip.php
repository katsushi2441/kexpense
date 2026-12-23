<?php

namespace App\Filament\Resources\Trips\Pages;

use App\Filament\Resources\Trips\TripResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewTrip extends ViewRecord
{
    protected static string $resource = TripResource::class;

    public function getTitle(): string { return '出張 '.$this->record->destination; }

    protected function getHeaderActions(): array
    {
        $reload = fn () => $this->redirect(TripResource::getUrl('view', ['record' => $this->record]), navigate: false);
        return [...array_map(fn ($a) => $a->getName() === 'settle' ? $a : $a->after($reload), TripResource::flowActions()), EditAction::make()->label('直す')];
    }
}
