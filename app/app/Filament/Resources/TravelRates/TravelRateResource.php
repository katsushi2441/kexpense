<?php

namespace App\Filament\Resources\TravelRates;

use App\Filament\Resources\TravelRates\Pages;
use App\Models\TravelRate;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * 旅費規程（2026-12-23・経理と管理者）。役職ごとの日当（1日あたり）と宿泊の上限（1泊あたり）。
 * 金額は会社の旅費規程のとおりに入れる。このシステムは既定の金額を持たない。
 * 社員の「役職」と同じ名前の行が当てはまり、無ければ役職が空の行が当てはまる。
 */
class TravelRateResource extends Resource
{
    protected static ?string $model = TravelRate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMap;

    protected static ?string $modelLabel = '旅費規程';

    protected static ?string $pluralModelLabel = '旅費規程';

    protected static ?string $navigationLabel = '旅費規程';

    protected static string|\UnitEnum|null $navigationGroup = '設定';

    protected static ?int $navigationSort = 55;

    protected static ?string $slug = 'travel-rates';

    public static function canAccess(): bool { return (bool) auth()->user()?->isAccounting(); }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('grade')->label('役職')->maxLength(40)->dehydrateStateUsing(fn ($state) => trim((string) $state))
                ->helperText('社員の「役職」と同じ名前にします（例: 一般・課長・部長）。空にすると、役職の行が無い人みんなに当てはまります。')
                ->unique(ignoreRecord: true),
            TextInput::make('sort')->label('並び順')->numeric()->default(0),
            TextInput::make('per_diem')->label('日当（1日あたり）')->numeric()->minValue(0)->suffix('円')->required()->default(0)
                ->helperText('会社の旅費規程の額。日当を出さないなら 0。精算の下書きに「日数 × この額」が入ります。'),
            TextInput::make('lodging_limit')->label('宿泊の上限（1泊あたり）')->numeric()->minValue(0)->suffix('円')->required()->default(0)
                ->helperText('超えると、精算の申請に「規程の上限を超えています」と出ます（申請は止めません）。上限を見ないなら 0。'),
            TextInput::make('note')->label('メモ')->columnSpanFull()->placeholder('2027年4月改定の規程 第5条'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('grade')->label('役職')->weight('bold')->formatStateUsing(fn ($state) => $state !== '' ? $state : 'だれにでも当てはまる行')->default(''),
                TextColumn::make('per_diem')->label('日当（1日）')->formatStateUsing(fn ($state) => number_format((int) $state).'円')->alignEnd(),
                TextColumn::make('lodging_limit')->label('宿泊の上限（1泊）')->formatStateUsing(fn ($state) => (int) $state > 0 ? number_format((int) $state).'円' : '見ない')->alignEnd(),
                TextColumn::make('note')->label('メモ')->placeholder('—')->wrap(),
            ])
            ->defaultSort('sort')
            ->emptyStateHeading('旅費規程がまだありません')
            ->emptyStateDescription('会社の旅費規程の日当と宿泊の上限を、役職ごとに入れます。入れるまで、精算に日当は入らず、宿泊の上限も見ません。')
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListTravelRates::route('/'), 'create' => Pages\CreateTravelRate::route('/create'), 'edit' => Pages\EditTravelRate::route('/{record}/edit')];
    }
}
