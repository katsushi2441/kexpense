<?php

namespace App\Filament\Resources\Reports;

use App\Filament\Resources\Reports\Pages;
use App\Filament\Resources\Reports\RelationManagers\EventsRelationManager;
use App\Models\ExpenseCategory;
use App\Models\Report;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * 経費の申請（2026-12-10）。
 * 一覧に出るのは、本人の申請・自分が承認する申請・（経理と管理者は）すべて。
 * 中身を直せるのは本人だけで、下書きか差し戻しのあいだ。状態はボタン（申請する・承認する・差し戻す…）でしか動かない。
 */
class ReportResource extends Resource
{
    protected static ?string $model = Report::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?string $modelLabel = '経費の申請';

    protected static ?string $pluralModelLabel = '経費の申請';

    protected static ?string $navigationLabel = '経費の申請';

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'reports';

    public static function getEloquentQuery(): Builder
    {
        $u = auth()->user();
        $q = parent::getEloquentQuery()->with(['user', 'department']);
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

    /** 自分が動かす番の申請の数（承認待ち・経理の確認待ち・支払い待ち・差し戻されたもの） */
    public static function todoCount(): int
    {
        $u = auth()->user();
        if (! $u) {
            return 0;
        }
        return static::getEloquentQuery()->get()->filter(fn (Report $r) => $r->canApprove($u) || $r->canCheck($u) || $r->canPay($u)
            || ($r->user_id === $u->id && $r->status === 'rejected'))->count();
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

    private static function run(\Closure $fn, string $done): void
    {
        try {
            $fn();
            Notification::make()->title($done)->success()->send();
        } catch (\DomainException $e) {
            Notification::make()->title('できませんでした')->body(new HtmlString(nl2br(e($e->getMessage()))))->danger()->persistent()->send();
        }
    }

    /** 状態を動かすボタン（一覧と詳しく見る画面で共通）。その人がいま押せるものだけ出る */
    public static function flowActions(): array
    {
        $u = fn () => auth()->user();
        return [
            Action::make('submit')->label('申請する')->icon('heroicon-o-paper-airplane')->color('primary')
                ->visible(fn (Report $record) => $record->canSubmit($u()))
                ->requiresConfirmation()->modalHeading('この内容で申請しますか')
                ->modalDescription(fn (Report $record) => new HtmlString(($n = $record->policyNotes())
                    ? '<span style="color:#b45309;font-weight:700">旅費規程と違うところがあります（申請はできます。承認する人にもこの知らせが見えます）</span><br>'.implode('<br>', array_map('e', $n)).'<br><br>申請すると、承認されるか差し戻されるまで中身を直せません。'
                    : '申請すると、承認されるか差し戻されるまで中身を直せません。'))
                ->action(fn (Report $record) => self::run(fn () => $record->submit($u()), '申請しました')),
            Action::make('withdraw')->label('取り下げる')->icon('heroicon-o-arrow-uturn-left')->color('gray')
                ->visible(fn (Report $record) => $record->canWithdraw($u()))
                ->requiresConfirmation()->modalHeading('申請を取り下げますか')->modalDescription('下書きに戻ります。直して申請し直せます。')
                ->action(fn (Report $record) => self::run(fn () => $record->withdraw($u()), '取り下げました')),
            Action::make('approve')->label('承認する')->icon('heroicon-o-check-circle')->color('success')
                ->visible(fn (Report $record) => $record->canApprove($u()))
                ->schema([Textarea::make('comment')->label('ひとこと（任意）')->rows(2)])
                ->action(fn (Report $record, array $data) => self::run(fn () => $record->approve($u(), (string) ($data['comment'] ?? '')), '承認しました')),
            Action::make('check')->label('経理の確認を済ませる')->icon('heroicon-o-clipboard-document-check')->color('success')
                ->visible(fn (Report $record) => $record->canCheck($u()))
                ->schema([Textarea::make('comment')->label('ひとこと（任意）')->rows(2)])
                ->action(fn (Report $record, array $data) => self::run(fn () => $record->check($u(), (string) ($data['comment'] ?? '')), '確認済みにしました')),
            Action::make('pay')->label(fn (?Report $record) => $record?->payLabel() ?? '支払い済みにする')->icon('heroicon-o-banknotes')->color('success')
                ->visible(fn (Report $record) => $record->canPay($u()))
                ->modalDescription(fn (Report $record) => $record->balanceLabel() ? '出張の仮払い '.number_format($record->advance()).'円との差額: '.$record->balanceLabel() : null)
                ->schema([DatePicker::make('paid_on')->label(fn (?Report $record) => $record && $record->trip_id && $record->balance() < 0 ? '返金を受け取った日' : '支払った日')->default(fn () => now()->toDateString())->required()->maxDate(now())])
                ->action(fn (Report $record, array $data) => self::run(fn () => $record->pay($u(), (string) $data['paid_on']), '支払い済みにしました')),
            Action::make('reject')->label('差し戻す')->icon('heroicon-o-arrow-uturn-down')->color('danger')
                ->visible(fn (Report $record) => $record->canReject($u()))
                ->schema([Textarea::make('reason')->label('差し戻す理由（申請した人に見えます）')->rows(3)->required()])
                ->action(fn (Report $record, array $data) => self::run(fn () => $record->reject($u(), (string) $data['reason']), '差し戻しました')),
        ];
    }

    public static function categoryOptions(): array
    {
        return ExpenseCategory::where('active', true)->orderBy('sort')->orderBy('id')->pluck('name', 'id')->all();
    }

    private static function isTransport($id): bool
    {
        static $t = null;
        $t ??= ExpenseCategory::where('is_transport', true)->pluck('id')->all();
        return in_array((int) $id, $t, true);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('申請')->columns(3)->schema([
                TextInput::make('title')->label('件名')->required()->maxLength(120)->columnSpan(2)->placeholder('12月分 交通費・消耗品'),
                Textarea::make('memo')->label('メモ（承認する人・経理に伝えること）')->rows(2)->columnSpanFull(),
            ]),
            Section::make('明細')->description(fn () => '金額は税込で入れます。領収書は写真か PDF を付けます。'.(config('kexpense.ocr_url') !== '' ? '付けると、日付・金額・支払先・登録番号を読み取って入れます（読み違いがあるので確かめてください）。' : ''))->schema([
                Repeater::make('items')->hiddenLabel()->relationship()->columns(6)->defaultItems(1)->addActionLabel('明細を足す')
                    ->orderColumn('sort')->reorderable(false)->itemLabel(fn (array $state): ?string => trim(($state['used_on'] ?? '').' '.(isset($state['amount']) && $state['amount'] !== '' ? number_format((int) $state['amount']).'円' : '')) ?: null)
                    ->schema([
                        FileUpload::make('receipt_path')->label('領収書（写真・PDF）')->disk('local')->directory('receipts')->visibility('private')
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/heic', 'application/pdf'])
                            ->maxSize((int) config('kexpense.receipt_max_kb'))->storeFileNamesIn('receipt_name')->downloadable(false)->openable(false)->previewable(false)->columnSpanFull(),
                        View::make('filament.receipt-ocr')->columnSpanFull(),
                        DatePicker::make('used_on')->label('使った日')->required()->maxDate(now())->default(fn () => now()->toDateString())->columnSpan(2),
                        Select::make('category_id')->label('費目')->options(fn () => self::categoryOptions())->required()->live()->columnSpan(2),
                        TextInput::make('amount')->label('金額（税込）')->numeric()->minValue(1)->required()->suffix('円')->columnSpan(2),
                        TextInput::make('from_place')->label('出発')->placeholder('名古屋')->columnSpan(2)->visible(fn (Get $get) => self::isTransport($get('category_id'))),
                        TextInput::make('to_place')->label('到着')->placeholder('豊橋')->columnSpan(2)->visible(fn (Get $get) => self::isTransport($get('category_id'))),
                        Toggle::make('round_trip')->label('往復')->inline(false)->columnSpan(2)->visible(fn (Get $get) => self::isTransport($get('category_id'))),
                        TextInput::make('payee')->label('支払先')->placeholder('JR東海・◯◯文具店')->columnSpan(2),
                        TextInput::make('description')->label('内容・目的')->placeholder('◯◯社 打ち合わせ')->columnSpan(4),
                        TextInput::make('invoice_no')->label('登録番号（適格請求書）')->placeholder('T1234567890123')->maxLength(14)->regex('/^T\d{13}$/')
                            ->validationMessages(['regex' => 'T と数字13桁で入れてください。'])->columnSpan(2),
                    ]),
            ]),
        ]);
    }

