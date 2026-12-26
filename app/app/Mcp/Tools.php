<?php

namespace App\Mcp;

use App\Models\Department;
use App\Models\ExpenseCategory;
use App\Models\Report;
use App\Models\ReportItem;
use App\Models\TravelRate;
use App\Models\Trip;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * MCP の道具（2026-12-11）。AI ができるのは、ここにある操作だけ。
 *  - 読む: 費目・社員・申請の一覧・申請の中身・いま誰待ちか・集計
 *  - 点検する: 申請する前に足りないもの・同じ明細が別の申請にも無いか・領収書の差し替え
 *  - メモを残す: 申請の記録に「AIのメモ」を1行（状態は変わらない）
 *  - 下書きを作る: 本人の申請の下書き（領収書を付けて申請するのは本人）
 * 出張（2026-12-23）: 出張の申請と旅費規程を読む・精算の申請を規程と比べて点検する・本人の出張の申請の下書きを作る。
 * 承認・差し戻し・経理の確認・支払い・仮払いを渡す・仕訳の CSV は、人が画面で行う。AI の道具は無い。
 */
class Tools
{
    public static function definitions(): array
    {
        $o = fn (array $props = [], array $req = []) => ['type' => 'object', 'properties' => (object) $props, 'required' => $req];
        $int = fn (string $d) => ['type' => 'integer', 'description' => $d];
        $str = fn (string $d) => ['type' => 'string', 'description' => $d];
        $statuses = implode('・', array_map(fn ($k, $v) => "$k=$v", array_keys(Report::STATUSES), Report::STATUSES));
        return [
            ['name' => 'expense_categories', 'description' => '費目の一覧（記号・名前・仕訳の勘定科目・税区分・交通費か・領収書が要るか）。',
                'inputSchema' => $o()],
            ['name' => 'expense_users', 'description' => '社員の一覧（番号・名前・メール・役割・部署）。下書きを作る相手を確かめるときに使う。',
                'inputSchema' => $o(['q' => $str('名前・メール・社員番号の一部')])],
            ['name' => 'expense_reports', 'description' => '申請の一覧（新しい順）。状態・申請した人・申請日の範囲・件名で絞れる。状態: '.$statuses,
                'inputSchema' => $o(['status' => $str('状態（カンマ区切りで複数）'), 'user' => $str('申請した人（メール・名前の一部・番号）'),
                    'from' => $str('申請日・作った日 YYYY-MM-DD から'), 'to' => $str('YYYY-MM-DD まで'), 'q' => $str('件名・申請番号の一部'), 'limit' => $int('最大件数（既定 50）')])],
            ['name' => 'expense_report', 'description' => '1件の申請の中身（明細・領収書の有無・記録・いま誰が何をできるか）。',
                'inputSchema' => $o(['report' => $str('申請番号（EX-2026-0001）か id')], ['report'])],
            ['name' => 'expense_queue', 'description' => 'いま誰待ちか（承認待ち・経理の確認待ち・支払い待ち・差し戻し）と、待っている日数。',
                'inputSchema' => $o()],
            ['name' => 'expense_summary', 'description' => '経費の集計（明細の使った日で数える）。既定は承認済み・経理確認済み・支払い済みの申請だけ。',
                'inputSchema' => $o(['from' => $str('使った日 YYYY-MM-DD から'), 'to' => $str('YYYY-MM-DD まで'),
                    'by' => ['type' => 'string', 'enum' => ['category', 'department', 'user', 'month'], 'description' => '何ごとに数えるか（既定 category）'],
                    'status' => $str('数える状態（カンマ区切り。既定 approved,checked,paid）')], ['from', 'to'])],
            ['name' => 'expense_check', 'description' => '申請を点検する（申請する前に足りないもの・同じ日と金額の明細が別の申請にも無いか・領収書が保存後に差し替えられていないか・登録番号の形）。結果は決めつけずに「確かめてほしいこと」として伝える。',
                'inputSchema' => $o(['report' => $str('申請番号か id')], ['report'])],
            ['name' => 'expense_note', 'description' => '申請の記録に AI のメモを1行残す（点検の結果など）。状態は変わらない。',
                'inputSchema' => $o(['report' => $str('申請番号か id'), 'summary' => $str('ひとこと（記録の一覧に出る）'), 'body' => $str('詳しく')], ['report', 'summary'])],
            ['name' => 'expense_draft', 'description' => '本人の経費の申請の下書きを作る（申請はしない）。本人が画面で中身を確かめ、領収書を付けて申請する。金額・日付・支払先は資料にあるものだけ。',
                'inputSchema' => $o([
                    'user' => $str('だれの申請か（メール・社員番号・番号）'), 'title' => $str('件名（例: 12月 大阪出張）'),
                    'reason' => $str('何を見て作ったか（領収書・メール など）'), 'memo' => $str('申請のメモ（任意）'),
                    'items' => ['type' => 'array', 'description' => '明細', 'items' => ['type' => 'object', 'properties' => (object) [
                        'used_on' => $str('使った日 YYYY-MM-DD'), 'category' => $str('費目の記号か名前'), 'amount' => $int('金額（円・税込）'),
                        'payee' => $str('支払先'), 'description' => $str('内容・目的'), 'invoice_no' => $str('登録番号（T＋13桁・あれば）'),
                        'from_place' => $str('交通費: 出発'), 'to_place' => $str('交通費: 到着'), 'round_trip' => ['type' => 'boolean', 'description' => '交通費: 往復'],
                    ], 'required' => ['used_on', 'category', 'amount']]],
                ], ['user', 'title', 'items', 'reason'])],
            ['name' => 'expense_travel_rates', 'description' => '旅費規程（役職ごとの日当（1日あたり）と宿泊の上限（1泊あたり））。社員の役職と同じ名前の行が当てはまり、無ければ役職が空の行。',
                'inputSchema' => $o()],
            ['name' => 'expense_trips', 'description' => '出張の申請の一覧（新しい順）。状態: '.implode('・', array_map(fn ($k, $v) => "$k=$v", array_keys(Trip::STATUSES), Trip::STATUSES)).'。承認のあとは、仮払い・精算の進み具合も返す。',
                'inputSchema' => $o(['status' => $str('状態（カンマ区切り）'), 'user' => $str('申請した人（メール・名前の一部・番号）'), 'q' => $str('行き先・出張番号の一部'), 'limit' => $int('最大件数（既定 50）')])],
            ['name' => 'expense_trip', 'description' => '1件の出張の申請の中身（日程・泊数・当てはまる旅費規程・日当の見込み・宿泊の上限・仮払い・精算の申請と差額・記録）。',
                'inputSchema' => $o(['trip' => $str('出張番号（TR-2026-0001）か id')], ['trip'])],
            ['name' => 'expense_trip_draft', 'description' => '本人の出張の申請の下書きを作る（申請はしない）。本人が画面で中身を確かめて申請する。行き先・日程・仮払いの額は、メールや予定表など資料にあるものだけ。',
                'inputSchema' => $o([
                    'user' => $str('だれの出張か（メール・社員番号・番号）'), 'destination' => $str('行き先'), 'purpose' => $str('目的'),
                    'depart_on' => $str('出発する日 YYYY-MM-DD'), 'return_on' => $str('帰る日 YYYY-MM-DD'), 'nights' => $int('泊数'),
                    'transport_plan' => $str('行き方（任意）'), 'advance_amount' => $int('仮払いの希望額（円・無ければ 0）'),
                    'reason' => $str('何を見て作ったか（メール・予定表 など）'), 'memo' => $str('メモ（任意）'),
                ], ['user', 'destination', 'purpose', 'depart_on', 'return_on', 'nights', 'reason'])],
        ];
    }

