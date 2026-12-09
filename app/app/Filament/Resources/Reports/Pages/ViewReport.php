<?php

namespace App\Filament\Resources\Reports\Pages;

use App\Filament\Resources\Reports\ReportResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewReport extends ViewRecord
{
    protected static string $resource = ReportResource::class;

    public function getTitle(): string { return $this->record->title; }

    protected function getHeaderActions(): array
    {
        // 状態を動かしたあとは開き直す（下の「記録」の表と、押せるボタンをすぐ変えるため）
        $reload = fn () => $this->redirect(ReportResource::getUrl('view', ['record' => $this->record]), navigate: false);
        return [...array_map(fn ($a) => $a->after($reload), ReportResource::flowActions()), EditAction::make()->label('直す')];
    }
}
