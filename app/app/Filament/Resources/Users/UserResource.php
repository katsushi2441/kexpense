<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** 社員（管理者だけ）。役割（申請者・承認者・経理・管理者）と部署を決める。社員は消さず、「使う」を外す（申請の記録が残るように） */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $modelLabel = '社員';

    protected static ?string $pluralModelLabel = '社員';

    protected static ?string $navigationLabel = '社員';

    protected static string|\UnitEnum|null $navigationGroup = '設定';

    protected static ?int $navigationSort = 70;

    protected static ?string $slug = 'users';

    /** 管理者だけ。公開デモでは経理の見本ログインにも一覧を見せるが、だれも書き換えられない（見本のログインを変えられると次の人が入れない） */
    public static function canAccess(): bool { $u = auth()->user(); return (bool) ($u?->isAdmin() || (config('kexpense.demo') && $u?->isAccounting())); }

    public static function canCreate(): bool { return ! config('kexpense.demo') && (bool) auth()->user()?->isAdmin(); }

    public static function canEdit(\Illuminate\Database\Eloquent\Model $record): bool { return static::canCreate(); }

    public static function canDeleteAny(): bool { return false; }

    public static function canDelete(\Illuminate\Database\Eloquent\Model $record): bool { return false; }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextInput::make('name')->label('名前')->required(),
            TextInput::make('email')->label('メール（ログインに使う）')->email()->required()->unique(ignoreRecord: true),
            TextInput::make('employee_code')->label('社員番号'),
            Select::make('role')->label('役割')->options(User::ROLES)->default('applicant')->required()
                ->helperText('申請者: 自分の経費を申請／承認者: 部下の申請を承認／経理: 確認・支払い・仕訳／管理者: 設定も'),
            Select::make('department_id')->label('部署')->relationship('department', 'name')->searchable()->preload(),
            TextInput::make('grade')->label('役職（旅費規程）')->maxLength(40)->datalist(fn () => \App\Models\TravelRate::where('grade', '!=', '')->orderBy('sort')->pluck('grade')->all())
                ->helperText('旅費規程の行と同じ名前にすると、その行の日当・宿泊の上限が当てはまります。'),
            Toggle::make('active')->label('使う（外すとログインできません）')->default(true)->inline(false),
            TextInput::make('password')->label('パスワード')->password()->revealable()->minLength(10)
                ->required(fn (string $operation) => $operation === 'create')
                ->dehydrated(fn ($state) => filled($state))
                ->helperText('10文字以上。直すときは、変えるときだけ入れます。'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('employee_code')->label('社員番号')->placeholder('—'),
                TextColumn::make('name')->label('名前')->weight('bold')->searchable()->description(fn (User $r) => $r->email),
                TextColumn::make('department.name')->label('部署')->placeholder('—'),
                TextColumn::make('grade')->label('役職')->placeholder('—'),
                TextColumn::make('role')->label('役割')->badge()->formatStateUsing(fn ($state, User $r) => $r->roleLabel()),
                IconColumn::make('active')->label('使う')->boolean(),
            ])
            ->defaultSort('employee_code')
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListUsers::route('/'), 'create' => Pages\CreateUser::route('/create'), 'edit' => Pages\EditUser::route('/{record}/edit')];
    }
}
