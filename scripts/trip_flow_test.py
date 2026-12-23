#!/usr/bin/env python3
"""出張の申請 → 承認 → 仮払い → 精算（日当は旅費規程で入る・宿泊の上限の知らせ）→ 承認 → 経理の確認 → 返金 → 仕訳 CSV を、
画面を操作して通す（確認用・2026-12-23）。見本データを入れ直した直後（kexpense:demo-seed --fresh）に動かす。
旅費規程の見本: 一般 = 日当 2,000円・宿泊の上限 9,000円（demo-seed が入れる架空の規程）。
  /usr/bin/python3 scripts/trip_flow_test.py <base_url> <デモのパスワード>"""
import datetime, os, re, sys
from playwright.sync_api import sync_playwright
BASE = sys.argv[1].rstrip('/'); PW = sys.argv[2]
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT = os.path.join(ROOT, 'outputs', 'trip_flow'); os.makedirs(OUT, exist_ok=True)
RECEIPT = os.path.join(ROOT, 'app', 'resources', 'demo', 'receipt-sample.jpg')
today = datetime.date.today()
DEPART = (today - datetime.timedelta(days=3)).isoformat(); RETURN = (today - datetime.timedelta(days=2)).isoformat()
res = []
def ok(name, cond, note=''):
    res.append(bool(cond)); print('ok ' if cond else 'NG ', name, note)
SESS = {}
def login(b, mail):
    """ログインは役割ごとに1回だけ（Filament のログインは1分に5回まで）。2回目からは同じ画面を使い回す"""
    if mail in SESS:
        return SESS[mail]
    ctx = b.new_context(viewport={'width': 1400, 'height': 900}, locale='ja-JP', accept_downloads=True); pg = ctx.new_page()
    pg.goto(BASE + '/admin/login'); pg.wait_for_load_state('networkidle')
    pg.fill('input[type=email]', mail); pg.fill('input[type=password]', PW); pg.click('button[type=submit]'); pg.wait_for_url('**/admin', timeout=30000)
    SESS[mail] = (ctx, pg)
    return ctx, pg
def act(pg, label, fill=None):
    pg.get_by_role('button', name=label, exact=True).first.click()
    dlg = pg.locator('.fi-modal-window:visible').last; dlg.wait_for(timeout=10000)
    text = dlg.inner_text()
    if fill:
        dlg.locator('textarea').first.fill(fill)
    dlg.locator('.fi-modal-footer button:not(:has-text("キャンセル"))').first.click()
    pg.wait_for_load_state('networkidle'); pg.wait_for_timeout(1500)
    return text
def badge(pg):
    return pg.locator('.fi-main .fi-badge').first.inner_text().strip()
def fill_item(item, cat, amount, payee, desc, receipt=True):
    item.get_by_label('費目').select_option(label=cat); item.page.wait_for_timeout(600)
    item.get_by_label('金額（税込）').fill(str(amount))
    item.get_by_label('支払先').fill(payee); item.get_by_label('内容・目的').fill(desc)
    item.locator('input[type=date]').first.fill(DEPART)
    if receipt:
        item.locator('input[type=file]').first.set_input_files(RECEIPT); item.page.wait_for_timeout(3500)
