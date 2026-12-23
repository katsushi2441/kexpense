<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * 経費の申請（2026-12-10）。
 * 状態は決まった経路でしか動かない:
 *   下書き → 申請中（承認待ち）→ 承認済み（経理の確認待ち）→ 経理確認済み（支払い待ち）→ 支払い済み
 *   申請中・承認済みからは「差し戻し」。差し戻された申請は、本人が直して申請し直す。申請中は本人が取り下げられる。
 * 状態を変えると、だれが・いつ・何をしたかが記録（report_events）に1行残る。
 * 中身（明細・領収書）を直せるのは、下書きと差し戻しのあいだだけ。
 * 出張の精算（trip_id あり・2026-12-23）も同じ流れ。仮払いを渡していれば、合計との差額を
 * 「追加で払う」（合計が多い）か「返金を受ける」（仮払いが多い）で終える。旅費規程と違うところは policyNotes() で知らせる（止めはしない）。
 */
class Report extends Model
{
    public const STATUSES = [
        'draft' => '下書き',
        'submitted' => '申請中（承認待ち）',
        'approved' => '承認済み（経理の確認待ち）',
        'checked' => '経理確認済み（支払い待ち）',
        'paid' => '支払い済み',
        'rejected' => '差し戻し',
    ];

    public const STATUS_COLORS = ['draft' => 'gray', 'submitted' => 'warning', 'approved' => 'info', 'checked' => 'primary', 'paid' => 'success', 'rejected' => 'danger'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'approved_at' => 'datetime', 'checked_at' => 'datetime', 'paid_on' => 'date', 'journal_exported_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (Report $r) {
            $r->no = $r->no ?: self::nextNo();
        });
    }

    /** 申請番号（EX-年-連番） */
    public static function nextNo(): string
    {
        $y = now()->format('Y');
        $last = self::where('no', 'like', "EX-$y-%")->orderByDesc('no')->value('no');
        return sprintf('EX-%s-%04d', $y, $last ? ((int) substr($last, -4)) + 1 : 1);
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public function department(): BelongsTo { return $this->belongsTo(Department::class); }

    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approver_id'); }

    public function trip(): BelongsTo { return $this->belongsTo(Trip::class); }

    public function items(): HasMany { return $this->hasMany(ReportItem::class)->orderBy('used_on')->orderBy('id'); }

    public function events(): HasMany { return $this->hasMany(ReportEvent::class)->orderByDesc('at')->orderByDesc('id'); }

    public static function statusLabel(?string $s): string { return self::STATUSES[$s] ?? (string) $s; }

    /** 出張の精算なら、渡した仮払いの額（それ以外・まだ渡していなければ 0） */
    public function advance(): int
    {
        return $this->trip_id ? (int) ($this->trip?->advancePaid() ?? 0) : 0;
    }

    /** 差額（合計 − 仮払い）。プラスは追加で払う額、マイナスは返金を受ける額 */
    public function balance(): int
    {
        return (int) $this->total - $this->advance();
    }

    /** 差額の言い方（出張の精算で仮払いがあるときだけ） */
    public function balanceLabel(): ?string
    {
        if (! $this->trip_id || $this->advance() === 0) {
            return null;
        }
        $b = $this->balance();
        return $b > 0 ? '追加で払う '.number_format($b).'円' : ($b < 0 ? '返金を受ける '.number_format(-$b).'円' : '差額なし（0円）');
    }

    /**
     * 出張の精算で、旅費規程と違うところ（知らせるだけ・申請は止めない）。
     * - 日当の行の合計が、日数 × 規程の日当と違う
     * - 宿泊の行の合計が、泊数 × 規程の1泊の上限を超えている
     * - 規程の行が無い、日当・宿泊の費目が無い
     */
    public function policyNotes(): array
    {
        $t = $this->trip;
        if (! $t) {
            return [];
        }
        $n = [];
        $rate = $t->rate();
        $items = $this->items()->with('category')->get();
        if (! $rate) {
            $n[] = '旅費規程に、'.$this->user?->name.'さん（役職: '.($this->user?->grade ?: '未設定').'）に当てはまる行がありません。日当・宿泊の上限を確かめられません。';
            return $n;
        }
        $perDiem = (int) $items->filter(fn ($i) => $i->category?->trip_kind === 'per_diem')->sum('amount');
        if ($rate->per_diem > 0 && $perDiem !== $t->perDiemTotal()) {
            $n[] = '日当の合計 '.number_format($perDiem).'円が、規程（'.$t->days().'日 × '.number_format($rate->per_diem).'円 = '.number_format($t->perDiemTotal()).'円）と違います。';
        }
        if ($rate->per_diem === 0 && $perDiem > 0) {
            $n[] = '旅費規程（'.$rate->label().'）では日当を出さないことになっていますが、日当の行が '.number_format($perDiem).'円あります。';
        }
        $lodging = (int) $items->filter(fn ($i) => $i->category?->trip_kind === 'lodging')->sum('amount');
        $limit = $t->lodgingLimitTotal();
        if ($limit !== null && $lodging > $limit) {
            $n[] = '宿泊の合計 '.number_format($lodging).'円が、規程の上限（'.$t->nights.'泊 × '.number_format($rate->lodging_limit).'円 = '.number_format($limit).'円）を '.number_format($lodging - $limit).'円超えています。';
        }
        if ($t->nights === 0 && $lodging > 0) {
            $n[] = '出張の申請は日帰り（0泊）ですが、宿泊の行が '.number_format($lodging).'円あります。';
        }
        return $n;
    }

    public function recalc(): void
    {
        $this->forceFill(['total' => (int) $this->items()->sum('amount')])->saveQuietly();
    }

    public function addEvent(string $type, string $summary, ?User $by = null, array $extra = []): ReportEvent
    {
        return $this->events()->create(array_merge(['at' => now(), 'type' => $type, 'summary' => mb_substr($summary, 0, 250),
            'by_id' => $by?->id, 'by' => $by?->name], $extra));
    }

    // ---- だれが何をできるか ----

    /** 見られる人: 本人・承認する人・経理・管理者 */
    public function canView(User $u): bool
    {
        return $u->id === $this->user_id || $u->isAccounting() || $this->isApproverOf($u);
    }

    /** 中身を直せる: 本人で、下書きか差し戻しのあいだだけ */
    public function canEdit(User $u): bool
    {
        return $u->id === $this->user_id && in_array($this->status, ['draft', 'rejected'], true);
    }

    /** この申請を承認する立場の人か（本人は自分の申請を承認できない） */
    public function isApproverOf(User $u): bool
    {
        if ($u->id === $this->user_id) {
            return false;
        }
        if ($u->isAdmin()) {
            return true;
        }
        if ($this->approver_id) {
            return $u->id === $this->approver_id;
        }
        return $u->role === 'approver';   // 承認する人が決まっていない申請は、承認者の役割の人ならだれでも
    }

    public function canSubmit(User $u): bool { return $this->canEdit($u); }

    public function canWithdraw(User $u): bool { return $u->id === $this->user_id && $this->status === 'submitted'; }

    public function canApprove(User $u): bool { return $this->status === 'submitted' && $this->isApproverOf($u); }

    public function canCheck(User $u): bool { return $this->status === 'approved' && $u->isAccounting() && $u->id !== $this->user_id; }

    public function canPay(User $u): bool { return $this->status === 'checked' && $u->isAccounting(); }

    /** 支払い済みにするボタンの名前（出張の精算で仮払いがあれば、差額の向きで変わる） */
    public function payLabel(): string
    {
        if (! $this->trip_id || $this->advance() === 0) {
            return '支払い済みにする';
        }
        $b = $this->balance();
        return $b > 0 ? '差額を払った' : ($b < 0 ? '返金を受けた' : '精算済みにする（差額なし）');
    }

    public function canReject(User $u): bool
    {
        return ($this->status === 'submitted' && $this->isApproverOf($u)) || ($this->status === 'approved' && $u->isAccounting() && $u->id !== $this->user_id);
    }

    // ---- 状態を動かす（できない人・できない状態なら止める） ----

    /** 申請する前に足りないもの（空なら申請できる） */
    public function problems(): array
    {
        $p = [];
        $items = $this->items()->with('category')->get();
        if ($items->isEmpty()) {
            $p[] = '明細が1行もありません。';
        }
        foreach ($items as $n => $i) {
            $row = ($n + 1).'行目（'.$i->used_on?->format('m/d').' '.($i->category?->name ?? '').'）';
            if ($i->amount <= 0) {
                $p[] = $row.': 金額が入っていません。';
            }
            if ($i->used_on && $i->used_on->isFuture()) {
                $p[] = $row.': 使った日が先の日付です。';
            }
            if ($i->category?->need_receipt && ! $i->receipt_path) {
                $p[] = $row.': 領収書が付いていません。';
            }
            if ($i->category?->is_transport && (! $i->from_place || ! $i->to_place)) {
                $p[] = $row.': 交通費の区間（出発・到着）が入っていません。';
            }
            if ($i->invoice_no && ! preg_match('/^T\d{13}$/', $i->invoice_no)) {
                $p[] = $row.': 登録番号は T と数字13桁です。';
            }
        }
        return $p;
    }

    private function move(string $to, string $summary, User $by, array $fill = [], ?string $body = null): void
    {
        DB::transaction(function () use ($to, $summary, $by, $fill, $body) {
            $from = $this->status;
            $this->forceFill(array_merge(['status' => $to], $fill))->save();
            $this->addEvent('status', $summary, $by, ['from_status' => $from, 'to_status' => $to, 'body' => $body]);
        });
    }

    private function deny(bool $ok, string $what): void
    {
        if (! $ok) {
            throw new \DomainException('この申請は、いまは「'.$what.'」できません（状態: '.self::statusLabel($this->status).'）。');
        }
    }

    public function submit(User $by): void
    {
        $this->deny($this->canSubmit($by), '申請');
        if ($p = $this->problems()) {
            throw new \DomainException("申請できません。\n".implode("\n", $p));
        }
        $this->recalc();
        // 承認する人: 申請した人の部署の承認者。本人が承認者のとき・部署が無いときは決めない（承認者の役割の人か管理者が承認する）
        $mgr = $by->department?->manager_id;
        $this->move('submitted', $this->status === 'rejected' ? '直して申請し直した' : '申請した', $by, [
            'department_id' => $by->department_id, 'approver_id' => ($mgr && $mgr !== $by->id) ? $mgr : null,
            'submitted_at' => now(), 'reject_reason' => null, 'approved_by' => null, 'approved_at' => null, 'checked_by' => null, 'checked_at' => null]);
    }

    public function withdraw(User $by): void
    {
        $this->deny($this->canWithdraw($by), '取り下げ');
        $this->move('draft', '申請を取り下げた', $by, ['submitted_at' => null]);
    }

    public function approve(User $by, string $comment = ''): void
    {
        $this->deny($this->canApprove($by), '承認');
        $this->move('approved', '承認した', $by, ['approved_by' => $by->id, 'approved_at' => now()], $comment ?: null);
    }

    public function check(User $by, string $comment = ''): void
    {
        $this->deny($this->canCheck($by), '経理の確認');
        $this->move('checked', '経理が確認した', $by, ['checked_by' => $by->id, 'checked_at' => now()], $comment ?: null);
    }

    public function pay(User $by, string $paidOn): void
    {
        $this->deny($this->canPay($by), '支払い済みに');
        $b = $this->balance();
        $what = ! $this->trip_id || $this->advance() === 0 ? '支払い済みにした（支払日 '.$paidOn.'）'
            : ($b > 0 ? '仮払いとの差額 '.number_format($b).'円を払った（支払日 '.$paidOn.'）'
            : ($b < 0 ? '仮払いの残り '.number_format(-$b).'円の返金を受けた（受け取った日 '.$paidOn.'）' : '仮払いと同じ額で精算した（差額なし・'.$paidOn.'）'));
        DB::transaction(function () use ($what, $by, $paidOn) {
            $this->move('paid', $what, $by, ['paid_on' => $paidOn]);
            $this->trip?->addEvent('settle', '精算 '.$this->no.': '.$what, $by);
        });
    }

    public function reject(User $by, string $reason): void
    {
        $this->deny($this->canReject($by), '差し戻し');
        if (trim($reason) === '') {
            throw new \DomainException('差し戻す理由を書いてください。');
        }
        $this->move('rejected', '差し戻した: '.$reason, $by, ['reject_reason' => mb_substr($reason, 0, 250)]);
    }
}