    public static function itemsHtml(Report $r): HtmlString|string
    {
        $items = $r->items()->with('category')->get();
        if ($items->isEmpty()) {
            return '—';
        }
        $td = 'padding:6px 8px;vertical-align:top';
        $h = '<div style="overflow-x:auto"><table style="width:100%;min-width:560px;font-size:13.5px;border-collapse:collapse">'
           .'<tr style="border-bottom:2px solid #d1d5db;color:#4b5563;text-align:left"><th style="'.$td.'">使った日</th><th style="'.$td.'">費目</th><th style="'.$td.'">内容</th><th style="'.$td.';text-align:right">金額（税込）</th><th style="'.$td.'">領収書</th></tr>';
        foreach ($items as $i) {
            $what = array_filter([$i->category?->is_transport && $i->from_place ? e($i->from_place).' → '.e($i->to_place).($i->round_trip ? '（往復）' : '（片道）') : null,
                $i->payee ? e($i->payee) : null, $i->description ? e($i->description) : null, $i->invoice_no ? '登録番号 '.e($i->invoice_no) : null]);
            $ok = $i->receiptIntact();
            $rc = $i->receipt_path
                ? '<a href="'.e(route('receipt', $i)).'" target="_blank" rel="noopener" style="color:#0a9a8f;text-decoration:underline">開く</a>'.($ok === false ? ' <span style="color:#b91c1c;font-weight:700">保存したときと中身が違います</span>' : '')
                : ($i->category?->need_receipt ? '<span style="color:#b91c1c">なし</span>' : '<span style="color:#6b7280">不要</span>');
            $h .= '<tr style="border-bottom:1px solid #e5e7eb"><td style="'.$td.';white-space:nowrap">'.$i->used_on?->format('Y-m-d').'</td><td style="'.$td.'">'.e($i->category?->name).(($n = $i->rateNote()) ? '<br><span style="color:#b45309;font-size:12.5px">'.e($n).'</span>' : '').'</td><td style="'.$td.'">'.implode('<br>', $what).'</td>'
                .'<td style="'.$td.';text-align:right;white-space:nowrap">'.number_format($i->amount).'円</td><td style="'.$td.';white-space:nowrap">'.$rc.'</td></tr>';
        }
        $h .= '<tr><td colspan="3" style="'.$td.';text-align:right;font-weight:700">合計</td><td style="'.$td.';text-align:right;font-weight:700;white-space:nowrap">'.number_format($items->sum('amount')).'円</td><td></td></tr>';
        return new HtmlString($h.'</table></div>');
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->columns(4)->components([
            TextEntry::make('status')->label('状態')->badge()->formatStateUsing(fn ($state) => Report::statusLabel($state))->color(fn ($state) => Report::STATUS_COLORS[$state] ?? 'gray'),
            TextEntry::make('no')->label('申請番号')->copyable(),
            TextEntry::make('user.name')->label('申請した人'),
            TextEntry::make('department.name')->label('部署')->placeholder('—'),
            TextEntry::make('total')->label('合計（税込）')->formatStateUsing(fn ($state) => number_format((int) $state).'円')->weight('bold'),
            TextEntry::make('submitted_at')->label('申請した日')->dateTime('Y-m-d H:i')->placeholder('—'),
            TextEntry::make('approver.name')->label('承認する人')->placeholder('承認者の役割の人'),
            TextEntry::make('paid_on')->label('支払った日')->date('Y-m-d')->placeholder('—'),
            TextEntry::make('trip_view')->label('出張')->columnSpan(2)->visible(fn (Report $r) => (bool) $r->trip_id)
                ->state(fn (Report $r) => $r->trip ? new HtmlString('<a href="'.e(\App\Filament\Resources\Trips\TripResource::getUrl('view', ['record' => $r->trip])).'" style="color:#0a9a8f;text-decoration:underline">'.e($r->trip->no).'</a> '
                    .e($r->trip->destination).'（'.$r->trip->depart_on?->format('Y-m-d').'〜'.$r->trip->return_on?->format('Y-m-d').'・'.$r->trip->days().'日・'.$r->trip->nights.'泊）') : '—'),
            TextEntry::make('advance_view')->label('仮払い・差額')->columnSpan(2)->visible(fn (Report $r) => (bool) $r->trip_id)
                ->state(fn (Report $r) => $r->advance() > 0 ? '仮払い '.number_format($r->advance()).'円 → '.$r->balanceLabel()
                    : ($r->trip && $r->trip->advance_amount > 0 ? '仮払い '.number_format($r->trip->advance_amount).'円はまだ渡していません' : '仮払いなし（合計を払う）'))->weight('bold'),
            TextEntry::make('policy_view')->label('旅費規程と違うところ（知らせ）')->columnSpanFull()->color('warning')->visible(fn (Report $r) => (bool) $r->trip_id)
                ->state(fn (Report $r) => ($n = $r->policyNotes()) ? new HtmlString(implode('<br>', array_map('e', $n))) : '規程どおりです（日当・宿泊の上限）')->color(fn (Report $r) => $r->policyNotes() ? 'danger' : 'success'),
            TextEntry::make('reject_reason')->label('差し戻しの理由')->color('danger')->columnSpanFull()->visible(fn (Report $r) => $r->status === 'rejected'),
            TextEntry::make('items_view')->label('明細')->columnSpanFull()->state(fn (Report $r) => self::itemsHtml($r)),
            TextEntry::make('memo')->label('メモ')->placeholder('—')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('status')->label('状態')->badge()->formatStateUsing(fn ($state) => Report::statusLabel($state))->color(fn ($state) => Report::STATUS_COLORS[$state] ?? 'gray'),
                // スマホの幅では、申請した人・申請した日の列をたたみ、件名の下に 番号・申請した人 を出す（件名が1字ずつ折れないように幅も確保する）
                TextColumn::make('title')->label('件名')->searchable()->wrap()->weight('bold')->extraCellAttributes(['style' => 'min-width:9.5rem'])
                    ->description(fn (Report $r) => $r->no.'・'.($r->user?->name ?? '')),
                TextColumn::make('user.name')->label('申請した人')->searchable()->description(fn (Report $r) => $r->department?->name)->visibleFrom('md'),
                TextColumn::make('total')->label('合計（税込）')->formatStateUsing(fn ($state) => number_format((int) $state).'円')->alignEnd()->sortable(),
                TextColumn::make('submitted_at')->label('申請した日')->date('m/d')->placeholder('—')->sortable()->visibleFrom('md'),
                TextColumn::make('paid_on')->label('支払った日')->date('m/d')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')->label('状態')->options(Report::STATUSES),
                SelectFilter::make('department_id')->label('部署')->relationship('department', 'name')->visible(fn () => auth()->user()?->isAccounting()),
            ])
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (Report $r) => self::getUrl('view', ['record' => $r]))
            ->recordActions([ViewAction::make()->label('開く'), EditAction::make()->label('直す')]);
    }

    public static function getRelations(): array
    {
        return [EventsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListReports::route('/'),
            'create' => Pages\CreateReport::route('/create'),
            'view' => Pages\ViewReport::route('/{record}'),
            'edit' => Pages\EditReport::route('/{record}/edit'),
        ];
    }
}
