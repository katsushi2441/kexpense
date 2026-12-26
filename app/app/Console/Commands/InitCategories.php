<?php

namespace App\Console\Commands;

use App\Models\ExpenseCategory;
use Illuminate\Console\Command;

/**
 * よく使う費目を入れる（2026-12-10）。費目が1つも無いときだけ入れる。入れたあとは、設定の「費目」で会社に合わせて直す。
 * 税区分の名前は弥生会計の書き方。別の会計ソフトなら、そのソフトの名前に直す。
 */
class InitCategories extends Command
{
    protected $signature = 'kexpense:init-categories';

    protected $description = 'よく使う費目（旅費交通費・会議費・消耗品費など）を入れる';

    /** [記号, 費目, 勘定科目, 税区分, 税率, 交通費か, 領収書が要るか, 出張の日当／宿泊] */
    public const BASICS = [
        ['TRAIN', '交通費（電車・バス）', '旅費交通費', '課対仕入込10%', 10, true, false],
        ['TAXI', '交通費（タクシー）', '旅費交通費', '課対仕入込10%', 10, true, true],
        ['CAR', '交通費（高速・駐車場・ガソリン）', '旅費交通費', '課対仕入込10%', 10, false, true],
        ['TRIP', '出張の交通（新幹線・航空券）', '旅費交通費', '課対仕入込10%', 10, false, true],
        ['HOTEL', '出張の宿泊費', '旅費交通費', '課対仕入込10%', 10, false, true, 'lodging'],
        ['PERDIEM', '出張の日当', '旅費交通費', '課対仕入込10%', 10, false, false, 'per_diem'],
        ['MEET', '会議費（打ち合わせの飲食）', '会議費', '課対仕入込10%', 10, false, true],
        ['ENT', '接待交際費', '接待交際費', '課対仕入込10%', 10, false, true],
        ['SUP', '消耗品費', '消耗品費', '課対仕入込10%', 10, false, true],
        ['BOOK', '新聞図書費', '新聞図書費', '課対仕入込10%', 10, false, true],
        ['COMM', '通信費（切手・宅配便）', '通信費', '課対仕入込10%', 10, false, true],
        ['FOOD', '福利厚生費（お茶・飲食料品 8%・2027年3月まで）', '福利厚生費', '課対仕入込軽減8%', 8, false, true],
        ['FOOD1', '福利厚生費（お茶・飲食料品 1%・2027年4月から）', '福利厚生費', ExpenseCategory::TAX_LABEL_UNSET, 1, false, true],
        ['FEE', '支払手数料', '支払手数料', '課対仕入込10%', 10, false, true],
        ['TAX', '租税公課（印紙・証明書）', '租税公課', '対象外', 0, false, true],
        ['ETC', 'その他', '雑費', '課対仕入込10%', 10, false, true],
    ];

    public static function insert(): int
    {
        foreach (self::BASICS as $n => $b) {
            [$code, $name, $acc, $tax, $rate, $tr, $rc] = $b;
            ExpenseCategory::create(['code' => $code, 'name' => $name, 'account_name' => $acc, 'tax_label' => $tax, 'tax_rate' => $rate,
                'is_transport' => $tr, 'need_receipt' => $rc, 'trip_kind' => $b[7] ?? null, 'sort' => ($n + 1) * 10, 'active' => true]);
        }
        return count(self::BASICS);
    }

    public function handle(): int
    {
        if (ExpenseCategory::query()->exists()) {
            $this->error('費目がすでにあります。混ざらないように止めました。');
            return self::FAILURE;
        }
        $this->info(self::insert().' 個の費目を入れました。設定の「費目」で会社に合わせて直してください。');
        return self::SUCCESS;
    }
}
