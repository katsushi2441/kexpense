<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 出張旅費（2026-12-23）。
 * - users に足す列: 役職（grade）。旅費規程の日当・宿泊の上限を、役職ごとに引き当てる
 * - travel_rates: 旅費規程（役職ごとの日当（1日あたり）と宿泊の上限（1泊あたり））。金額は会社が決める（既定の行は入れない）
 * - trips: 出張の申請（行き先・目的・日程・泊数・仮払いの希望額）。出張の前に承認を受ける。仮払いは経理が渡して日付を残す
 * - trip_events: 出張の申請の記録（状態の変更・仮払い・精算・メモ）
 * - reports に足す列: trip_id（どの出張の精算か。1つの出張に精算は1つ）
 * - expense_categories に足す列: trip_kind（per_diem 日当／lodging 宿泊。規程の計算と点検に使う）
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('grade')->nullable();                       // 役職（旅費規程の行の名前と合わせる）
        });
        Schema::create('travel_rates', function (Blueprint $t) {
            $t->id();
            $t->string('grade')->default('');                      // 役職。空はだれにでも当てはまる行（役職の行が無い人に使う）
            $t->unsignedInteger('per_diem')->default(0);           // 日当（1日あたり・円）。0 なら日当を出さない
            $t->unsignedInteger('lodging_limit')->default(0);      // 宿泊の上限（1泊あたり・円）。0 なら上限を見ない
            $t->string('note')->nullable();
            $t->integer('sort')->default(0);
            $t->timestamps();
        });
        Schema::create('trips', function (Blueprint $t) {
            $t->id();
            $t->string('no')->unique();                            // 出張番号（TR-2026-0001）
            $t->foreignId('user_id')->constrained();
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->string('destination');                             // 行き先
            $t->string('purpose');                                 // 目的
            $t->date('depart_on');                                 // 出発する日
            $t->date('return_on');                                 // 帰る日
            $t->unsignedTinyInteger('nights')->default(0);         // 泊数
            $t->string('transport_plan')->nullable();              // 行き方（新幹線・飛行機・社用車 など）
            $t->unsignedInteger('estimate')->nullable();           // 見込みの費用（任意）
            $t->unsignedInteger('advance_amount')->default(0);     // 仮払いの希望額（0 は仮払いなし）
            $t->string('status', 16)->default('draft');            // draft / submitted / approved / rejected
            $t->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('submitted_at')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->string('reject_reason')->nullable();
            $t->date('advance_paid_on')->nullable();               // 仮払いを渡した日
            $t->foreignId('advance_paid_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('advance_exported_at')->nullable();      // 仮払いの仕訳を CSV に出した日時
            $t->text('memo')->nullable();
            $t->timestamps();
            $t->index(['status', 'user_id']);
        });
        Schema::create('trip_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $t->timestamp('at');
            $t->string('type', 16);                                // status / advance / settle / note
            $t->string('summary');
            $t->text('body')->nullable();
            $t->string('from_status', 16)->nullable();
            $t->string('to_status', 16)->nullable();
            $t->foreignId('by_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('by')->nullable();
            $t->index(['trip_id', 'at']);
        });
        Schema::table('reports', function (Blueprint $t) {
            $t->foreignId('trip_id')->nullable()->unique()->constrained()->nullOnDelete();
        });
        Schema::table('expense_categories', function (Blueprint $t) {
            $t->string('trip_kind', 16)->nullable();               // per_diem 日当 / lodging 宿泊
        });

        // すでに使っている会社には、日当と宿泊の費目を足す（費目を設定済みのときだけ。勘定科目・税区分は「費目」で会社に合わせて直す）
        if (DB::table('expense_categories')->exists()) {
            $max = (int) DB::table('expense_categories')->max('sort');
            foreach ([['PERDIEM', '出張の日当', 'per_diem', false], ['HOTEL', '出張の宿泊費', 'lodging', true]] as $n => [$code, $name, $kind, $rc]) {
                if (! DB::table('expense_categories')->where('code', $code)->exists()) {
                    DB::table('expense_categories')->insert(['code' => $code, 'name' => $name, 'account_name' => '旅費交通費', 'tax_label' => '課対仕入込10%', 'tax_rate' => 10,
                        'is_transport' => false, 'need_receipt' => $rc, 'trip_kind' => $kind, 'sort' => $max + ($n + 1) * 10, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('expense_categories', fn (Blueprint $t) => $t->dropColumn('trip_kind'));
        Schema::table('reports', fn (Blueprint $t) => $t->dropConstrainedForeignId('trip_id'));
        Schema::dropIfExists('trip_events');
        Schema::dropIfExists('trips');
        Schema::dropIfExists('travel_rates');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('grade'));
    }
};
