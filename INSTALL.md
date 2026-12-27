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
5. 出張旅費を使うなら、「設定」→「旅費規程」で、会社の旅費規程の日当（1日）と宿泊の上限（1泊）を役職ごとに入れ、「社員」の「役職」を同じ名前にする。仮払いの仕訳の科目は `.env` の `KEXPENSE_ADVANCE_ACCOUNT`（はじめは 仮払金）と `KEXPENSE_ADVANCE_PAY_ACCOUNT`（はじめは 普通預金）

すでに使っている Kurage 経費精算を新しくしたときは、`php artisan migrate --force` で出張の表ができ、費目に「出張の日当」「出張の宿泊費」が足されます（勘定科目・税区分は「費目」で会社に合わせて直す）。

## 飲食料品の消費税率 1%（2027年4月1日〜2029年3月31日）

- 新しく入れたときは、費目に「お茶・飲食料品」の 8% 用と 1% 用の2つが入ります。
- **すでに使っているとき**は、「設定」→「費目」で 1% 用の費目を1つ足します（消費税率で「1%」を選ぶ）。いまの 8% の費目は、税率を書き換えずに残し、名前に「8%・2027年3月まで」と足しておくと選び間違いが減ります。税額は費目の税率から計算するので、書き換えると過去の税額が変わります。申請済みの明細がある費目の税率は、画面で変えられないようにしてあります。
- **税区分の名前**は、お使いの会計ソフトの 1% の税区分の名前をそのまま入れます。はじめから入っている 1% の費目は、名前を入れるまで仕訳の CSV に出せません（違う名前で出すと、会計ソフトの取り込みで止まるため）。
- 税率は、申請した日ではなく使った日で決まります。使った日と費目の税率が合わないかもしれないときは、申請の明細に知らせが出ます（止めません。新聞の定期購読のように 8% のままのものもあります）。

## 領収書の読み取りを使う（任意）

領収書の写真から日付・金額・支払先・登録番号を入れる機能は、OSS の OCR（PaddleOCR）を動かす Kurage OCR Work とつないで使う。生成AIは使わない。

1. 社内のパソコンかサーバー（Python 3.10 以上・メモリ 4GB 以上が目安）で Kurage OCR Work を動かす: https://github.com/katsushi2441/kocrwork （README の「起動」のとおり。PaddleOCR だけ使うので、生成AIの設定は要らない）
2. このシステムを置いたサーバーから、その URL（例 `http://ocr.example.co.jp:18348`）に届くようにする
3. `.env` に `KEXPENSE_OCR_URL=http://ocr.example.co.jp:18348` を書き、`php artisan optimize`

4. Kurage OCR Work にログイン（`KOCR_USERS`）を付けているときは、そこに書いた名前と合言葉を `.env` の `KEXPENSE_OCR_USER`・`KEXPENSE_OCR_PASS` に書く（Basic 認証で送る）。書かないと、OCR Work が 401 を返して読み取れない
5. このシステムからの読み取りは、全員分がこのサーバー1か所から届く。OCR Work の読み取りの回数の上限（`KOCR_RATE_PER_HOUR`・既定は同じ接続元から1時間30回）に当たるので、社内の人数に合わせて大きくするか 0（上限なし）にする

書かなければ、読み取りの機能は画面に出ない。領収書の画像は Kurage OCR Work のサーバーに置かれ、24時間で消える（読み取りの処理の情報は2時間で消える）。

## AI からつなぐ（任意）

MCP に対応した AI（Claude Code など）から、申請を読み・点検し・メモを残し・本人の下書きを作れます。承認・差し戻し・経理の確認・支払いの道具はありません（人が画面で行います）。

- **SSH でつなぐ（勧める）**: AI を動かすパソコンから、このサーバーに SSH で入って `php artisan kexpense:mcp-call` を動かします。Claude Code なら、SSH で入れるようにしたうえで
  ```sh
  claude mcp add kexpense -s user -- ssh -p <ポート> <ユーザー>@<サーバー> "cd ~/kexpense_app && php artisan kexpense:mcp-call"
  ```
  パスワードで入るサーバーなら、配布物の `mcp/kexpense_mcp_ssh.php`（接続先とパスワードを同じフォルダの kexpense_mcp.env から読む中継）も使えます。
- **HTTP でつなぐ**: `.env` の `KEXPENSE_MCP_TOKEN` に長い合言葉を書き、`POST <公開する URL>/mcp` に `Authorization: Bearer <合言葉>` で JSON-RPC を送ります。空にしておけば HTTP の入口は閉じたままです。

AI が呼んだ道具は、断られたものも含めて「AIの操作記録」（経理と管理者だけが見られる）に残ります。

## 控えを取る

`database/database.sqlite` と `storage/app/private/receipts/`（領収書）の2つを、毎日ほかの場所に写す。

## 新しい版に替える

`app/` を上書きする（`.env`・`database/*.sqlite`・`storage/app` は残す）→ `php artisan migrate --force` → `php artisan optimize`。
