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

    public function items(): HasMany { return $this->hasMany(ReportItem::class)->orderBy('used_on')->orderBy('id'); }

    public function events(): HasMany { return $this->hasMany(ReportEvent::class)->orderByDesc('at')->orderByDesc('id'); }

    public static function statusLabel(?string $s): string { return self::STATUSES[$s] ?? (string) $s; }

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
        $this->move('paid', '支払い済みにした（支払日 '.$paidOn.'）', $by, ['paid_on' => $paidOn]);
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
