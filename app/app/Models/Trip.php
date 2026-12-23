<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

/**
 * 出張の申請（2026-12-23）。出張の前に、行き先・目的・日程・泊数・仮払いの希望額を出して承認を受ける。
 *   下書き → 申請中（承認待ち）→ 承認済み。申請中は本人が取り下げられ、承認する人は差し戻せる。
 * 承認されたあと:
 *   - 仮払いの希望があれば、経理が仮払いを渡して「仮払いを渡した」にする（渡した日が残る）
 *   - 帰ってきたら、本人が「出張を精算する」で精算の申請（経費の申請・trip_id つき）を作る。日当は旅費規程で入る
 *   - 精算の申請は、経費の申請と同じ流れ（承認 → 経理の確認 → 支払い）。仮払いとの差額は、支払い（追加で払う）か返金で終える
 * 承認する人は、経費の申請と同じく申請した人の部署の責任者（本人のときと部署が無いときは、承認者の役割の人か管理者）。
 */
class Trip extends Model
{
    public const STATUSES = [
        'draft' => '下書き',
        'submitted' => '申請中（承認待ち）',
        'approved' => '承認済み',
        'rejected' => '差し戻し',
    ];

    public const STATUS_COLORS = ['draft' => 'gray', 'submitted' => 'warning', 'approved' => 'success', 'rejected' => 'danger'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['depart_on' => 'date', 'return_on' => 'date', 'submitted_at' => 'datetime', 'approved_at' => 'datetime',
            'advance_paid_on' => 'date', 'advance_exported_at' => 'datetime', 'nights' => 'integer', 'advance_amount' => 'integer', 'estimate' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (Trip $t) {
            $t->no = $t->no ?: self::nextNo();
        });
    }

    public static function nextNo(): string
    {
        $y = now()->format('Y');
        $last = self::where('no', 'like', "TR-$y-%")->orderByDesc('no')->value('no');
        return sprintf('TR-%s-%04d', $y, $last ? ((int) substr($last, -4)) + 1 : 1);
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public function department(): BelongsTo { return $this->belongsTo(Department::class); }

    public function approver(): BelongsTo { return $this->belongsTo(User::class, 'approver_id'); }

    public function report(): HasOne { return $this->hasOne(Report::class); }

    public function events(): HasMany { return $this->hasMany(TripEvent::class)->orderByDesc('at')->orderByDesc('id'); }

    public static function statusLabel(?string $s): string { return self::STATUSES[$s] ?? (string) $s; }

    /** 日数（出発の日と帰る日を含む） */
    public function days(): int
    {
        return ($this->depart_on && $this->return_on) ? (int) $this->depart_on->diffInDays($this->return_on) + 1 : 0;
    }

    /** 当てはまる旅費規程の行 */
    public function rate(): ?TravelRate { return TravelRate::for($this->user); }

    /** 規程どおりの日当の合計（規程が無い・日当が 0 なら 0） */
    public function perDiemTotal(): int
    {
        return $this->days() * (int) ($this->rate()?->per_diem ?? 0);
    }

    /** 規程の宿泊の上限の合計（泊数 × 1泊の上限。上限 0 なら null＝見ない） */
    public function lodgingLimitTotal(): ?int
    {
        $l = (int) ($this->rate()?->lodging_limit ?? 0);
        return $l > 0 ? $l * (int) $this->nights : null;
    }

    /** 渡した仮払いの額（まだ渡していなければ 0） */
    public function advancePaid(): int
    {
        return $this->advance_paid_on ? (int) $this->advance_amount : 0;
    }

    public function addEvent(string $type, string $summary, ?User $by = null, array $extra = []): TripEvent
    {
        return $this->events()->create(array_merge(['at' => now(), 'type' => $type, 'summary' => mb_substr($summary, 0, 250),
            'by_id' => $by?->id, 'by' => $by?->name], $extra));
    }

    /** 進み具合（承認のあとは、仮払いと精算のようすも） */
    public function stageLabel(): string
    {
        if ($this->status !== 'approved') {
            return self::statusLabel($this->status);
        }
        $r = $this->report;
        if ($r) {
            return $r->status === 'paid' ? '精算済み' : '精算中（'.Report::statusLabel($r->status).'）';
        }
        if ($this->advance_amount > 0 && ! $this->advance_paid_on) {
            return '承認済み（仮払い待ち）';
        }
        return '承認済み（精算待ち）';
    }

    // ---- だれが何をできるか（経費の申請と同じ考え方） ----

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
        return $u->role === 'approver';
    }

    public function canView(User $u): bool { return $u->id === $this->user_id || $u->isAccounting() || $this->isApproverOf($u); }

    public function canEdit(User $u): bool { return $u->id === $this->user_id && in_array($this->status, ['draft', 'rejected'], true); }

    public function canSubmit(User $u): bool { return $this->canEdit($u); }

    public function canWithdraw(User $u): bool { return $u->id === $this->user_id && $this->status === 'submitted'; }

    public function canApprove(User $u): bool { return $this->status === 'submitted' && $this->isApproverOf($u); }