    /** @return array{0: mixed, 1: string} [結果, 記録に残す要約] */
    public static function call(string $name, array $a, string $client): array
    {
        return match ($name) {
            'expense_categories' => self::categories(),
            'expense_users' => self::users($a),
            'expense_reports' => self::reports($a),
            'expense_report' => self::report($a),
            'expense_queue' => self::queue(),
            'expense_summary' => self::summary($a),
            'expense_check' => self::check($a),
            'expense_note' => self::note($a, $client),
            'expense_draft' => self::draft($a, $client),
            'expense_travel_rates' => self::travelRates(),
            'expense_trips' => self::trips($a),
            'expense_trip' => self::trip($a),
            'expense_trip_draft' => self::tripDraft($a, $client),
            default => throw new RuntimeException("「{$name}」という道具はありません。承認・差し戻し・経理の確認・支払い・仮払いを渡すことは人が画面で行います。"),
        };
    }

    // ---------------------------------------------------------------- 読む

    private static function categories(): array
    {
        $rows = ExpenseCategory::orderBy('sort')->orderBy('id')->get()->map(fn (ExpenseCategory $c) => [
            'code' => $c->code, 'name' => $c->name, 'account' => $c->account_name, 'tax_label' => $c->tax_label, 'tax_rate' => (int) $c->tax_rate,
            'is_transport' => (bool) $c->is_transport, 'need_receipt' => (bool) $c->need_receipt, 'active' => (bool) $c->active,
        ])->all();
        return [['categories' => $rows], count($rows).'件'];
    }

