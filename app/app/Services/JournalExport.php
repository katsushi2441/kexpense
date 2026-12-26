<?php

namespace App\Services;

use App\Models\ExpenseCategory;
use App\Models\Report;
use App\Models\Trip;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * 仕訳の CSV（弥生会計の「仕訳日記帳」に取り込める形・25項目・Shift_JIS）を作る（2026-12-10、出張の仮払いは 2026-12-23）。
 * 1) 経理が確認した申請（経理確認済み・支払い済み）の明細1行につき仕訳1行。
 *      借方: 費目の勘定科目（税区分は費目の設定・金額は税込）／貸方: 未払金（補助科目に申請した人の名前）。日付は使った日
 * 2) 出張の仮払いを渡したとき（渡した日が期間に入るもの）: 1行。
 *      借方: 仮払金（補助科目に申請した人）／貸方: 普通預金（.env の KEXPENSE_ADVANCE_PAY_ACCOUNT）。日付は渡した日
 * 3) 出張の精算で仮払いを渡していたら、1) に加えて1行。
 *      借方: 未払金（補助科目に申請した人）／貸方: 仮払金（同じ）。金額は渡した仮払いの額。日付は経理が確認した日
 *    これで未払金に差額が残る（プラスなら追加で払う額、マイナスなら返金を受ける額）。差額を払った・受け取った仕訳は、これまでどおり会計ソフトで付ける。
 * 出した申請・仮払いには、出した日時の印が付く（同じものを二度取り込まないため）。
 */
class JournalExport
{
    public static function build(string $from, string $to, bool $onlyNew): array
    {
        $q = Report::whereIn('status', ['checked', 'paid'])
            ->whereDate('checked_at', '>=', $from)->whereDate('checked_at', '<=', $to)->with(['items.category', 'user', 'department', 'trip'])->orderBy('id');
        if ($onlyNew) {
            $q->whereNull('journal_exported_at');
        }
        $reports = $q->get();
        $tq = Trip::whereNotNull('advance_paid_on')->where('advance_amount', '>', 0)
            ->whereDate('advance_paid_on', '>=', $from)->whereDate('advance_paid_on', '<=', $to)->with(['user', 'department'])->orderBy('id');
        if ($onlyNew) {
            $tq->whereNull('advance_exported_at');
        }
        $trips = $tq->get();
        $unset = $reports->flatMap->items->map->category->filter(fn ($c) => $c?->tax_label === ExpenseCategory::TAX_LABEL_UNSET)->pluck('name')->unique();
        if ($unset->isNotEmpty()) {
            throw new RuntimeException('費目「'.$unset->implode('」「').'」の税区分に、会計ソフトでの名前がまだ入っていません。設定の「費目」で入れてから、もう一度出してください。');
        }
        $credit = (string) config('kexpense.credit_account');
        $creditTax = (string) config('kexpense.credit_tax_label');
        $adv = (string) config('kexpense.advance_account');
        $advPay = (string) config('kexpense.advance_pay_account');
        $lines = [];
        $total = 0;
        // 弥生会計の25項目: 識別フラグ,伝票No,決算,取引日付,借方勘定科目,借方補助科目,借方部門,借方税区分,借方金額,借方税金額,貸方勘定科目,貸方補助科目,貸方部門,貸方税区分,貸方金額,貸方税金額,摘要,番号,期日,タイプ,生成元,仕訳メモ,付箋1,付箋2,調整
        $line = fn (string $date, string $dr, string $drSub, string $dep, string $drTax, int $amount, int $tax, string $cr, string $crSub, string $crTax, string $memo, string $inv = '')
            => ['2000', '', '', $date, $dr, $drSub, $dep, $drTax, $amount, $tax, $cr, $crSub, '', $crTax, $amount, 0, mb_substr($memo, 0, 64), '', '', '0', '', $inv, '0', '0', 'no'];
        foreach ($trips as $t) {
            $lines[] = $line($t->advance_paid_on->format('Y/m/d'), $adv, $t->user?->name ?? '', $t->department?->name ?? '', '対象外', (int) $t->advance_amount, 0,
                $advPay, '', '対象外', '仮払い '.$t->destination.' ('.$t->user?->name.' '.$t->no.')');
        }
        foreach ($reports as $r) {
            foreach ($r->items as $i) {
                $memo = trim(implode(' ', array_filter([$i->payee, $i->category?->is_transport && $i->from_place ? $i->from_place.'-'.$i->to_place.($i->round_trip ? '往復' : '') : null,
                    $i->description, '('.$r->user?->name.' '.$r->no.')'])));
                $l = $line($i->used_on->format('Y/m/d'), $i->category?->account_name ?? '', '', $r->department?->name ?? '', $i->category?->tax_label ?? '対象外', (int) $i->amount, $i->taxAmount(),
                    $credit, $r->user?->name ?? '', $creditTax, $memo, $i->invoice_no ?? '');
                $lines[] = $l;
                $total += $i->amount;
            }
            if (($a = $r->advance()) > 0) {
                $lines[] = $line($r->checked_at->format('Y/m/d'), $credit, $r->user?->name ?? '', $r->department?->name ?? '', $creditTax, $a, 0,
                    $adv, $r->user?->name ?? '', '対象外', '仮払いの精算 '.$r->trip?->no.' 差額'.number_format($r->balance()).'円 ('.$r->user?->name.' '.$r->no.')');
            }
        }
        $csv = '';
        foreach ($lines as $l) {
            $csv .= implode(',', array_map(fn ($v) => is_int($v) ? (string) $v : '"'.str_replace('"', '""', (string) $v).'"', $l))."\r\n";
        }
        if ($lines) {
            DB::transaction(function () use ($reports, $trips) {
                foreach ($reports as $r) {
                    $r->forceFill(['journal_exported_at' => now()])->saveQuietly();
                    $r->addEvent('note', '仕訳の CSV に出した', auth()->user());
                }
                foreach ($trips as $t) {
                    $t->forceFill(['advance_exported_at' => now()])->saveQuietly();
                    $t->addEvent('note', '仮払いの仕訳を CSV に出した', auth()->user());
                }
            });
        }
        return ['csv' => mb_convert_encoding($csv, 'SJIS-win', 'UTF-8'), 'rows' => count($lines), 'reports' => $reports->count(), 'advances' => $trips->count(), 'total' => $total,
            'filename' => 'kexpense_journal_'.str_replace('-', '', $from).'_'.str_replace('-', '', $to).'.csv'];
    }
}
