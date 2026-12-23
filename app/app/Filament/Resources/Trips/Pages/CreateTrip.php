<?php

namespace App\Filament\Resources\Trips\Pages;

use App\Filament\Resources\Trips\TripResource;
use Filament\Resources\Pages\CreateRecord;

class CreateTrip extends CreateRecord
{
    protected static string $resource = TripResource::class;

    protected static ?string $title = '出張を申請する';

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $u = auth()->user();
        $data['user_id'] = $u->id;
        $data['department_id'] = $u->department_id;
        $data['status'] = 'draft';
        return $data;
    }

    protected function afterCreate(): void
    {
        $this->record->addEvent('note', '下書きを作った', auth()->user());
    }

    protected function getCreateFormAction(): \Filament\Actions\Action
    {
        return parent::getCreateFormAction()->label('下書きとして保存する');
    }

    protected function getFormActions(): array
    {
        return [$this->getCreateFormAction(), $this->getCancelFormAction()];
    }

    protected function getRedirectUrl(): string
    {
        return TripResource::getUrl('view', ['record' => $this->record]);
    }
}