    private static function users(array $a): array
    {
        $q = trim((string) ($a['q'] ?? ''));
        $rows = User::with('department')->where('active', true)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%$q%")->orWhere('email', 'like', "%$q%")->orWhere('employee_code', 'like', "%$q%")))
            ->orderBy('id')->get()->map(fn (User $u) => [
                'id' => $u->id, 'employee_code' => $u->employee_code, 'name' => $u->name, 'email' => $u->email,
                'role' => $u->roleLabel(), 'department' => $u->department?->name,
            ])->all();
        return [['users' => $rows], count($rows).'人'];
    }

    private static function reports(array $a): array
    {
        $limit = max(1, min((int) ($a['limit'] ?? 50), 200));
        $st = array_filter(array_map('trim', explode(',', (string) ($a['status'] ?? ''))));
        foreach ($st as $s) {
            if (! isset(Report::STATUSES[$s])) {
                throw new RuntimeException("状態「{$s}」はありません。使えるのは ".implode('・', array_keys(Report::STATUSES)).'。');
            }
        }
        $query = Report::with(['user', 'department'])->withCount('items')
            ->when($st, fn ($w) => $w->whereIn('status', $st))
            ->when(($a['user'] ?? '') !== '', fn ($w) => $w->whereIn('user_id', self::findUsers((string) $a['user'])->pluck('id')))
            ->when(($a['from'] ?? '') !== '', fn ($w) => $w->whereRaw('date(coalesce(submitted_at, created_at)) >= ?', [self::date((string) $a['from'])]))
            ->when(($a['to'] ?? '') !== '', fn ($w) => $w->whereRaw('date(coalesce(submitted_at, created_at)) <= ?', [self::date((string) $a['to'])]))
            ->when(($a['q'] ?? '') !== '', fn ($w) => $w->where(fn ($x) => $x->where('title', 'like', '%'.$a['q'].'%')->orWhere('no', 'like', '%'.$a['q'].'%')));
        $count = (clone $query)->count();
        $sum = (int) (clone $query)->sum('total');
        $rows = $query->orderByDesc('id')->limit($limit)->get()->map(fn (Report $r) => self::brief($r))->all();
        return [['count' => $count, 'total' => $sum, 'shown' => count($rows), 'reports' => $rows], "{$count}件"];
    }

    private static function report(array $a): array
    {
        $r = self::findReport($a);
        $r->load(['user', 'department', 'approver', 'items.category', 'events']);
        $names = User::whereIn('id', array_filter([$r->approved_by, $r->checked_by]))->pluck('name', 'id');
        $out = self::brief($r) + [
            'memo' => $r->memo, 'reject_reason' => $r->reject_reason,
            'approver' => $r->approver?->name ?? ($r->status === 'submitted' ? '承認者の役割の人か管理者' : null),
            'approved' => $r->approved_by ? ['by' => $names[$r->approved_by] ?? null, 'at' => $r->approved_at?->format('Y-m-d H:i')] : null,
            'checked' => $r->checked_by ? ['by' => $names[$r->checked_by] ?? null, 'at' => $r->checked_at?->format('Y-m-d H:i')] : null,
            'paid_on' => $r->paid_on?->format('Y-m-d'),
            'journal_exported_at' => $r->journal_exported_at?->format('Y-m-d H:i'),
            'trip' => $r->trip ? ['no' => $r->trip->no, 'destination' => $r->trip->destination, 'depart_on' => $r->trip->depart_on?->format('Y-m-d'),
                'return_on' => $r->trip->return_on?->format('Y-m-d'), 'days' => $r->trip->days(), 'nights' => $r->trip->nights,
                'advance_paid' => $r->advance(), 'balance' => $r->balance(), 'balance_label' => $r->balanceLabel(), 'policy_notes' => $r->policyNotes()] : null,
            'items' => $r->items->map(fn (ReportItem $i) => self::item($i))->all(),
            'events' => $r->events->map(fn ($e) => ['at' => $e->at?->format('Y-m-d H:i'), 'summary' => $e->summary, 'body' => $e->body, 'by' => $e->by])->all(),
            'next' => self::next($r),
        ];
        return [$out, $r->no];
    }

