<?php

namespace App\Filament\Resources\Trips\Pages;

use App\Filament\Resources\Trips\TripResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListTrips extends ListRecords
{
    protected static string $resource = TripResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('出張を申請する')];
    }

    public function getTabs(): array
    {
        $u = auth()->user();
        $tabs = ['mine' => Tab::make('自分の出張')->modifyQueryUsing(fn (Builder $q) => $q->where('user_id', $u->id))];
        if ($u->role === 'approver' || $u->isAdmin()) {
            $tabs['approve'] = Tab::make('承認待ち')->modifyQueryUsing(fn (Builder $q) => $q->where('status', 'submitted')->where('user_id', '!=', $u->id));
        }
        if ($u->isAccounting()) {
            $tabs['advance'] = Tab::make('仮払い待ち')->modifyQueryUsing(fn (Builder $q) => $q->where('status', 'approved')->where('advance_amount', '>', 0)->whereNull('advance_paid_on'));
            $tabs['all'] = Tab::make('すべて');
        }
        return count($tabs) > 1 ? $tabs : [];
    }
}
