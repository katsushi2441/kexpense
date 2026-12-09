<?php

namespace App\Filament\Resources\Reports\Pages;

use App\Filament\Resources\Reports\ReportResource;
use Filament\Resources\Pages\CreateRecord;

class CreateReport extends CreateRecord
{
    protected static string $resource = ReportResource::class;

    protected static ?string $title = '経費を申請する';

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
        $this->record->recalc();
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
        return ReportResource::getUrl('view', ['record' => $this->record]);
    }
}