    private static function queue(): array
    {
        $now = now();
        $out = [];
        foreach (['submitted' => 'submitted_at', 'approved' => 'approved_at', 'checked' => 'checked_at', 'rejected' => 'updated_at'] as $s => $since) {
            $rows = Report::with('user')->where('status', $s)->orderBy($since)->get();
            $out[] = ['status' => Report::statusLabel($s), 'count' => $rows->count(), 'total' => (int) $rows->sum('total'),
                'reports' => $rows->map(fn (Report $r) => self::brief($r) + ['waiting_days' => $r->{$since} ? (int) $r->{$since}->diffInDays($now) : null])->all()];
        }
        $ts = Trip::with('user')->where('status', 'submitted')->orderBy('submitted_at')->get();
        $out[] = ['status' => '出張の申請（承認待ち）', 'count' => $ts->count(),
            'trips' => $ts->map(fn (Trip $t) => self::tripBrief($t) + ['waiting_days' => $t->submitted_at ? (int) $t->submitted_at->diffInDays($now) : null])->all()];
        $ta = Trip::with('user')->where('status', 'approved')->where('advance_amount', '>', 0)->whereNull('advance_paid_on')->orderBy('approved_at')->get();
        $out[] = ['status' => '出張の仮払い（経理が渡す番）', 'count' => $ta->count(), 'total' => (int) $ta->sum('advance_amount'),
            'trips' => $ta->map(fn (Trip $t) => self::tripBrief($t) + ['waiting_days' => $t->approved_at ? (int) $t->approved_at->diffInDays($now) : null])->all()];
        return [['queue' => $out, 'note' => '待っている日数は、その状態になってからの日数（差し戻しは差し戻されてから）。'], '誰待ち'];
    }

    private static function summary(array $a): array
    {
        $from = self::date((string) ($a['from'] ?? ''));
        $to = self::date((string) ($a['to'] ?? ''));
        $by = (string) ($a['by'] ?? 'category');
        $st = array_values(array_filter(array_map('trim', explode(',', (string) ($a['status'] ?? 'approved,checked,paid')))));
        foreach ($st as $s) {
            if (! isset(Report::STATUSES[$s])) {
                throw new RuntimeException("状態「{$s}」はありません。");
            }
        }
        $key = match ($by) {
            'category' => 'c.name', 'department' => "coalesce(d.name, '（部署なし）')", 'user' => 'u.name', 'month' => "substr(i.used_on, 1, 7)",
            default => throw new RuntimeException('by は category・department・user・month のどれか'),
        };
        $rows = DB::table('report_items as i')->join('reports as r', 'r.id', '=', 'i.report_id')
            ->join('expense_categories as c', 'c.id', '=', 'i.category_id')->join('users as u', 'u.id', '=', 'r.user_id')
            ->leftJoin('departments as d', 'd.id', '=', 'r.department_id')
            ->whereIn('r.status', $st)->whereBetween('i.used_on', [$from, $to])
            ->selectRaw("$key as k, count(*) as items, count(distinct r.id) as reports, sum(i.amount) as amount")
            ->groupByRaw($key)->orderByRaw($by === 'month' ? 'k' : 'amount desc')->get()
            ->map(fn ($x) => ['key' => $x->k, 'amount' => (int) $x->amount, 'items' => (int) $x->items, 'reports' => (int) $x->reports])->all();
        $total = array_sum(array_column($rows, 'amount'));
        return [['range' => [$from, $to], 'by' => $by, 'status' => array_map(fn ($s) => Report::statusLabel($s), $st), 'rows' => $rows, 'total' => $total,
            'note' => '金額は税込。明細の使った日で数えています。'], "{$from}〜{$to} {$by}"];
    }

    // ---------------------------------------------------------------- 点検する

