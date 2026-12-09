<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kurage 経費精算の表（2026-12-10）。
 * - departments: 部署（承認する人を1人持つ）
 * - users に足す列: 役割・部署・社員番号・使えるか
 * - expense_categories: 費目（勘定科目・税区分・領収書が要るか・交通費か）
 * - reports: 経費の申請（状態 status を持つ。動かせるのは決まった経路だけ）
 * - report_items: 申請の明細（使った日・費目・金額（税込）・支払先・内容・領収書）
 * - report_events: 申請の記録（状態の変更・メモ）。状態を変えると必ず1行残る
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('name');
            $t->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();   // 承認する人
            $t->timestamps();
        });
        Schema::table('users', function (Blueprint $t) {
            $t->string('role', 16)->default('applicant');        // applicant 申請者 / approver 承認者 / accountant 経理 / admin 管理者
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->string('employee_code')->nullable();
            $t->boolean('active')->default(true);
        });
        Schema::create('expense_categories', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('name');                                   // 費目（旅費交通費・会議費 など）
            $t->string('account_name');                           // 仕訳の借方の勘定科目
            $t->string('tax_label')->default('課対仕入込10%');     // 会計ソフトの税区分の名前
            $t->unsignedTinyInteger('tax_rate')->default(10);     // 10 / 8 / 0
            $t->boolean('is_transport')->default(false);          // 交通費（区間を入れる）
            $t->boolean('need_receipt')->default(true);           // 領収書が要る
            $t->integer('sort')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });
        Schema::create('reports', function (Blueprint $t) {
            $t->id();
            $t->string('no')->unique();                           // 申請番号（EX-2026-0001）
            $t->foreignId('user_id')->constrained();              // 申請した人
            $t->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title');
            $t->string('status', 16)->default('draft');           // draft / submitted / approved / checked / paid / rejected
            $t->integer('total')->default(0);                     // 明細の合計（税込）
            $t->foreignId('approver_id')->nullable()->constrained('users')->nullOnDelete();   // 承認する人（申請したときに決まる）
            $t->timestamp('submitted_at')->nullable();
            $t->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('approved_at')->nullable();
            $t->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('checked_at')->nullable();
            $t->date('paid_on')->nullable();                      // 支払った日
            $t->timestamp('journal_exported_at')->nullable();     // 仕訳の CSV に出した日時
            $t->string('reject_reason')->nullable();
            $t->text('memo')->nullable();
            $t->timestamps();
            $t->index(['status', 'user_id']);
        });
        Schema::create('report_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('report_id')->constrained()->cascadeOnDelete();
            $t->date('used_on');
            $t->foreignId('category_id')->constrained('expense_categories');
            $t->integer('amount');                                // 税込
            $t->string('payee')->nullable();                      // 支払先
            $t->string('invoice_no', 14)->nullable();             // 適格請求書の登録番号（T＋13桁）
            $t->string('description')->nullable();                // 内容・目的
            $t->string('from_place')->nullable();                 // 交通費: 出発
            $t->string('to_place')->nullable();                   // 交通費: 到着
            $t->boolean('round_trip')->default(false);            // 交通費: 往復
            $t->string('receipt_path')->nullable();               // 領収書（公開フォルダの外）
            $t->string('receipt_name')->nullable();
            $t->string('receipt_hash', 64)->nullable();           // 保存したときの sha256
            $t->integer('sort')->default(0);
            $t->timestamps();
        });
        Schema::create('report_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('report_id')->constrained()->cascadeOnDelete();
            $t->timestamp('at');
            $t->string('type', 16);                               // status 状態の変更 / note メモ
            $t->string('summary');
            $t->text('body')->nullable();
            $t->string('from_status', 16)->nullable();
            $t->string('to_status', 16)->nullable();
            $t->foreignId('by_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('by')->nullable();
            $t->index(['report_id', 'at']);
        });
    }

    public function down(): void
    {
        foreach (['report_events', 'report_items', 'reports', 'expense_categories'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('users', function (Blueprint $t) {
            $t->dropConstrainedForeignId('department_id');
            $t->dropColumn(['role', 'employee_code', 'active']);
        });
        Schema::dropIfExists('departments');
    }
};
