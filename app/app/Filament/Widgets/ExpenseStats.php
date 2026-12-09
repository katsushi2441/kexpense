<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\Reports\ReportResource;
use App\Models\Report;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** ダッシュボードの数字（2026-12-10）。その人の役割で、いま自分が動かす番のものを出す */
class ExpenseStats extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $u = auth()->user();
        $url = fn (string $tab) => ReportResource::getUrl('index', ['tab' => $tab]);
        $yen = fn ($n) => number_format((int) $n).'円';
        $mine = Report::where('user_id', $u->id);
        $s = [
            Stat::make('下書き・差し戻し', (string) (clone $mine)->whereIn('status', ['draft', 'rejected'])->count())
                ->description('直して申請する')->color((clone $mine)->where('status', 'rejected')->exists() ? 'danger' : 'gray')->url($url('mine')),
            Stat::make('自分の申請（支払い待ち）', $yen((clone $mine)->whereIn('status', ['submitted', 'approved', 'checked'])->sum('total')))
                ->description((clone $mine)->whereIn('status', ['submitted', 'approved', 'checked'])->count().'件が進行中')->color('info')->url($url('mine')),
        ];
        $visible = ReportResource::getEloquentQuery()->get();
        if ($u->role === 'approver' || $u->isAdmin() || $visible->contains(fn (Report $r) => $r->approver_id === $u->id)) {
            $n = $visible->filter(fn (Report $r) => $r->canApprove($u));
            $s[] = Stat::make('承認待ち', (string) $n->count())->description('合計 '.$yen($n->sum('total')))->color($n->count() ? 'warning' : 'gray')->url($url('approve'));
        }
        if ($u->isAccounting()) {
            $c = Report::where('status', 'approved');
            $p = Report::where('status', 'checked');
            $s[] = Stat::make('経理の確認待ち', (string) (clone $c)->count())->description('合計 '.$yen((clone $c)->sum('total')))->color((clone $c)->count() ? 'warning' : 'gray')->url($url('check'));
            $s[] = Stat::make('支払い待ち', $yen((clone $p)->sum('total')))->description((clone $p)->count().'件')->color('primary')->url($url('pay'));
        }
        return $s;
    }
}
