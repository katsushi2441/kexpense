<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/** 申請の明細。金額は税込。領収書は公開フォルダの外（storage/app/private/receipts）に置き、保存したときの sha256 を残す */
class ReportItem extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['used_on' => 'date', 'round_trip' => 'boolean'];
    }

    protected static function booted(): void
    {
        // 領収書のファイルが変わったら、中身の sha256 を取り直す（あとで差し替えが無いかを確かめられるように）
        static::saving(function (ReportItem $i) {
            if ($i->isDirty('receipt_path')) {
                $i->receipt_hash = ($i->receipt_path && Storage::disk('local')->exists($i->receipt_path))
                    ? hash('sha256', Storage::disk('local')->get($i->receipt_path)) : null;
            }
        });
        static::saved(fn (ReportItem $i) => $i->report?->recalc());
        static::deleted(fn (ReportItem $i) => $i->report?->recalc());
    }

    public function report(): BelongsTo { return $this->belongsTo(Report::class); }

    public function category(): BelongsTo { return $this->belongsTo(ExpenseCategory::class, 'category_id'); }

    /** 税込の金額から、消費税の額を出す（切り捨て） */
    public function taxAmount(): int
    {
        $r = (int) ($this->category?->tax_rate ?? 0);
        return $r > 0 ? (int) floor($this->amount * $r / (100 + $r)) : 0;
    }

    /** 保存したあとで、領収書のファイルが変わっていないか */
    public function receiptIntact(): ?bool
    {
        if (! $this->receipt_path || ! $this->receipt_hash) {
            return null;
        }
        $d = Storage::disk('local');
        return $d->exists($this->receipt_path) && hash('sha256', $d->get($this->receipt_path)) === $this->receipt_hash;
    }
}