    private static function check(array $a): array
    {
        $r = self::findReport($a);
        $r->load(['user', 'items.category']);
        $findings = [];
        foreach ($r->problems() as $p) {
            $findings[] = ['kind' => '申請の前に足りない', 'detail' => $p];
        }
        foreach ($r->items as $n => $i) {
            $row = ($n + 1).'行目（'.$i->used_on?->format('Y-m-d').' '.($i->category?->name ?? '').' '.number_format($i->amount).'円）';
            if ($i->receiptIntact() === false) {
                $findings[] = ['kind' => '確かめてほしい', 'detail' => $row.': 領収書のファイルが、保存したときと変わっています（差し替えか、ファイルが無い）。'];
            }
            if ($n1 = $i->rateNote()) {
                $findings[] = ['kind' => '確かめてほしい', 'detail' => $row.': '.$n1.'。'];
            }
            $same = ReportItem::with(['report.user'])->where('report_id', '!=', $r->id)
                ->whereDate('used_on', $i->used_on)->where('amount', $i->amount)
                ->whereHas('report', fn ($w) => $w->where('status', '!=', 'draft'))->limit(5)->get();
            foreach ($same as $s) {
                $findings[] = ['kind' => '確かめてほしい', 'detail' => $row.': 同じ日・同じ金額の明細が別の申請 '.$s->report->no.'（'.$s->report->user?->name.'・'.Report::statusLabel($s->report->status).'）にもあります。二重の申請でないか。'];
            }
            $dup = $r->items->filter(fn ($x) => $x->id !== $i->id && $x->used_on?->equalTo($i->used_on) && $x->amount === $i->amount && $x->category_id === $i->category_id && $x->id > $i->id);
            foreach ($dup as $d) {
                $findings[] = ['kind' => '確かめてほしい', 'detail' => $row.': 同じ申請の中に、日・費目・金額が同じ行がもう1つあります。'];
            }
            if ($i->category?->is_transport && $i->round_trip && $i->from_place && $i->from_place === $i->to_place) {
                $findings[] = ['kind' => '確かめてほしい', 'detail' => $row.': 交通費の出発と到着が同じです。'];
            }
        }
        foreach ($r->policyNotes() as $p) {
            $findings[] = ['kind' => '旅費規程と違う（確かめてほしい）', 'detail' => $p];
        }
        if ($r->trip && $r->trip->status !== 'approved') {
            $findings[] = ['kind' => '確かめてほしい', 'detail' => '出張 '.$r->trip->no.' がまだ承認されていません（'.Trip::statusLabel($r->trip->status).'）。'];
        }
        $out = ['report' => $r->no, 'status' => Report::statusLabel($r->status), 'findings' => $findings,
            'ok' => ! $findings,
            'note' => '見つけたことは決めつけずに「確かめてほしいこと」として伝えてください。承認・差し戻しは人が決めます。記録に残すなら expense_note。'];
        return [$out, $r->no.' 指摘 '.count($findings).'件'];
    }

    // ---------------------------------------------------------------- 書く（メモ・下書き）

    private static function note(array $a, string $client): array
    {
        $r = self::findReport($a);
        $summary = trim((string) ($a['summary'] ?? ''));
        if ($summary === '') {
            throw new RuntimeException('summary（ひとこと）を書いてください。');
        }
        $e = $r->addEvent('note', 'AIのメモ: '.$summary, null, ['by' => 'AI（'.$client.'）', 'body' => trim((string) ($a['body'] ?? '')) ?: null]);
        return [['report' => $r->no, 'event_id' => $e->id, 'status' => Report::statusLabel($r->status).'（変わっていません）', 'url' => self::url($r)], $r->no.' メモ'];
    }

    private static function draft(array $a, string $client): array
    {
        $users = self::findUsers((string) ($a['user'] ?? ''), exact: true);
        if ($users->count() !== 1) {
            throw new RuntimeException('user に当たる社員が'.($users->isEmpty() ? 'いません' : $users->count().'人います').'。メールか社員番号で1人に決めてください（expense_users で確かめる）。');
        }
        $user = $users->first();
        $title = trim((string) ($a['title'] ?? ''));
        $reason = trim((string) ($a['reason'] ?? ''));
        $items = $a['items'] ?? [];
        $errors = [];
        if ($title === '') {
            $errors[] = 'title（件名）が要ります';
        }
        if ($reason === '') {
            $errors[] = 'reason（何を見て作ったか）が要ります';
        }
        if (! is_array($items) || ! $items) {
            $errors[] = 'items（明細）が1行も無い';
            $items = [];
        }
        $cats = ExpenseCategory::where('active', true)->get();
        $rows = [];
        foreach (array_values($items) as $n => $it) {
            $no = ($n + 1).'行目';
            $it = (array) $it;
            $c = $cats->first(fn ($c) => $c->code === (string) ($it['category'] ?? '') || $c->name === (string) ($it['category'] ?? ''));
            if (! $c) {
                $errors[] = "$no: 費目「".($it['category'] ?? '')."」がありません（expense_categories で確かめる）";
            }
            try {
                $d = Carbon::createFromFormat('Y-m-d', (string) ($it['used_on'] ?? ''))->startOfDay();
                if ($d->isFuture()) {
                    $errors[] = "$no: 使った日が先の日付です";
                }
            } catch (\Throwable) {
                $errors[] = "$no: used_on は YYYY-MM-DD";
                $d = null;
            }
            $amount = filter_var($it['amount'] ?? null, FILTER_VALIDATE_INT);
            if ($amount === false || $amount <= 0) {
                $errors[] = "$no: amount は1円以上の整数（税込）";
            }
            $inv = strtoupper(trim((string) ($it['invoice_no'] ?? '')));
            if ($inv !== '' && ! preg_match('/^T\d{13}$/', $inv)) {
                $errors[] = "$no: 登録番号は T と数字13桁";
            }
            $rows[] = ['used_on' => $d?->toDateString(), 'category_id' => $c?->id, 'amount' => (int) $amount,
                'payee' => self::s($it['payee'] ?? null), 'description' => self::s($it['description'] ?? null), 'invoice_no' => $inv ?: null,
                'from_place' => self::s($it['from_place'] ?? null), 'to_place' => self::s($it['to_place'] ?? null),
                'round_trip' => (bool) ($it['round_trip'] ?? false), 'sort' => $n];
        }
        if ($errors) {
            throw new RuntimeException("下書きを作れません:\n".implode("\n", $errors));
        }
        $r = DB::transaction(function () use ($user, $title, $reason, $rows, $a, $client) {
            $r = Report::create(['user_id' => $user->id, 'department_id' => $user->department_id, 'title' => mb_substr($title, 0, 200),
                'status' => 'draft', 'memo' => self::s($a['memo'] ?? null)]);
            foreach ($rows as $row) {
                $r->items()->create($row);
            }
            $r->recalc();
            $r->addEvent('note', 'AIが下書きを作った（申請はまだ）', null, ['by' => 'AI（'.$client.'）', 'body' => $reason]);
            return $r->fresh();
        });
        return [['report' => $r->no, 'owner' => $user->name, 'status' => '下書き（まだ申請していません）', 'total' => (int) $r->total,
            'url' => self::url($r), 'before_submit' => $r->problems(),
            'note' => '本人が画面で中身を確かめ、領収書を付けて申請します。before_submit は申請する前に足りないもの。'], $r->no.' 下書き '.number_format($r->total).'円'];
    }

