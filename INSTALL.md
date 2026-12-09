# Kurage 経費精算の置き方

## 要るもの

- PHP 8.3 以上（拡張: pdo_sqlite・mbstring・intl・fileinfo・openssl）
- Apache（.htaccess と mod_rewrite が使えること）。データベースは SQLite（ファイル1つ）
- SSH で入れること（最初の設定でコマンドを動かす）

## 置く

1. `app/` を、公開フォルダの**外**に置く（例: `~/kexpense_app`）。領収書とデータベースがこの中に入るので、ブラウザから直接見える場所に置かない
2. `app/public/` の中身を、公開フォルダの中の好きな場所に置く（例: `~/web/example.co.jp/kexpense/`）
3. 置いた `index.php` の中の `__DIR__.'/../` を、1 の場所を指すように直す（例: `__DIR__.'/../../../kexpense_app/`。3か所）
4. 部品を入れる（zip の配布物には入っている）: `composer install --no-dev --optimize-autoloader`、`php artisan filament:assets`

## 設定する

```sh
cd ~/kexpense_app
cp .env.example .env          # APP_URL を公開する URL に、SESSION_PATH をその道筋（例 /kexpense）に直す
php artisan key:generate
touch database/database.sqlite
php artisan migrate --force
php artisan kexpense:init-categories
php artisan kexpense:make-admin admin@example.co.jp "山田 太郎"
php artisan optimize
```

`.env` は 600 にする（`chmod 600 .env`）。

## 使い始める

1. 表示されたパスワードで `<公開する URL>/admin` に入り、右上の名前からパスワードを変える
2. 「設定」→「費目」で、勘定科目と税区分を自社の会計ソフトの名前に合わせる（はじめは弥生会計の書き方）
3. 「部署」を作り、「社員」を足して、立場（申請者・承認者・経理・管理者）と部署を決める。部署に責任者を決めると、その人に承認待ちが並ぶ
4. 仕訳の貸方の科目を変えるときは `.env` の `KEXPENSE_CREDIT_ACCOUNT`（はじめは 未払金）

## 領収書の読み取りを使う（任意）

領収書の写真から日付・金額・支払先・登録番号を入れる機能は、OSS の OCR（PaddleOCR）を動かす Kurage OCR Work とつないで使う。生成AIは使わない。

1. 社内のパソコンかサーバー（Python 3.10 以上・メモリ 4GB 以上が目安）で Kurage OCR Work を動かす: https://github.com/katsushi2441/kocrwork （README の「起動」のとおり。PaddleOCR だけ使うので、生成AIの設定は要らない）
2. このシステムを置いたサーバーから、その URL（例 `http://ocr.example.co.jp:18348`）に届くようにする
3. `.env` に `KEXPENSE_OCR_URL=http://ocr.example.co.jp:18348` を書き、`php artisan optimize`

書かなければ、読み取りの機能は画面に出ない。領収書の画像は、読み取りのあいだだけ Kurage OCR Work のサーバーに置かれる（2時間で消える）。

## 控えを取る

`database/database.sqlite` と `storage/app/private/receipts/`（領収書）の2つを、毎日ほかの場所に写す。

## 新しい版に替える

`app/` を上書きする（`.env`・`database/*.sqlite`・`storage/app` は残す）→ `php artisan migrate --force` → `php artisan optimize`。