    public function canReject(User $u): bool { return $this->status === 'submitted' && $this->isApproverOf($u); }

    /** 仮払いを渡せる: 経理で、承認済み・希望額があり・まだ渡していない（本人は自分に渡せない） */
    public function canPayAdvance(User $u): bool
    {
        return $this->status === 'approved' && $this->advance_amount > 0 && ! $this->advance_paid_on && $u->isAccounting() && $u->id !== $this->user_id;
    }

    /** 精算の申請を作れる: 本人で、承認済み・まだ精算の申請が無い */
    public function canSettle(User $u): bool
    {
        return $u->id === $this->user_id && $this->status === 'approved' && ! $this->report()->exists();
    }

    /** 申請する前に足りないもの */
    public function problems(): array
    {
        $p = [];
        if (! $this->depart_on || ! $this->return_on) {
            $p[] = '出発する日と帰る日を入れてください。';
        } elseif ($this->return_on->lt($this->depart_on)) {
            $p[] = '帰る日が出発する日より前です。';
        } elseif ($this->nights > $this->days() - 1) {
            $p[] = '泊数が日程より多くなっています（'.$this->days().'日なら '.($this->days() - 1).'泊まで）。';
        }
        if (trim((string) $this->destination) === '') {
            $p[] = '行き先を入れてください。';
        }
        if (trim((string) $this->purpose) === '') {
            $p[] = '目的を入れてください。';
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
            throw new \DomainException('この出張の申請は、いまは「'.$what.'」できません（'.$this->stageLabel().'）。');
        }
    }

    public function submit(User $by): void
    {
        $this->deny($this->canSubmit($by), '申請');
        if ($p = $this->problems()) {
            throw new \DomainException("申請できません。\n".implode("\n", $p));
        }
        $mgr = $by->department?->manager_id;
        $this->move('submitted', $this->status === 'rejected' ? '直して申請し直した' : '出張を申請した', $by, [
            'department_id' => $by->department_id, 'approver_id' => ($mgr && $mgr !== $by->id) ? $mgr : null,
            'submitted_at' => now(), 'reject_reason' => null, 'approved_by' => null, 'approved_at' => null]);
    }

    public function withdraw(User $by): void
    {
        $this->deny($this->canWithdraw($by), '取り下げ');
        $this->move('draft', '申請を取り下げた', $by, ['submitted_at' => null]);
    }

    public function approve(User $by, string $comment = ''): void
    {
        $this->deny($this->canApprove($by), '承認');
        $this->move('approved', '出張を承認した', $by, ['approved_by' => $by->id, 'approved_at' => now()], $comment ?: null);
    }

    public function reject(User $by, string $reason): void
    {
        $this->deny($this->canReject($by), '差し戻し');
        if (trim($reason) === '') {
            throw new \DomainException('差し戻す理由を書いてください。');
        }
        $this->move('rejected', '差し戻した: '.$reason, $by, ['reject_reason' => mb_substr($reason, 0, 250)]);
    }

    public function payAdvance(User $by, string $paidOn): void
    {
        $this->deny($this->canPayAdvance($by), '仮払いを渡した');
        DB::transaction(function () use ($by, $paidOn) {
            $this->forceFill(['advance_paid_on' => $paidOn, 'advance_paid_by' => $by->id])->save();
            $this->addEvent('advance', '仮払いを渡した（'.number_format($this->advance_amount).'円・渡した日 '.$paidOn.'）', $by);
        });
    }

    /**
     * 精算の申請（経費の申請の下書き・trip_id つき）を作る。
     * 旅費規程に日当があり、日当の費目があれば、日当の行（帰る日・日数 × 日当）を入れておく。交通費と宿泊は本人が領収書を付けて足す。
     */
    public function settle(User $by, ?string $actor = null): Report
    {
        $this->deny($this->canSettle($by), '精算');
        return DB::transaction(function () use ($by, $actor) {
            $r = Report::create(['user_id' => $this->user_id, 'department_id' => $this->user?->department_id, 'trip_id' => $this->id,
                'title' => '出張の精算 '.$this->destination.'（'.$this->depart_on->format('n/j').'〜'.$this->return_on->format('n/j').'）', 'status' => 'draft']);
            $rate = $this->rate();
            $cat = ExpenseCategory::where('trip_kind', 'per_diem')->where('active', true)->orderBy('sort')->first();
            if ($rate && $rate->per_diem > 0 && $cat) {
                $r->items()->create(['used_on' => $this->return_on->isFuture() ? now()->toDateString() : $this->return_on->toDateString(), 'category_id' => $cat->id,
                    'amount' => $this->perDiemTotal(), 'description' => '日当 '.$this->days().'日 × '.number_format($rate->per_diem).'円（旅費規程: '.$rate->label().'）', 'sort' => 0]);
            }
            $r->recalc();
            $r->addEvent('note', '出張 '.$this->no.' の精算の下書きを作った', $actor ? null : $by, $actor ? ['by' => $actor] : []);
            $this->addEvent('settle', '精算の申請 '.$r->no.' を作った', $actor ? null : $by, $actor ? ['by' => $actor] : []);
            return $r;
        });
    }
}