    // ---------------------------------------------------------------- 出張（2026-12-23）

    private static function travelRates(): array
    {
        $rows = TravelRate::orderBy('sort')->orderBy('id')->get()->map(fn (TravelRate $t) => [
            'grade' => $t->grade !== '' ? $t->grade : '（だれにでも当てはまる行）', 'per_diem' => (int) $t->per_diem,
            'lodging_limit' => (int) $t->lodging_limit ?: null, 'note' => $t->note])->all();
        return [['travel_rates' => $rows, 'note' => '金額は会社の旅費規程。lodging_limit が null は上限を見ない。'], count($rows).'行'];
    }

    private static function trips(array $a): array
    {
        $limit = max(1, min((int) ($a['limit'] ?? 50), 200));
        $st = array_filter(array_map('trim', explode(',', (string) ($a['status'] ?? ''))));
        foreach ($st as $s) {
            if (! isset(Trip::STATUSES[$s])) {
                throw new RuntimeException("状態「{$s}」はありません。使えるのは ".implode('・', array_keys(Trip::STATUSES)).'。');
            }
        }
        $q = Trip::with(['user', 'report'])
            ->when($st, fn ($w) => $w->whereIn('status', $st))
            ->when(($a['user'] ?? '') !== '', fn ($w) => $w->whereIn('user_id', self::findUsers((string) $a['user'])->pluck('id')))
            ->when(($a['q'] ?? '') !== '', fn ($w) => $w->where(fn ($x) => $x->where('destination', 'like', '%'.$a['q'].'%')->orWhere('no', 'like', '%'.$a['q'].'%')));
        $count = (clone $q)->count();
        $rows = $q->orderByDesc('id')->limit($limit)->get()->map(fn (Trip $t) => self::tripBrief($t))->all();
        return [['count' => $count, 'shown' => count($rows), 'trips' => $rows], "{$count}件"];
    }

