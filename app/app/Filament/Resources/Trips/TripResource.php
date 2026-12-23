<?php

namespace App\Filament\Resources\Trips;

use App\Filament\Resources\Reports\ReportResource;
use App\Filament\Resources\Trips\Pages;
use App\Filament\Resources\Trips\RelationManagers\EventsRelationManager;
use App\Models\Trip;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * 出張の申請（2026-12-23）。出張の前に承認を受け、仮払いを受け取り、帰ってから精算する。
 * 一覧に出るのは、本人の出張・自分が承認する出張・（経理と管理者は）すべて。経費の申請と同じ考え方。
 */
class TripResource extends Resource
{
    protected static ?string $model = Trip::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperAirplane;

    protected static ?string $modelLabel = '出張の申請';

    protected static ?string $pluralModelLabel = '出張の申請';

    protected static ?string $navigationLabel = '出張の申請';

    protected static ?int $navigationSort = 20;

    protected static ?string $slug = 'trips';

    public static function getEloquentQuery(): Builder
    {
        $u = auth()->user();
        $q = parent::getEloquentQuery()->with(['user', 'department', 'report']);
        if (! $u || $u->isAccounting()) {
            return $q;
        }
        return $q->where(function (Builder $w) use ($u) {
            $w->where('user_id', $u->id)->orWhere('approver_id', $u->id);
            if ($u->role === 'approver') {
                $w->orWhere(fn (Builder $x) => $x->whereNull('approver_id')->where('status', '!=', 'draft')->where('user_id', '!=', $u->id));
            }
        });
    }

    /** 自分が動かす番の出張（承認待ち・仮払い待ち・差し戻し・精算待ち） */
    public static function todoCount(): int
    {
        $u = auth()->user();
        if (! $u) {
            return 0;
        }
        return static::getEloquentQuery()->get()->filter(fn (Trip $t) => $t->canApprove($u) || $t->canPayAdvance($u)
            || ($t->user_id === $u->id && $t->status === 'rejected'))->count();
    }

    public static function getNavigationBadge(): ?string
    {
        $n = static::todoCount();
        return $n ? (string) $n : null;
    }

    public static function canEdit(Model $record): bool { return $record->canEdit(auth()->user()); }

    public static function canDelete(Model $record): bool { return $record->user_id === auth()->id() && $record->status === 'draft'; }

    public static function canDeleteAny(): bool { return false; }

    public static function canView(Model $record): bool { return $record->canView(auth()->user()); }

    private static function run(\Closure $fn, string $done): mixed
    {
        try {
            $r = $fn();
            Notification::make()->title($done)->success()->send();
            return $r;
        } catch (\DomainException $e) {
            Notification::make()->title('できませんでした')->body(new HtmlString(nl2br(e($e->getMessage()))))->danger()->persistent()->send();
            return null;
        }
    }

