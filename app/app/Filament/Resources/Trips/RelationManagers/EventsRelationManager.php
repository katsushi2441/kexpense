<?php

namespace App\Filament\Resources\Trips\RelationManagers;

use App\Models\TripEvent;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** 出張の申請の記録（新しい順・見るだけ） */
class EventsRelationManager extends RelationManager
{
    protected static string $relationship = 'events';

    protected static ?string $title = '記録（だれが・いつ・何をしたか）';

    public function isReadOnly(): bool { return true; }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('at')->label('日時')->dateTime('Y-m-d H:i'),
                TextColumn::make('summary')->label('内容')->wrap()->description(fn (TripEvent $r) => $r->body),
                TextColumn::make('by')->label('だれ')->placeholder('—'),
            ])
            ->defaultSort('at', 'desc')
            ->paginated([25, 50]);
    }
}
