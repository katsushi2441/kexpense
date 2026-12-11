# Kurage 経費精算（kexpense）

旅費交通費や立て替えた経費を、社員が申請し、上司が承認し、経理が確認して支払うまでを進める経費精算システムです。
Laravel 13 ＋ Filament 5（どちらも MIT）で作り、PHP 8.3 と SQLite のレンタルサーバーで動きます（Kurage BI Base・Kurage Order Desk と同じ作り）。

- デモ: https://proto.exbridge.jp/kexpense/ （架空の会社のデータ・1時間ごとに元に戻る）
- 販売ページ（Kurage App Store）: https://kappstore.exbridge.jp/app.php?id=451bb918b086a41f
- 作り始め: 2026-12-10（名前はユーザーが kexpense／Kurage 経費精算 に決定）

## できること

- **申請**: 1つの申請に明細をいくつでも。使った日・費目・金額（税込）・支払先・内容・登録番号・領収書（写真か PDF）。交通費は出発・到着・往復。スマホの幅で入れられる
- **領収書の読み取り**: 領収書の写真か PDF を付けると、OSS の OCR（Kurage OCR Work の PaddleOCR。生成AIは使わない）が文字を読み、使った日・金額・支払先・登録番号を空いている欄に入れる。拾い方は規則（`app/public/js/kexpense-ocr.js`）。読み違いがあるので人が確かめる前提
- **流れ**: 下書き → 申請中（承認待ち）→ 承認済み（経理の確認待ち）→ 経理確認済み（支払い待ち）→ 支払い済み。承認する人と経理は理由を書いて差し戻せる。申請した人は承認前なら取り下げられる
- **立場**: 申請者・承認者・経理・管理者。承認するのは部署の責任者（決めていなければ承認者のだれか）。自分の申請は自分で承認できない
- **記録**: 申請・承認・差し戻し・確認・支払いを、時刻と名前つきで残す（消せない）
- **領収書**: 公開フォルダの外に置き、申請を見られる人だけが開ける。付けたときの sha256 を持ち、あとから差し替わっていないかを確かめられる
- **仕訳の CSV**: 経理が確認した明細を、費目ごとの勘定科目・税区分で弥生会計の仕訳日記帳の形（Shift_JIS・25列）にする。借方＝費目の科目、貸方＝未払金（補助科目は申請した人）。出した申請に印を付け、二重に出さない
- **設定**: 費目（勘定科目・税区分・税率・領収書が要るか）・部署（責任者）・社員（立場）
- **AI の入口（MCP・2026-12-11）**: AI（Claude Code など）が、申請・明細・記録・いま誰待ちか・集計を読み、申請を点検し（申請の前に足りないもの・同じ日と金額の明細が別の申請にも無いか・領収書の差し替え）、申請の記録に「AIのメモ」を残し、本人の申請の下書きを作れる。**承認・差し戻し・経理の確認・支払い・仕訳の CSV の道具は無い**（人が画面で行う）。AI の下書きは本人が中身を確かめ、領収書を付けて申請する。呼ばれた道具は断られたものも含めて「AIの操作記録」（経理と管理者だけが見られる）に残る。入口は SSH（`php artisan kexpense:mcp-call`）と HTTP（`POST /mcp`・合言葉 `KEXPENSE_MCP_TOKEN`）

## まだ無いもの（2026-12-10）

- 領収書からの費目の推定（読み取るのは日付・金額・支払先・登録番号まで）
- メールでの知らせ（承認待ち・差し戻し）
- 承認が2段以上の流れ、金額による承認者の切り替え、日当・仮払い
- 弥生会計のほかの会計ソフトの形（freee・マネーフォワード）
- 電子帳簿保存法のスキャナ保存の要件（解像度・入力期限・検索の要件など）は確かめていない。紙の領収書を捨てる運用にする前に、税理士に確かめる

## 領収書の読み取りのしくみ

画面 →（画像）→ このシステムの `/ocr` →（画像）→ Kurage OCR Work（`KEXPENSE_OCR_URL`）で PaddleOCR が読む →（文字）→ 画面の規則で日付・合計・支払先・登録番号を拾う。
PaddleOCR は Python で動くので、PHP のレンタルサーバーには置けない。社内のパソコンかサーバーで Kurage OCR Work（https://github.com/katsushi2441/kocrwork ・MIT）を動かし、その URL を `.env` に書く。書かなければ、読み取りの機能は画面に出ない（ほかは変わらず使える）。
読んだ文字はこのシステムに保存しない。

## コマンド

```sh
php artisan kexpense:make-admin admin@example.co.jp "山田 太郎"   # 最初の管理者を作る（パスワードは1回だけ表示）
php artisan kexpense:init-categories                              # よく使う費目を入れる（費目が無いときだけ）
php artisan kexpense:demo-seed [--fresh]                          # 架空の見本を入れる（--fresh は全部消して入れ直す。デモ専用）
```

## 置き方

[INSTALL.md](INSTALL.md)。当社の heteml には `bash deploy/deploy.sh`（本体 `~/kexpense_app`・入口は `KEXPENSE_WEB_DIR`）。
`.env`・データベース・領収書（`storage/app`）は送らない。

## 開発

手元の PHP は 8.1 なので、Docker で動かす（Filament は intl が要るので `deploy/dev.Dockerfile` のイメージを使う）。

```sh
docker build -t kexpense-dev -f deploy/dev.Dockerfile deploy
docker run --rm -u $(id -u):$(id -g) -v $PWD/app:/app -w /app kexpense-dev php artisan migrate
docker run -d --name kexpense-dev -u $(id -u):$(id -g) -p 127.0.0.1:18319:8000 -v $PWD/app:/app -w /app kexpense-dev php artisan serve --host=0.0.0.0 --port=8000
/usr/bin/python3 scripts/screens.py   http://127.0.0.1:18319 <デモのパスワード>   # 立場ごとに主な画面を撮る → outputs/screens/
/usr/bin/python3 scripts/flow_test.py http://127.0.0.1:18319 <デモのパスワード>   # 申請→承認→確認→支払い・差し戻し・領収書・仕訳CSV を画面操作で通す（14項目）
/usr/bin/python3 scripts/ocr_test.py  http://127.0.0.1:18319 <デモのパスワード>   # 見本の領収書（scripts/samples/）を付けて、欄に入る値を確かめる（.env に KEXPENSE_OCR_URL が要る）
```

## デモ

`bash deploy/deploy_demo.sh` で proto.exbridge.jp/kexpense/ に置く（本体 `~/kexpense_demo_app`）。
kdeck のゴール `kexpense-demo-reset`（`kurage_web/backend/kexpense_demo_reset_jobs.py`）が1時間ごとに見本へ戻す。
説明ページの画面と OGP は `scripts/demo_screens.py` で作る（`demo/img/`）。
