<?php

namespace App\Services;

use App\Models\Report;
use Illuminate\Support\Facades\DB;

/**
 * 仕訳の CSV（弥生会計の「仕訳日記帳」に取り込める形・25項目・Shift_JIS）を作る（2026-12-10）。
 * 経理が確認した申請（経理確認済み・支払い済み）の明細1行につき仕訳1行。
 *   借方: 費目の勘定科目（税区分は費目の設定・金額は税込）／貸方: 未払金（補助科目に申請した人の名前）
 * 日付は使った日。出した申請には、出した日時の印が付く（同じ申請を二度取り込まないため）。
 */
class JournalExport
{
    public static function build(string $from, string $to, bool $onlyNew): array
    {
        $q = Report::whereIn('status', ['checked', 'paid'])
            ->whereDate('checked_at', '>=', $from)->whereDate('checked_at', '<=', $to)->with(['items.category', 'user', 'department'])->orderBy('id');
        if ($onlyNew) {
            $q->whereNull('journal_exported_at');
        }
        $reports = $q->get();
        $credit = (string) config('kexpense.credit_account');
        $creditTax = (string) config('kexpense.credit_tax_label');
        $lines = [];
        $total = 0;
        foreach ($reports as $r) {
            foreach ($r->items as $i) {
                $memo = trim(implode(' ', array_filter([$i->payee, $i->category?->is_transport && $i->from_place ? $i->from_place.'-'.$i->to_place.($i->round_trip ? '往復' : '') : null,
                    $i->description, '('.$r->user?->name.' '.$r->no.')'])));
                $lines[] = [
                    '2000', '', '', $i->used_on->format('Y/m/d'),
                    $i->category?->account_name ?? '', '', $r->department?->name ?? '', $i->category?->tax_label ?? '対象外', $i->amount, $i->taxAmount(),
                    $credit, $r->user?->name ?? '', '', $creditTax, $i->amount, 0,
                    mb_substr($memo, 0, 64), '', '', '0', '', $i->invoice_no ?? '', '0', '0', 'no',
                ];
                $total += $i->amount;
            }
        }
        $csv = '';
        foreach ($lines as $l) {
            $csv .= implode(',', array_map(fn ($v) => is_int($v) ? (string) $v : '"'.str_replace('"', '""', (string) $v).'"', $l))."\r\n";
        }
        if ($lines) {
            DB::transaction(function () use ($reports) {
                foreach ($reports as $r) {
                    $r->forceFill(['journal_exported_at' => now()])->saveQuietly();
                    $r->addEvent('note', '仕訳の CSV に出した', auth()->user());
                }
            });
        }
        return ['csv' => mb_convert_encoding($csv, 'SJIS-win', 'UTF-8'), 'rows' => count($lines), 'reports' => $reports->count(), 'total' => $total,
            'filename' => 'kexpense_journal_'.str_replace('-', '', $from).'_'.str_replace('-', '', $to).'.csv'];
    }
}