    /** 状態を動かすボタン。その人がいま押せるものだけ出る */
    public static function flowActions(): array
    {
        $u = fn () => auth()->user();
        return [
            Action::make('submit')->label('申請する')->icon('heroicon-o-paper-airplane')->color('primary')
                ->visible(fn (Trip $record) => $record->canSubmit($u()))
                ->requiresConfirmation()->modalHeading('この出張を申請しますか')->modalDescription('承認されるか差し戻されるまで、中身を直せません。')
                ->action(fn (Trip $record) => self::run(fn () => $record->submit($u()), '申請しました')),
            Action::make('withdraw')->label('取り下げる')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                ->visible(fn (Trip $record) => $record->canWithdraw($u()))
                ->requiresConfirmation()->modalHeading('申請を取り下げますか')
                ->action(fn (Trip $record) => self::run(fn () => $record->withdraw($u()), '取り下げました')),
            Action::make('approve')->label('承認する')->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn (Trip $record) => $record->canApprove($u()))
                ->schema([Textarea::make('comment')->label('ひとこと（任意）')->rows(2)])
                ->action(fn (Trip $record, array $data) => self::run(fn () => $record->approve($u(), (string) ($data['comment'] ?? '')), '承認しました')),
            Action::make('reject')->label('差し戻す')->icon('heroicon-o-arrow-uturn-down')->color('danger')
                ->visible(fn (Trip $record) => $record->canReject($u()))
                ->schema([Textarea::make('reason')->label('差し戻す理由（申請した人に見えます）')->rows(3)->required()])
                ->action(fn (Trip $record, array $data) => self::run(fn () => $record->reject($u(), (string) $data['reason']), '差し戻しました')),
            Action::make('pay_advance')->label('仮払いを渡した')->icon('heroicon-o-banknotes')->color('success')
                ->visible(fn (Trip $record) => $record->canPayAdvance($u()))
                ->modalDescription(fn (Trip $record) => '仮払い '.number_format($record->advance_amount).'円を '.$record->user?->name.'さんに渡したことを記録します。')
                ->schema([DatePicker::make('paid_on')->label('渡した日')->default(fn () => now()->toDateString())->required()->maxDate(now())])
                ->action(fn (Trip $record, array $data) => self::run(fn () => $record->payAdvance($u(), (string) $data['paid_on']), '仮払いを渡したことを記録しました')),
            Action::make('settle')->label('出張を精算する')->icon('heroicon-o-calculator')->color('primary')
                ->visible(fn (Trip $record) => $record->canSettle($u()))
                ->requiresConfirmation()->modalHeading('精算の申請を作りますか')
                ->modalDescription(fn (Trip $record) => '経費の申請の下書きを作ります。'.(($rate = $record->rate()) && $rate->per_diem > 0
                    ? '旅費規程の日当（'.$record->days().'日 × '.number_format($rate->per_diem).'円）を入れておきます。' : '旅費規程に日当が無いので、日当は入りません。')
                    .'交通費と宿泊費を、領収書を付けて足してから申請してください。')
                ->action(function (Trip $record, $livewire) use ($u) {
                    $r = self::run(fn () => $record->settle($u()), '精算の下書きを作りました');
                    if ($r) {
                        $livewire->redirect(ReportResource::getUrl('edit', ['record' => $r]), navigate: false);
                    }
                }),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('出張')->columns(6)->schema([
                TextInput::make('destination')->label('行き先')->required()->maxLength(120)->placeholder('大阪（◯◯商事 本社）')->columnSpan(3),
                TextInput::make('transport_plan')->label('行き方')->maxLength(120)->placeholder('新幹線（のぞみ）')->columnSpan(3),
                Textarea::make('purpose')->label('目的')->required()->rows(2)->maxLength(250)->placeholder('展示会の出展と、◯◯商事への納品の打ち合わせ')->columnSpanFull(),
                DatePicker::make('depart_on')->label('出発する日')->required()->live()->columnSpan(2),
                DatePicker::make('return_on')->label('帰る日')->required()->afterOrEqual('depart_on')->columnSpan(2)
                    ->validationMessages(['after_or_equal' => '帰る日は、出発する日と同じか後にします。']),
                TextInput::make('nights')->label('泊数')->numeric()->minValue(0)->maxValue(60)->default(0)->required()->suffix('泊')->columnSpan(2),
                TextInput::make('estimate')->label('見込みの費用（任意）')->numeric()->minValue(0)->suffix('円')->columnSpan(3),
                TextInput::make('advance_amount')->label('仮払いの希望額')->numeric()->minValue(0)->default(0)->required()->suffix('円')->columnSpan(3)
                    ->helperText('仮払いが要らなければ 0。承認のあと、経理が渡します。'),
                Textarea::make('memo')->label('メモ（承認する人・経理に伝えること）')->rows(2)->columnSpanFull(),
            ]),
        ]);
    }

    /** 旅費規程の見込み（日当の合計・宿泊の上限） */
    public static function policyHtml(Trip $t): HtmlString|string
    {
        $rate = $t->rate();
        if (! $rate) {
            return new HtmlString('<span style="color:#b45309">旅費規程に当てはまる行がありません（役職: '.e($t->user?->grade ?: '未設定').'）。設定の「旅費規程」で入れます。</span>');
        }
        $s = '規程の行: '.e($rate->label()).'<br>日当: '.($rate->per_diem > 0 ? $t->days().'日 × '.number_format($rate->per_diem).'円 = <b>'.number_format($t->perDiemTotal()).'円</b>' : '出さない')
            .'<br>宿泊の上限: '.(($l = $t->lodgingLimitTotal()) !== null ? $t->nights.'泊 × '.number_format($rate->lodging_limit).'円 = <b>'.number_format($l).'円</b>まで' : '見ない');
        return new HtmlString($s);
    }

    public static function settlementHtml(Trip $t): HtmlString|string
    {
        $r = $t->report;
        if (! $r) {
            return $t->status === 'approved' ? '帰ってきたら、本人が「出張を精算する」を押します。' : '—';
        }
        $h = '<a href="'.e(ReportResource::getUrl('view', ['record' => $r])).'" style="color:#0a9a8f;text-decoration:underline">'.e($r->no).'</a>　'
            .e(\App\Models\Report::statusLabel($r->status)).'　合計 '.number_format($r->total).'円';
        if ($b = $r->balanceLabel()) {
            $h .= '<br>仮払い '.number_format($r->advance()).'円との差額: <b>'.e($b).'</b>';
        }
        return new HtmlString($h);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(4)->components([
            TextEntry::make('stage')->label('状態')->badge()->state(fn (Trip $t) => $t->stageLabel())->color(fn (Trip $t) => Trip::STATUS_COLORS[$t->status] ?? 'gray'),
            TextEntry::make('no')->label('出張番号')->copyable(),
            TextEntry::make('user.name')->label('申請した人')->formatStateUsing(fn ($state, Trip $t) => $state.($t->user?->grade ? '（役職: '.$t->user->grade.'）' : '')),
            TextEntry::make('department.name')->label('部署')->placeholder('—'),
            TextEntry::make('destination')->label('行き先')->columnSpan(2),
            TextEntry::make('dates')->label('日程')->state(fn (Trip $t) => $t->depart_on?->format('Y-m-d').' 〜 '.$t->return_on?->format('Y-m-d').'（'.$t->days().'日・'.$t->nights.'泊）')->columnSpan(2),
            TextEntry::make('purpose')->label('目的')->columnSpanFull(),
            TextEntry::make('transport_plan')->label('行き方')->placeholder('—'),
            TextEntry::make('estimate')->label('見込みの費用')->formatStateUsing(fn ($state) => $state !== null ? number_format((int) $state).'円' : '—')->placeholder('—'),
            TextEntry::make('advance')->label('仮払い')->state(fn (Trip $t) => $t->advance_amount > 0
                ? number_format($t->advance_amount).'円（'.($t->advance_paid_on ? $t->advance_paid_on->format('Y-m-d').' に渡した' : 'まだ渡していない').'）' : 'なし'),
            TextEntry::make('approver.name')->label('承認する人')->placeholder('承認者の役割の人'),
            TextEntry::make('reject_reason')->label('差し戻しの理由')->color('danger')->columnSpanFull()->visible(fn (Trip $t) => $t->status === 'rejected'),
            TextEntry::make('policy')->label('旅費規程の見込み')->state(fn (Trip $t) => self::policyHtml($t))->columnSpan(2),
            TextEntry::make('settlement')->label('精算')->state(fn (Trip $t) => self::settlementHtml($t))->columnSpan(2),
            TextEntry::make('memo')->label('メモ')->placeholder('—')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('stage')->label('状態')->badge()->state(fn (Trip $t) => $t->stageLabel())->color(fn (Trip $t) => Trip::STATUS_COLORS[$t->status] ?? 'gray'),
                TextColumn::make('destination')->label('行き先')->searchable()->wrap()->weight('bold')->extraCellAttributes(['style' => 'min-width:9.5rem'])
                    ->description(fn (Trip $t) => $t->no.'・'.($t->user?->name ?? '')),
                TextColumn::make('depart_on')->label('日程')->formatStateUsing(fn ($state, Trip $t) => $t->depart_on?->format('m/d').'〜'.$t->return_on?->format('m/d'))->sortable(),
                TextColumn::make('advance_amount')->label('仮払い')->formatStateUsing(fn ($state) => (int) $state > 0 ? number_format((int) $state).'円' : '—')->alignEnd()->visibleFrom('md'),
                TextColumn::make('user.name')->label('申請した人')->description(fn (Trip $t) => $t->department?->name)->visibleFrom('md'),
            ])
            ->filters([SelectFilter::make('status')->label('状態')->options(Trip::STATUSES)])
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (Trip $t) => self::getUrl('view', ['record' => $t]))
            ->recordActions([ViewAction::make()->label('開く'), EditAction::make()->label('直す')]);
    }

    public static function getRelations(): array
    {
        return [EventsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListTrips::route('/'),
            'create' => Pages\CreateTrip::route('/create'),
            'view' => Pages\ViewTrip::route('/{record}'),
            'edit' => Pages\EditTrip::route('/{record}/edit'),
        ];
    }
}
