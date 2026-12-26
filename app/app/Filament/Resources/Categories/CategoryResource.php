<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Resources\Categories\Pages;
use App\Models\ExpenseCategory;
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

/** 費目（管理者だけ）。申請の明細で選ぶ。仕訳の勘定科目と税区分をここで決める */
class CategoryResource extends Resource
{
    protected static ?string $model = ExpenseCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?string $modelLabel = '費目';

    protected static ?string $pluralModelLabel = '費目';

    protected static ?string $navigationLabel = '費目';

    protected static string|\UnitEnum|null $navigationGroup = '設定';

    protected static ?int $navigationSort = 50;

    protected static ?string $slug = 'categories';

    /** 費目と勘定科目の対応は経理が持つ */
    public static function canAccess(): bool { return (bool) auth()->user()?->isAccounting(); }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            TextInput::make('code')->label('記号')->required()->unique(ignoreRecord: true)->maxLength(20),
            TextInput::make('name')->label('費目の名前')->required()->placeholder('旅費交通費（電車・バス）'),
            TextInput::make('sort')->label('並び順')->numeric()->default(0),
            TextInput::make('account_name')->label('勘定科目（仕訳の借方）')->required()->placeholder('旅費交通費'),
            TextInput::make('tax_label')->label('税区分（会計ソフトでの名前）')->required()->default('課対仕入込10%')
                ->helperText('お使いの会計ソフトの税区分の名前をそのまま入れます。'),
            Select::make('tax_rate')->label('消費税率')->options(ExpenseCategory::TAX_RATES)->default(10)->required()
                ->helperText('税率が変わるときは、この費目を書き換えずに、新しい費目を足してください（過去の税額が変わるため）。')
                ->rule(fn (?ExpenseCategory $record) => function (string $attribute, $value, \Closure $fail) use ($record) {
                    if ($record && (int) $value !== (int) $record->tax_rate && $record->rateLocked()) {
                        $fail('申請済みの明細がある費目なので、税率は変えられません（過去の税額が変わるため）。新しい費目を足してください。');
                    }
                }),
            Select::make('trip_kind')->label('出張の日当・宿泊')->options(ExpenseCategory::TRIP_KINDS)->placeholder('どちらでもない')
                ->helperText('日当は精算の下書きに旅費規程の額で入り、宿泊は規程の上限と比べます。'),
            Toggle::make('is_transport')->label('交通費（出発・到着を入れる）'),
            Toggle::make('need_receipt')->label('領収書が要る')->default(true),
            Toggle::make('active')->label('使う')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('code')->label('記号')->badge(),
                TextColumn::make('name')->label('費目')->weight('bold')->searchable(),
                TextColumn::make('account_name')->label('勘定科目'),
                TextColumn::make('tax_label')->label('税区分'),
                TextColumn::make('trip_kind')->label('出張')->formatStateUsing(fn ($state) => ExpenseCategory::TRIP_KINDS[$state] ?? '')->placeholder('—'),
                IconColumn::make('is_transport')->label('交通費')->boolean(),
                IconColumn::make('need_receipt')->label('領収書')->boolean(),
                IconColumn::make('active')->label('使う')->boolean(),
            ])
            ->defaultSort('sort')
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListCategories::route('/'), 'create' => Pages\CreateCategory::route('/create'), 'edit' => Pages\EditCategory::route('/{record}/edit')];
    }
}