    private static function trip(array $a): array
    {
        $t = self::findTrip($a);
        $t->load(['user', 'department', 'approver', 'report', 'events']);
        $rate = $t->rate();
        $r = $t->report;
        $out = self::tripBrief($t) + [
            'purpose' => $t->purpose, 'transport_plan' => $t->transport_plan, 'estimate' => $t->estimate, 'memo' => $t->memo, 'reject_reason' => $t->reject_reason,
            'approver' => $t->approver?->name ?? ($t->status === 'submitted' ? '承認者の役割の人か管理者' : null),
            'travel_rate' => $rate ? ['grade' => $rate->label(), 'per_diem' => (int) $rate->per_diem, 'lodging_limit' => (int) $rate->lodging_limit ?: null] : null,
            'per_diem_total' => $t->perDiemTotal(), 'lodging_limit_total' => $t->lodgingLimitTotal(),
            'advance' => ['amount' => (int) $t->advance_amount, 'paid_on' => $t->advance_paid_on?->format('Y-m-d')],
            'settlement' => $r ? ['report' => $r->no, 'status' => Report::statusLabel($r->status), 'total' => (int) $r->total, 'advance_paid' => $r->advance(),
                'balance' => $r->balance(), 'balance_label' => $r->balanceLabel(), 'policy_notes' => $r->policyNotes(), 'url' => self::url($r)] : null,
            'events' => $t->events->map(fn ($e) => ['at' => $e->at?->format('Y-m-d H:i'), 'summary' => $e->summary, 'body' => $e->body, 'by' => $e->by])->all(),
            'next' => match (true) {
                $t->status === 'draft' => '本人が中身を確かめて申請する',
                $t->status === 'submitted' => ($t->approver?->name ?? '承認者の役割の人か管理者').'が承認か差し戻し',
                $t->status === 'rejected' => '本人が直して申請し直す',
                $t->advance_amount > 0 && ! $t->advance_paid_on && ! $r => '経理が仮払いを渡す（本人は帰ってから精算）',
                ! $r => '本人が帰ってから「出張を精算する」で精算の申請を作る',
                default => '精算の申請 '.$r->no.' を進める（'.Report::statusLabel($r->status).'）',
            },
        ];
        return [$out, $t->no];
    }

    private static function tripDraft(array $a, string $client): array
    {
        $users = self::findUsers((string) ($a['user'] ?? ''), exact: true);
        if ($users->count() !== 1) {
            throw new RuntimeException('user に当たる社員が'.($users->isEmpty() ? 'いません' : $users->count().'人います').'。メールか社員番号で1人に決めてください（expense_users で確かめる）。');
        }
        $user = $users->first();
        $errors = [];
        foreach (['destination' => '行き先', 'purpose' => '目的', 'reason' => '何を見て作ったか'] as $k => $label) {
            if (trim((string) ($a[$k] ?? '')) === '') {
                $errors[] = "{$k}（{$label}）が要ります";
            }
        }
        $d = $r = null;
        try {
            $d = Carbon::createFromFormat('Y-m-d', (string) ($a['depart_on'] ?? ''))->startOfDay();
            $r = Carbon::createFromFormat('Y-m-d', (string) ($a['return_on'] ?? ''))->startOfDay();
        } catch (\Throwable) {
            $errors[] = 'depart_on・return_on は YYYY-MM-DD';
        }
        $nights = filter_var($a['nights'] ?? null, FILTER_VALIDATE_INT);
        if ($nights === false || $nights < 0) {
            $errors[] = 'nights は0以上の整数';
        }
        $adv = filter_var($a['advance_amount'] ?? 0, FILTER_VALIDATE_INT);
        if ($adv === false || $adv < 0) {
            $errors[] = 'advance_amount は0以上の整数（円）';
        }
        if ($errors) {
            throw new RuntimeException("下書きを作れません:\n".implode("\n", $errors));
        }
        $t = DB::transaction(function () use ($user, $a, $d, $r, $nights, $adv, $client) {
            $t = Trip::create(['user_id' => $user->id, 'department_id' => $user->department_id, 'destination' => mb_substr(trim((string) $a['destination']), 0, 120),
                'purpose' => mb_substr(trim((string) $a['purpose']), 0, 250), 'depart_on' => $d->toDateString(), 'return_on' => $r->toDateString(), 'nights' => (int) $nights,
                'transport_plan' => self::s($a['transport_plan'] ?? null), 'advance_amount' => (int) $adv, 'memo' => self::s($a['memo'] ?? null), 'status' => 'draft']);
            $t->addEvent('note', 'AIが下書きを作った（申請はまだ）', null, ['by' => 'AI（'.$client.'）', 'body' => trim((string) $a['reason'])]);
            return $t->fresh();
        });
        return [['trip' => $t->no, 'owner' => $user->name, 'status' => '下書き（まだ申請していません）', 'url' => self::tripUrl($t),
            'per_diem_total' => $t->perDiemTotal(), 'lodging_limit_total' => $t->lodgingLimitTotal(), 'before_submit' => $t->problems(),
            'note' => '本人が画面で中身を確かめて申請します。before_submit は申請する前に足りないもの。'], $t->no.' 出張の下書き'];
    }

