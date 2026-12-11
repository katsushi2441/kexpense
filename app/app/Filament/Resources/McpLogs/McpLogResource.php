<?php

namespace App\Filament\Resources\McpLogs;

use App\Filament\Resources\McpLogs\Pages\ListMcpLogs;
use App\Filament\Resources\McpLogs\Schemas\McpLogForm;
use App\Filament\Resources\McpLogs\Tables\McpLogsTable;
use App\Models\McpLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class McpLogResource extends Resource
{
    protected static ?string $model = McpLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    protected static ?string $modelLabel = 'AIの操作記録';

    protected static ?string $pluralModelLabel = 'AIの操作記録';

    protected static ?string $navigationLabel = 'AIの操作記録';

    protected static string|\UnitEnum|null $navigationGroup = '管理';

    // AI の操作記録を見られるのは経理と管理者だけ
    public static function canAccess(): bool { return (bool) auth()->user()?->isAccounting(); }

    // 記録は見るだけ。作る・直す・消すはできない
    public static function canCreate(): bool { return false; }

    public static function canEdit($record): bool { return false; }

    public static function canDelete($record): bool { return false; }

    public static function form(Schema $schema): Schema
    {
        return McpLogForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return McpLogsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMcpLogs::route('/'),
        ];
    }
}
