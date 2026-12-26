<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 費目（勘定科目・税区分・領収書が要るか・交通費か・出張の日当／宿泊か） */
class ExpenseCategory extends Model
{
    public const TRIP_KINDS = ['per_diem' => '出張の日当', 'lodging' => '出張の宿泊'];

    /** 選べる消費税率（画面の選択肢） */
    public const TAX_RATES = [10 => '10%', 8 => '8%（軽減）', 1 => '1%（飲食料品・2027年4月1日〜2029年3月31日）', 0 => 'かからない'];

    /** 飲食料品の税率が 1% の期間（使った日で見る） */
    public const RATE1_FROM = '2027-04-01';

    public const RATE1_TO = '2029-03-31';

    /** 会計ソフトの税区分の名前がまだ決まっていない費目に入れておく値。このままでは仕訳の CSV に出せない */
    public const TAX_LABEL_UNSET = '（会計ソフトの1%の税区分の名前を入れる）';

    protected $guarded = [];

    public function items(): HasMany { return $this->hasMany(ReportItem::class, 'category_id'); }

    /** 申請済みの明細があるか。税額は費目の税率から計算するので、あれば税率を変えない（過去の仕訳の税額が変わる） */
    public function rateLocked(): bool
    {
        return $this->exists && $this->items()->whereHas('report', fn ($q) => $q->whereIn('status', ['submitted', 'approved', 'checked', 'paid']))->exists();
    }

    protected function casts(): array
    {
        return ['is_transport' => 'boolean', 'need_receipt' => 'boolean', 'active' => 'boolean'];
    }
}
