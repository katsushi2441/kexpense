<?php

namespace App\Console\Commands;

use App\Models\Department;
use App\Models\ExpenseCategory;
use App\Models\Report;
use App\Models\ReportEvent;
use App\Models\ReportItem;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * 見本のデータを作る（2026-12-10）。架空の会社「くらげ商事」の部署・社員・費目・経費の申請を入れる。
 * 人・支払先・金額・登録番号はすべて作りもの（メールは example.com）。領収書は「見本」と書いた1枚の画像を使う。
 * 日付は「動かした日」から数えるので、いつ作り直しても同じ形になる。
 *   php artisan kexpense:demo-seed          … 申請が1件も無いときだけ見本を入れる
 *   php artisan kexpense:demo-seed --fresh  … 申請・記録・AIの操作記録・社員・部署・費目・領収書を消してから入れ直す（デモの初期化）
 */
class DemoSeed extends Command
{
    protected $signature = 'kexpense:demo-seed {--fresh : 申請・記録・社員・部署・費目を消してから入れ直す}';

    protected $description = '架空の会社「くらげ商事」の部署・社員・費目・経費の申請の見本を入れる';

    public function handle(): int
    {
        if ($this->option('fresh')) {
            DB::transaction(function () {
                ReportEvent::query()->delete();
                \App\Models\McpLog::query()->delete();
                ReportItem::query()->delete();
                Report::query()->delete();
                Department::query()->update(['manager_id' => null]);
                User::query()->delete();
                Department::query()->delete();
                ExpenseCategory::query()->delete();
            });
            // 番号を1から振り直す（デモの説明や確認用スクリプトの URL が毎回同じになるように）
            if (DB::getDriverName() === 'sqlite') {
                DB::statement("delete from sqlite_sequence where name in ('reports','report_items','report_events','users','departments','expense_categories')");
            }
            Storage::disk('local')->deleteDirectory('receipts');
            DB::table('sessions')->delete();
        } elseif (Report::query()->exists()) {
            $this->error('申請がすでにあります。見本と混ざらないように止めました（消して入れ直すなら --fresh）。');
            return self::FAILURE;
        }
        if (! ExpenseCategory::query()->exists()) {
            InitCategories::insert();
        }
        $pw = Hash::make((string) (config('kexpense.demo_password') ?: Str::random(24)));
        $sales = Department::create(['code' => 'SALES', 'name' => '営業部']);
        $admin = Department::create(['code' => 'ADMIN', 'name' => '総務部']);
        $mail = config('kexpense.demo_users');
        $mk = fn ($name, $email, $role, $dep, $code) => User::create(['name' => $name, 'email' => $email, 'password' => $pw, 'role' => $role,
            'department_id' => $dep->id, 'employee_code' => $code, 'active' => true]);
        $sato = $mk('佐藤 健（営業）', $mail['applicant'], 'applicant', $sales, '1012');
        $suzuki = $mk('鈴木 部長（営業部）', $mail['approver'], 'approver', $sales, '1003');
        $kato = $mk('加藤 経理（総務部）', $mail['accountant'], 'accountant', $admin, '1005');
        $ito = $mk('伊藤 美咲（営業）', 'ito@example.com', 'applicant', $sales, '1018');
        $yama = $mk('山田 総務部長', 'yamada@example.com', 'approver', $admin, '1002');
        $sales->update(['manager_id' => $suzuki->id]);
        $admin->update(['manager_id' => $yama->id]);

        $c = ExpenseCategory::pluck('id', 'code');
        $base = Carbon::now();   // 日時はすべて「いま」から数える（途中で now() を過去にするので、先に取っておく）
        $d = fn (int $ago) => $base->copy()->subDays($ago)->toDateString();
        // [だれ, 件名, どこまで進めるか, 何日前に申請, 明細[[何日前, 費目, 金額, 支払先, 内容, 出発, 到着, 往復, 登録番号]], 差し戻しの理由]
        $rows = [
            [$sato, '今月の営業交通費（途中）', 'draft', 0, [[1, 'TRAIN', 1340, 'JR東海', '豊橋の◯◯製作所 打ち合わせ', '名古屋', '豊橋', false, null], [1, 'MEET', 1980, '喫茶 見本亭', '◯◯製作所 2名と打ち合わせ', null, null, false, 'T1234567890123']], null],
            [$sato, '先週の出張（大阪・1泊）', 'submitted', 1, [[5, 'TRIP', 13240, 'JR東海', '大阪の展示会 往復の新幹線', null, null, false, 'T3180001031569'], [5, 'TRIP', 9800, 'ビジネスホテル見本', '展示会 前泊', null, null, false, 'T2345678901234'], [4, 'TAXI', 2300, '見本タクシー', '会場から取引先まで', '見本会館', '◯◯商事', false, 'T3456789012345']], null],
            [$ito, '11月分 交通費・消耗品', 'submitted', 2, [[12, 'TRAIN', 940, '名古屋市交通局', '客先まわり', '栄', '藤が丘', true, null], [10, 'SUP', 3278, '見本文具店', 'カタログ用のファイル 20冊', null, null, false, 'T4567890123456'], [9, 'CAR', 1200, '見本パーキング', '納品の駐車場', null, null, false, 'T5678901234567']], null],
            [$sato, '11月後半の交通費', 'approved', 6, [[18, 'TRAIN', 2680, 'JR東海', '岐阜の◯◯工業 訪問', '名古屋', '岐阜', true, null], [16, 'TRAIN', 580, '名古屋市交通局', '見本商工会の説明会', '名古屋', '金山', true, null]], null],
            [$ito, '展示会の備品', 'checked', 9, [[20, 'SUP', 8580, '見本ホームセンター', '展示会ブースの備品', null, null, false, 'T6789012345678'], [20, 'COMM', 1650, '見本運輸', '展示会へ荷物を送る', null, null, false, 'T7890123456789']], null],
            [$sato, '10月分 交通費・会議費', 'paid', 30, [[45, 'TRAIN', 3360, 'JR東海', '浜松の◯◯電機 訪問', '名古屋', '浜松', false, null], [44, 'MEET', 2640, 'カフェ見本', '◯◯電機 3名と打ち合わせ', null, null, false, 'T8901234567890'], [40, 'BOOK', 2970, '見本書店', '業界の年鑑', null, null, false, 'T9012345678901']], null],
            [$ito, 'お客様との会食', 'rejected', 3, [[8, 'ENT', 24200, '料理 見本', '◯◯商事 3名と会食', null, null, false, 'T1122334455667']], '参加した方のお名前と人数をメモに書いてください。'],
            [$yama, '総務の備品・印紙', 'submitted', 1, [[3, 'TAX', 2000, '見本郵便局', '契約書の印紙', null, null, false, null], [3, 'FOOD', 2160, '見本スーパー', '来客用のお茶', null, null, false, 'T2233445566778']], null],
        ];
        foreach ($rows as [$who, $title, $goal, $ago, $items, $reason]) {
            $this->travelTo($base->copy()->subDays($ago + 1));
            $r = Report::create(['user_id' => $who->id, 'department_id' => $who->department_id, 'title' => $title, 'status' => 'draft']);
            $r->addEvent('note', '下書きを作った', $who);
            foreach ($items as $n => [$used, $cat, $amount, $payee, $desc, $from, $to, $round, $inv]) {
                $need = ExpenseCategory::find($c[$cat])->need_receipt;
                $path = null;
                if ($need && ! ($goal === 'draft' && $n === 1)) {   // 下書きの2行目は、領収書がまだ無い形にする
                    $path = 'receipts/demo-'.Str::lower(Str::random(20)).'.jpg';
                    Storage::disk('local')->put($path, file_get_contents(resource_path('demo/receipt-sample.jpg')));
                }
                $r->items()->create(['used_on' => Carbon::parse($d($used)), 'category_id' => $c[$cat], 'amount' => $amount, 'payee' => $payee, 'description' => $desc,
                    'from_place' => $from, 'to_place' => $to, 'round_trip' => $round, 'invoice_no' => $inv, 'receipt_path' => $path, 'receipt_name' => $path ? '領収書.jpg' : null, 'sort' => $n]);
            }
            $r->refresh();
            if ($goal !== 'draft') {
                $this->travelTo($base->copy()->subDays($ago));
                $r->submit($who);
                $approver = $r->approver ?? ($who->id === $suzuki->id ? $yama : $suzuki);
                if ($goal === 'rejected') {
                    $this->travelTo($base->copy()->subDays(max($ago - 1, 0)));
                    $r->reject($approver, $reason);
                }
                if (in_array($goal, ['approved', 'checked', 'paid'], true)) {
                    $this->travelTo($base->copy()->subDays(max($ago - 1, 0)));
                    $r->approve($approver);
                }
                if (in_array($goal, ['checked', 'paid'], true)) {
                    $this->travelTo($base->copy()->subDays(max($ago - 2, 0)));
                    $r->check($kato);
                }
                if ($goal === 'paid') {
                    $this->travelTo($base->copy()->subDays(max($ago - 5, 0)));
                    $r->pay($kato, now()->toDateString());
                }
            }
            Carbon::setTestNow();
        }
        $this->line(json_encode(['reports' => Report::count(), 'items' => ReportItem::count(), 'events' => ReportEvent::count(), 'users' => User::count(),
            'categories' => ExpenseCategory::count(), 'by_status' => Report::selectRaw('status, count(*) n')->groupBy('status')->pluck('n', 'status')], JSON_UNESCAPED_UNICODE));
        return self::SUCCESS;
    }

    /** 見本の日時を過去にする（now() をその日時にする） */
    private function travelTo(Carbon $t): void
    {
        Carbon::setTestNow($t);
    }
}
