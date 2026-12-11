<?php

namespace App\Filament\Resources\McpLogs\Tables;

use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class McpLogsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->label('時刻')->dateTime('m-d H:i:s')->sortable(),
                TextColumn::make('client')->label('AI'),
                TextColumn::make('tool')->label('操作')->badge(),
                IconColumn::make('ok')->label('結果')->boolean(),
                TextColumn::make('message')->label('要約・エラー')->wrap()->limit(80),
                TextColumn::make('arguments')->label('引数')->formatStateUsing(fn ($state) => is_array($state) ? json_encode($state, JSON_UNESCAPED_UNICODE) : (string) $state)
                    ->wrap()->limit(120)->fontFamily('mono')->size('xs'),
            ])
            ->filters([SelectFilter::make('tool')->label('操作')->options(fn () => \App\Models\McpLog::query()->distinct()->pluck('tool', 'tool')->all())])
            ->defaultSort('id', 'desc');
    }
}