with sync_playwright() as p:
    b = p.chromium.launch()
    # 1) 申請者: 出張を申請する（1泊2日・仮払い 30,000円）
    ctx, pg = login(b, 'shinsei@example.com')
    pg.goto(BASE + '/admin/trips/create'); pg.wait_for_load_state('networkidle')
    pg.get_by_label('行き先').fill('大阪（通しの確認）'); pg.get_by_label('行き方').fill('新幹線')
    pg.get_by_label('目的').fill('通しの確認の出張')
    pg.get_by_label('出発する日').fill(DEPART); pg.get_by_label('帰る日').fill(RETURN)
    pg.get_by_label('泊数').fill('1'); pg.get_by_label('仮払いの希望額').fill('30000')
    pg.get_by_role('button', name='下書きとして保存する').click(); pg.wait_for_url(re.compile(r'/admin/trips/\d+$'), timeout=20000); pg.wait_for_load_state('networkidle')
    pg.wait_for_timeout(1500); pg.screenshot(path=f'{OUT}/trip_draft.png', full_page=True)
    trip_url = pg.url; body = pg.inner_text('body'); trip_no = re.search(r'TR-\d{4}-\d{4}', body).group()
    ok('出張の下書き', '下書き' in badge(pg) and '2日 × 2,000円 = 4,000円' in body and '9,000円まで' in body, trip_url)
    act(pg, '申請する'); ok('出張を申請', '申請中' in badge(pg), badge(pg))
    # 2) 承認者: 承認する
    ctx, pg = login(b, 'shonin@example.com')
    pg.goto(trip_url); pg.wait_for_load_state('networkidle'); act(pg, '承認する'); ok('出張を承認', '仮払い待ち' in badge(pg), badge(pg))
    # 3) 経理: 仮払いを渡す
    ctx, pg = login(b, 'keiri@example.com')
    pg.goto(trip_url); pg.wait_for_load_state('networkidle'); act(pg, '仮払いを渡した')
    ok('仮払いを渡した', '精算待ち' in badge(pg) and 'に渡した' in pg.inner_text('body'), badge(pg))
    # 4) 申請者: 精算する（日当が入る）→ 新幹線と宿泊（上限超え）を足す → 申請（知らせが出る）
    ctx, pg = login(b, 'shinsei@example.com')
    pg.goto(trip_url); pg.wait_for_load_state('networkidle')
    act(pg, '出張を精算する'); pg.wait_for_url(re.compile(r'/admin/reports/\d+/edit$'), timeout=20000); pg.wait_for_load_state('networkidle')
    items = pg.locator('.fi-fo-repeater-item')
    first = items.first.get_by_label('金額（税込）').input_value() if items.count() else ''
    ok('精算の下書きに日当', items.count() == 1 and first == '4000', f'{items.count()}行・{first}円')
    pg.get_by_role('button', name='明細を足す').click(); pg.wait_for_timeout(1000)
    fill_item(items.nth(1), '出張の交通（新幹線・航空券）', 13240, 'JR東海', '新大阪 往復')
    pg.get_by_role('button', name='明細を足す').click(); pg.wait_for_timeout(1000)
    fill_item(items.nth(2), '出張の宿泊費', 9800, 'ホテル見本', '1泊')
    pg.get_by_role('button', name='保存', exact=False).last.click(); pg.wait_for_url(re.compile(r'/admin/reports/\d+$'), timeout=20000); pg.wait_for_load_state('networkidle')
    rep_url = pg.url; body = pg.inner_text('body'); rep_no = re.search(r'EX-\d{4}-\d{4}', body).group()
    ok('合計と差額（返金）', '27,040円' in body and '返金を受ける 2,960円' in body, rep_url)
    ok('宿泊の上限の知らせ', '規程の上限（1泊 × 9,000円 = 9,000円）を 800円超えています' in body)
    msg = act(pg, '申請する'); ok('申請の窓に規程の知らせ', '旅費規程と違うところがあります' in msg)
    ok('精算を申請', '申請中' in badge(pg), badge(pg))
    # 5) 承認者 → 経理の確認 → 返金を受けた
    ctx, pg = login(b, 'shonin@example.com')
    pg.goto(rep_url); pg.wait_for_load_state('networkidle'); ok('承認者にも知らせが見える', '800円超えています' in pg.inner_text('body'))
    act(pg, '承認する'); ok('精算を承認', '承認済み' in badge(pg), badge(pg))
    ctx, pg = login(b, 'keiri@example.com')
    pg.goto(rep_url); pg.wait_for_load_state('networkidle'); act(pg, '経理の確認を済ませる'); ok('経理が確認', '経理確認済み' in badge(pg), badge(pg))
    msg = act(pg, '返金を受けた'); ok('返金の窓に差額', '返金を受ける 2,960円' in msg)
    ok('返金を受けて終わり', '支払い済み' in badge(pg) and '仮払いの残り 2,960円の返金を受けた' in pg.inner_text('body'), badge(pg))
    pg.screenshot(path=f'{OUT}/settled.png', full_page=True)
    pg.goto(trip_url); pg.wait_for_load_state('networkidle')
    ok('出張は精算済み', '精算済み' in badge(pg) and '返金を受ける 2,960円' in pg.inner_text('body'), badge(pg))
    pg.screenshot(path=f'{OUT}/trip.png', full_page=True)
    # 6) 仕訳 CSV: 仮払い（仮払金/普通預金）・精算の明細（費目/未払金）・仮払いの精算（未払金/仮払金）
    pg.goto(BASE + '/admin/reports'); pg.wait_for_load_state('networkidle')
    pg.get_by_role('button', name='仕訳の CSV を出す').click(); dlg = pg.locator('.fi-modal-window:visible').last; dlg.wait_for()
    with pg.expect_download(timeout=20000) as dl:
        dlg.locator('.fi-modal-footer button:not(:has-text("キャンセル"))').first.click()
    f = f'{OUT}/journal.csv'; dl.value.save_as(f)
    rows = [l for l in open(f, 'rb').read().decode('cp932').splitlines() if trip_no in l or rep_no in l]
    ok('仕訳: 仮払いを渡した', any('"仮払金"' in l and '"普通預金"' in l and ',30000,' in l for l in rows))
    ok('仕訳: 仮払いの精算', any(l.split(',')[4] == '"未払金"' and l.split(',')[10] == '"仮払金"' and ',30000,' in l for l in rows))
    ok('仕訳: 日当・宿泊・新幹線', sum(1 for l in rows if '"旅費交通費"' in l and '"未払金"' in l) >= 3)
    print('\n'.join(rows))
    b.close()
print('NG', res.count(False), '/', len(res))
