<?php

namespace App\Filament\Resources\Reports\Pages;

use App\Filament\Resources\Reports\ReportResource;
use App\Models\Report;
use App\Services\JournalExport;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListReports extends ListRecords
{
    protected static string $resource = ReportResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('journal')->label('仕訳の CSV を出す')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn () => auth()->user()?->isAccounting())
                ->modalDescription('経理が確認した申請（経理確認済み・支払い済み）の明細と、出張の仮払い（渡した日が期間に入るもの）を、弥生会計に取り込める仕訳の CSV にします。')
                ->schema([
                    DatePicker::make('from')->label('経理が確認した日（から）')->default(fn () => now()->startOfMonth()->toDateString())->required(),
                    DatePicker::make('to')->label('経理が確認した日（まで）')->default(fn () => now()->toDateString())->required(),
                    Toggle::make('only_new')->label('まだ出していない申請だけ')->default(true),
                ])
                ->action(function (array $data) {
                    try {
                        $r = JournalExport::build((string) $data['from'], (string) $data['to'], (bool) $data['only_new']);
                    } catch (\RuntimeException $e) {
                        Notification::make()->title('仕訳の CSV を出せません')->body($e->getMessage())->danger()->persistent()->send();
                        return null;
                    }
                    if ($r['rows'] === 0) {
                        Notification::make()->title('出す明細がありません')->body('期間と「まだ出していない申請だけ」を確かめてください。')->warning()->send();
                        return null;
                    }
                    Notification::make()->title('仕訳の CSV を出しました')->body("申請 {$r['reports']} 件・仮払い {$r['advances']} 件・仕訳 {$r['rows']} 行・経費の合計 ".number_format($r['total']).'円')->success()->send();
                    return response()->streamDownload(fn () => print($r['csv']), $r['filename'], ['Content-Type' => 'text/csv; charset=Shift_JIS']);
                }),
            CreateAction::make()->label('経費を申請する'),
        ];
    }

    public function getTabs(): array
    {
        $u = auth()->user();
        $tabs = [
            'mine' => Tab::make('自分の申請')->modifyQueryUsing(fn (Builder $query) => $query->where('user_id', $u->id)),
        ];
        if ($u->role === 'approver' || $u->isAdmin() || Report::where('approver_id', $u->id)->exists()) {
            $tabs['approve'] = Tab::make('承認待ち')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'submitted')->where('user_id', '!=', $u->id))
                ->badge(fn () => ReportResource::getEloquentQuery()->where('status', 'submitted')->where('user_id', '!=', $u->id)->count() ?: null);
        }
        if ($u->isAccounting()) {
            $tabs['check'] = Tab::make('経理の確認待ち')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'approved'))
                ->badge(fn () => Report::where('status', 'approved')->count() ?: null);
            $tabs['pay'] = Tab::make('支払い待ち')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'checked'))
                ->badge(fn () => Report::where('status', 'checked')->count() ?: null);
            $tabs['all'] = Tab::make('すべて');
        }
        return count($tabs) > 1 ? $tabs : [];
    }

    /** 開いたときのタブ: 自分が動かす番のものがあるタブ（経理は確認待ち→支払い待ち、承認者は承認待ち）。無ければ自分の申請 */
    public function getDefaultActiveTab(): string|int|null
    {
        $u = auth()->user();
        $tabs = $this->getCachedTabs();
        if (isset($tabs['check']) && Report::where('status', 'approved')->exists()) {
            return 'check';
        }
        if (isset($tabs['pay']) && Report::where('status', 'checked')->exists()) {
            return 'pay';
        }
        if (isset($tabs['approve']) && ReportResource::getEloquentQuery()->where('status', 'submitted')->where('user_id', '!=', $u->id)->exists()) {
            return 'approve';
        }
        return $tabs ? 'mine' : null;
    }
}
