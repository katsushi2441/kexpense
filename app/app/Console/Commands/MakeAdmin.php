<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * 最初の管理者を作る（2026-12-10）。置いた直後は社員が1人もいないので、これで1人作ってから画面で社員を足す。
 *   php artisan kexpense:make-admin admin@example.co.jp "山田 太郎"
 * パスワードはその場で作って1回だけ表示する。同じメールの人がいれば、管理者にしてパスワードを作り直す。
 */
class MakeAdmin extends Command
{
    protected $signature = 'kexpense:make-admin {email} {name=管理者}';

    protected $description = '管理者を1人作る（パスワードは1回だけ表示）';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('メールアドレスの形になっていません。');
            return self::FAILURE;
        }
        $pw = Str::password(16, symbols: false);
        $u = User::firstOrNew(['email' => $email]);
        $u->fill(['name' => $u->exists ? $u->name : (string) $this->argument('name'), 'role' => 'admin', 'active' => true]);
        $u->password = Hash::make($pw);
        $u->save();
        $this->info("管理者: {$email}");
        $this->line("パスワード: {$pw}");
        $this->line('入ったら、右上の名前から変えてください。');
        return self::SUCCESS;
    }
}