    private static function tripBrief(Trip $t): array
    {
        return ['id' => $t->id, 'no' => $t->no, 'destination' => $t->destination, 'status' => $t->stageLabel(), 'status_key' => $t->status,
            'user' => $t->user?->name, 'depart_on' => $t->depart_on?->format('Y-m-d'), 'return_on' => $t->return_on?->format('Y-m-d'),
            'days' => $t->days(), 'nights' => (int) $t->nights, 'advance_amount' => (int) $t->advance_amount, 'advance_paid_on' => $t->advance_paid_on?->format('Y-m-d'),
            'settlement' => $t->report?->no, 'url' => self::tripUrl($t)];
    }

    private static function findTrip(array $a): Trip
    {
        $k = trim((string) ($a['trip'] ?? ''));
        $t = ctype_digit($k) ? Trip::find((int) $k) : Trip::where('no', strtoupper($k))->first();
        if (! $t) {
            throw new RuntimeException("出張「{$k}」はありません。出張番号（TR-2026-0001）か id で。");
        }
        return $t;
    }

    private static function tripUrl(Trip $t): string
    {
        return rtrim((string) config('app.url'), '/').'/admin/trips/'.$t->id;
    }

    // ---------------------------------------------------------------- 部品

    private static function brief(Report $r): array
    {
        return ['id' => $r->id, 'no' => $r->no, 'title' => $r->title, 'status' => Report::statusLabel($r->status), 'status_key' => $r->status,
            'user' => $r->user?->name, 'department' => $r->department?->name, 'total' => (int) $r->total,
            'item_count' => $r->items_count ?? $r->items()->count(), 'trip' => $r->trip_id ? $r->trip?->no : null,
            'submitted_at' => $r->submitted_at?->format('Y-m-d H:i'), 'created_at' => $r->created_at?->format('Y-m-d H:i'), 'url' => self::url($r)];
    }

    private static function item(ReportItem $i): array
    {
        return ['used_on' => $i->used_on?->format('Y-m-d'), 'category' => $i->category?->name, 'account' => $i->category?->account_name,
            'amount' => (int) $i->amount, 'tax' => $i->taxAmount(), 'payee' => $i->payee, 'description' => $i->description, 'invoice_no' => $i->invoice_no,
            'route' => $i->category?->is_transport ? trim(($i->from_place ?? '').' → '.($i->to_place ?? '').($i->round_trip ? '（往復）' : '')) : null,
            'receipt' => $i->receipt_path ? ($i->receiptIntact() === false ? '付いている（保存後に変わっている）' : '付いている') : ($i->category?->need_receipt ? '無い（要る費目）' : '無い（要らない費目）')];
    }

    /** いま誰が何をできるか */
    private static function next(Report $r): string
    {
        return match ($r->status) {
            'draft' => '本人が中身を直して申請する',
            'submitted' => ($r->approver?->name ?? '承認者の役割の人か管理者').'が承認か差し戻し（本人は取り下げられる）',
            'approved' => '経理が確認するか差し戻し',
            'checked' => '経理が支払って「支払い済み」にする',
            'paid' => '終わり（経理が仕訳の CSV に出す）',
            'rejected' => '本人が直して申請し直す',
            default => '',
        };
    }

    private static function findReport(array $a): Report
    {
        $k = trim((string) ($a['report'] ?? ''));
        $r = ctype_digit($k) ? Report::find((int) $k) : Report::where('no', strtoupper($k))->first();
        if (! $r) {
            throw new RuntimeException("申請「{$k}」はありません。申請番号（EX-2026-0001）か id で。");
        }
        return $r;
    }

    private static function findUsers(string $q, bool $exact = false)
    {
        $q = trim($q);
        if ($q === '') {
            return collect();
        }
        if (ctype_digit($q) && ($u = User::where('active', true)->find((int) $q))) {
            return collect([$u]);
        }
        $hit = User::where('active', true)->where(fn ($w) => $w->where('email', $q)->orWhere('employee_code', $q))->get();
        if ($hit->isNotEmpty() || $exact) {
            return $hit;
        }
        return User::where('active', true)->where(fn ($w) => $w->where('name', 'like', "%$q%")->orWhere('email', 'like', "%$q%"))->get();
    }

    private static function date(string $s): string
    {
        try {
            return Carbon::createFromFormat('Y-m-d', $s)->toDateString();
        } catch (\Throwable) {
            throw new RuntimeException("日付「{$s}」は YYYY-MM-DD で。");
        }
    }

    private static function s($v): ?string
    {
        $v = trim((string) ($v ?? ''));
        return $v === '' ? null : mb_substr($v, 0, 250);
    }

    private static function url(Report $r): string
    {
        return rtrim((string) config('app.url'), '/').'/admin/reports/'.$r->id;
    }
}
