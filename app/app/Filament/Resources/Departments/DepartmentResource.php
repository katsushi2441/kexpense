<?php

namespace App\Filament\Resources\Departments;

use App\Filament\Resources\Departments\Pages;
use App\Models\Department;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** 部署（管理者だけ）。部署ごとに、承認する人を1人決める */
class DepartmentResource extends Resource
{
    protected static ?string $model = Department::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?string $modelLabel = '部署';

    protected static ?string $pluralModelLabel = '部署';

    protected static ?string $navigationLabel = '部署';

    protected static string|\UnitEnum|null $navigationGroup = '設定';

    protected static ?int $navigationSort = 60;

    protected static ?string $slug = 'departments';

    /** 管理者だけ。公開デモでは経理の見本ログインにも一覧を見せるが、だれも書き換えられない（見本のログインを変えられると次の人が入れない） */
    public static function canAccess(): bool { $u = auth()->user(); return (bool) ($u?->isAdmin() || (config('kexpense.demo') && $u?->isAccounting())); }

    public static function canCreate(): bool { return ! config('kexpense.demo') && (bool) auth()->user()?->isAdmin(); }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool { return static::canCreate(); }

    public static function canDelete(\Illuminate\Database\Eloquent\Model $record): bool { return static::canCreate(); }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextInput::make('code')->label('記号')->required()->unique(ignoreRecord: true)->maxLength(20),
            TextInput::make('name')->label('部署の名前')->required(),
            Select::make('manager_id')->label('承認する人')->relationship('manager', 'name')->searchable()->preload()
                ->helperText('この部署の人の申請を承認する人。決めないときは、承認者の役割の人ならだれでも承認できます。'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('記号')->badge(),
                TextColumn::make('name')->label('部署')->weight('bold'),
                TextColumn::make('manager.name')->label('承認する人')->placeholder('—'),
                TextColumn::make('users_count')->label('人数')->counts('users'),
            ])
            ->defaultSort('code')
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListDepartments::route('/'), 'create' => Pages\CreateDepartment::route('/create'), 'edit' => Pages\EditDepartment::route('/{record}/edit')];
    }
}
