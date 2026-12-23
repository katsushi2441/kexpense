@php
    $url = 'https://proto.exbridge.jp/kexpense/';
    $title = '経費精算システムをオンプレミスで｜Kurage 経費精算 デモ（申請・承認・経理の確認・仕訳CSV）';
    $desc = '旅費交通費や立て替えた経費を、スマホで申請して、上司が承認し、経理が確認して支払うまでを1つの画面で進める経費精算システムです。出張は事前の申請と仮払い、旅費規程の日当・宿泊の上限、仮払いとの差額まで扱います。領収書の写真を明細に付け、費目ごとの勘定科目と税区分で、弥生会計に取り込める仕訳のCSVを出します。PHPとSQLiteのレンタルサーバーで動き、データは自社のサーバーに置けます。架空の会社のデータで実物を触れるデモです。';
    $share = "【Kurage 経費精算】旅費交通費や立て替えた経費を、スマホで申請→上司が承認→経理が確認→支払いまで進める経費精算システムです。領収書の写真を付け、会計ソフトに取り込める仕訳のCSVを出します。PHPのレンタルサーバーで動きます。\n".$url;
    $store = config('kexpense.store_url', 'https://kappstore.exbridge.jp/');
    $users = config('kexpense.demo_users');
@endphp
<!doctype html>
<html lang="ja">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $title }}</title>
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="description" content="{{ $desc }}">
<link rel="canonical" href="{{ $url }}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Kurage 経費精算">
<meta property="og:title" content="{{ $title }}">
<meta property="og:description" content="{{ $desc }}">
<meta property="og:url" content="{{ $url }}">
<meta property="og:image" content="{{ $url }}demo-img/og.png">
<meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image">
<link rel="icon" href="https://exbridge.jp/images/logo-mark-128.png">
<script type="application/ld+json">{!! json_encode(['@context' => 'https://schema.org', '@type' => 'SoftwareApplication', 'name' => 'Kurage 経費精算', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'PHP が動くサーバー', 'description' => $desc, 'url' => $url, 'image' => $url.'demo-img/og.png', 'inLanguage' => 'ja', 'publisher' => ['@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
<script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script>
<style>
:root{--ink:#1f2937;--sub:#4b5563;--line:#e5e7eb;--acc:#d97706;--teal:#0f766e;--bg:#fafaf9}
*{box-sizing:border-box}
body{margin:0;background:var(--bg);color:var(--ink);font-family:-apple-system,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.8}
a{color:var(--teal)}
header.top{background:#fff;border-bottom:1px solid var(--line)}
.wrap{max-width:1040px;margin:0 auto;padding:0 16px}
header.top .wrap{display:flex;align-items:center;gap:10px;height:58px}
header.top img{width:32px;height:32px}
header.top a.brand{font-weight:700;color:var(--ink);text-decoration:none;font-size:17px}
header.top .by{margin-left:auto;font-size:12.5px;color:var(--sub)}
.hero{background:#fff;border-bottom:1px solid var(--line)}
.hero .wrap{display:grid;grid-template-columns:1fr 200px;gap:24px;align-items:center;padding:34px 16px 30px}
.hero h1{font-size:clamp(23px,4vw,34px);line-height:1.35;margin:0 0 12px}
.hero p{margin:0;color:var(--sub);font-size:15.5px}
.hero img.mascot{width:100%;max-width:200px;height:auto;object-fit:contain}
.share{display:flex;flex-wrap:wrap;gap:8px;padding:12px 0}
.share a,.share button{font:inherit;font-size:13px;border:1px solid var(--line);background:#fff;border-radius:999px;padding:5px 14px;color:var(--ink);text-decoration:none;cursor:pointer}
.login{background:#fff;border:2px solid var(--acc);border-radius:12px;padding:18px 20px;margin:8px 0 26px;display:grid;grid-template-columns:1fr auto;gap:16px;align-items:center}
.login h2{margin:0 0 4px;font-size:18px}
.login dl{display:grid;grid-template-columns:auto 1fr;gap:2px 12px;margin:8px 0 0;font-size:14.5px}
.login dt{color:var(--sub)} .login dd{margin:0;font-family:ui-monospace,Menlo,monospace;word-break:break-all}
.btn{display:inline-block;background:var(--acc);color:#fff;font-weight:700;border-radius:8px;padding:12px 22px;text-decoration:none;white-space:nowrap}
section.s{margin:0 0 34px}
section.s h2{font-size:21px;margin:0 0 12px;padding-left:10px;border-left:5px solid var(--acc);line-height:1.4}
.shot{background:#fff;border:1px solid var(--line);border-radius:10px;padding:8px;margin:12px 0}
.shot img{width:100%;height:auto;display:block;border-radius:6px}
.shot figcaption{font-size:13px;color:var(--sub);padding:6px 4px 0}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(300px,100%),1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:10px;padding:14px 16px}
.card h3{margin:0 0 6px;font-size:16px}
.card p{margin:0;font-size:14.5px;color:var(--sub)}
.flow{display:flex;flex-wrap:wrap;gap:6px;margin:6px 0 4px;padding:0;list-style:none}
.flow li{background:#fff;border:1px solid var(--line);border-radius:8px;padding:4px 10px;font-size:13.5px}
.flow li b{font-weight:600;color:var(--teal)}
ol.steps{padding-left:1.3em;margin:0} ol.steps li{margin:0 0 6px}
.note{font-size:13.5px;color:var(--sub)}
footer{border-top:1px solid var(--line);background:#fff;font-size:13px;color:var(--sub);padding:18px 0;margin-top:20px}
@media (max-width:720px){header.top .by{display:none}header.top a.brand{white-space:nowrap}.hero .wrap{grid-template-columns:1fr}.hero img.mascot{max-width:120px}.login{grid-template-columns:1fr}}
</style>
</head>
<body>
<header class="top"><div class="wrap">
  <img src="https://exbridge.jp/images/logo-mark-128.png" alt="エクスブリッジ" width="32" height="32">
  <a class="brand" href="{{ $url }}">Kurage 経費精算</a>
  <span class="by">株式会社エクスブリッジ（名古屋）</span>
</div></header>

<div class="hero"><div class="wrap">
  <div>
    <h1>経費精算システムをオンプレミスで。申請から承認、経理の確認、仕訳まで</h1>
    <p>Kurage 経費精算は、旅費交通費や立て替えた経費を社員がスマホで申請し、上司が承認し、経理が確認して支払うまでを進める経費精算システムです。領収書の写真を明細に付け、会計ソフトに取り込める仕訳の CSV を出します。PHP と SQLite のレンタルサーバーで動き、データは自社のサーバーに置けます。</p>
  </div>
  <img class="mascot" src="https://kurage.exbridge.jp/images/kurage_mascot_simple_v2.png" alt="Kurage のマスコット" width="200" height="200">
</div></div>

<main class="wrap">
  <div class="share">
    <a href="https://x.com/intent/post?text={{ rawurlencode($share) }}" target="_blank" rel="noopener">Xで共有</a>
    <button type="button" data-copy="{{ $share }}" onclick="navigator.clipboard.writeText(this.dataset.copy).then(()=>{this.textContent='コピーしました'})">紹介文とURLをコピー</button>
  </div>

  <div class="login">
    <div>
      <h2>デモを触る</h2>
      <div class="note">架空の会社「くらげ商事」の経費の申請が入っています。人・支払先・金額・登録番号はすべて作りものです。中身は1時間ごとに元に戻ります。3つの立場で入れます。</div>
      <dl>
        <dt>申請する人</dt><dd>{{ $users['applicant'] }}</dd>
        <dt>承認する人</dt><dd>{{ $users['approver'] }}</dd>
        <dt>経理</dt><dd>{{ $users['accountant'] }}</dd>
        <dt>パスワード</dt><dd>{{ config('kexpense.demo_password') }}</dd>
      </dl>
    </div>
    <a class="btn" href="{{ url('/admin') }}">デモを開く</a>
  </div>

  <section class="s">
    <h2>申請の流れ：いま、だれの番かが分かる</h2>
    <ul class="flow">
      <li>下書き <b>申請する人</b></li><li>申請中 <b>承認する人</b></li><li>承認済み <b>経理</b></li><li>経理確認済み <b>経理（支払い）</b></li><li>支払い済み</li>
    </ul>
    <p class="note">承認する人と経理は、理由を書いて差し戻せます。差し戻された申請は、直してもう一度申請できます。</p>
    <figure class="shot"><img src="demo-img/reports.png" alt="Kurage 経費精算の申請の一覧。経理の確認待ち・支払い待ちのタブに件数が出て、状態・件名・申請した人・合計・申請した日が並ぶ" width="1400" height="900"><figcaption>経理の画面。確認待ち・支払い待ちの件数がタブに出ます。承認する人には承認待ち、申請する人には自分の申請が並びます。</figcaption></figure>
  </section>

  <section class="s">
    <h2>できること</h2>
    <div class="grid">
      <div class="card"><h3>スマホで申請する</h3><p>使った日・費目・金額・支払先を入れ、領収書を写真で付けます。交通費は出発・到着・往復を入れます。1つの申請に明細をいくつでも足せます。</p></div>
      <div class="card"><h3>領収書を読み取って入れる</h3><p>領収書の写真を付けると、OSS の OCR（PaddleOCR）が文字を読み、使った日・金額・支払先・登録番号を空いている欄に入れます。生成AIは使いません。読み違いがあるので、入った値は領収書と見比べて確かめます。</p></div>
      <div class="card"><h3>出張を申請して、仮払いを受け取る</h3><p>行き先・目的・日程・泊数と仮払いの希望額を、出張の前に申請して承認を受けます。承認されたら、経理が仮払いを渡して、渡した日を残します。</p></div>
      <div class="card"><h3>旅費規程で日当を入れ、宿泊の上限を知らせる</h3><p>役職ごとの日当と宿泊の上限を、会社の旅費規程のとおりに設定します。帰ってから「出張を精算する」を押すと、日数 × 日当が入った精算の下書きができ、宿泊が上限を超えていれば、申請する人と承認する人に知らせます。</p></div>
      <div class="card"><h3>仮払いとの差額で締める</h3><p>精算の合計と仮払いの差額を出し、追加で払うか、返金を受けるかで締めます。仕訳の CSV には、仮払いを渡したときと、精算で仮払金を消す行も出ます。</p></div>
      <div class="card"><h3>上司が承認する・差し戻す</h3><p>部署の責任者に承認待ちが並びます。明細と領収書を見て、承認するか、理由を書いて差し戻します。自分の申請を自分で承認することはできません。</p></div>
      <div class="card"><h3>経理が確認して支払う</h3><p>承認された申請を経理が確かめ、支払った日を入れて締めます。申請中のものは申請した人も直せないので、確かめた中身があとから変わりません。</p></div>
      <div class="card"><h3>仕訳の CSV を出す</h3><p>費目ごとに決めた勘定科目と税区分で、明細を仕訳にします。弥生会計に取り込める形の CSV で、同じ申請を二重に出さないよう、出したものに印を付けます。</p></div>
      <div class="card"><h3>だれが・いつ・何をしたかが残る</h3><p>申請・承認・差し戻し・経理の確認・支払いを、時刻と名前つきで残します。領収書は申請した人・承認する人・経理だけが開け、付けたあとに差し替えられていないかを確かめる印を持ちます。</p></div>
      <div class="card"><h3>レンタルサーバーで動く</h3><p>Laravel と Filament（どちらも MIT ライセンス）で作っています。PHP 8.3 と SQLite が使えれば動き、申請のデータも領収書も自社のサーバーに置けます。</p></div>
    </div>
    <figure class="shot"><img src="demo-img/report.png" alt="申請の画面。状態・申請番号・申請した人・部署・合計・承認する人と、使った日・費目・内容・金額・領収書の明細、その下にだれがいつ何をしたかの記録" width="1400" height="1100"><figcaption>申請の画面。上のボタンで承認・差し戻しを進めます。明細の「開く」で領収書を確かめられます。</figcaption></figure>
  </section>

  <section class="s">
    <h2>デモで試せること</h2>
    <ol class="steps">
      <li>「申請する人」で入り、「経費を申請する」で領収書の写真を付ける（日付・金額が入る）。費目を選んで保存し、「申請する」を押す</li>
      <li>「承認する人」で入り、承認待ちの申請を開いて「承認する」か「差し戻す」を押す</li>
      <li>「経理」で入り、確認待ちの申請を開いて「経理の確認を済ませる」「支払い済みにする」を押す</li>
      <li>経理の一覧で「仕訳の CSV を出す」を押し、会計ソフトに取り込む形を確かめる</li>
      <li>「出張の申請」で、承認待ち・仮払い待ちの出張と、返金で締めた福岡の出張・宿泊が上限を超えた仙台の出張の精算を見る</li>
    </ol>
    <p class="note">デモでは、社員と部署は見るだけです。費目・勘定科目・税区分は「設定」の「費目」で、日当と宿泊の上限は「旅費規程」で変えられます（見本の規程の額は架空です）。</p>
  </section>

  <section class="s">
    <h2>関連するページ</h2>
    <ul>
      <li><a href="{{ $store }}">Kurage 経費精算の販売ページ（Kurage App Store・ソースコード一式）</a></li>
      <li><a href="https://proto.exbridge.jp/korderdesk/#ref=kexpense-demo">Kurage Order Desk のデモ（見積から出荷まで、いま誰待ちかが分かる受発注システム）</a></li>
      <li><a href="https://proto.exbridge.jp/kbibase/#ref=kexpense-demo">Kurage BI Base のデモ（AIが集計して、確かめた数字だけを共有する BI）</a></li>
    </ul>
  </section>
</main>
<footer><div class="wrap">Kurage 経費精算 ・ 株式会社エクスブリッジ（名古屋） ・ <a href="https://exbridge.jp/#ref=kexpense-demo">exbridge.jp</a></div></footer>
</body>
</html>
