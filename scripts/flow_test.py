#!/usr/bin/env python3
"""申請 → 承認 → 経理の確認 → 支払い と、差し戻し・領収書・仕訳 CSV を、画面を操作して通す（確認用・2026-12-10）。
見本データを入れ直した直後（kexpense:demo-seed --fresh）に動かす。使い捨てのブラウザ（Playwright の Chromium）。
  /usr/bin/python3 scripts/flow_test.py <base_url> <デモのパスワード>"""
import os, sys, re
from playwright.sync_api import sync_playwright
BASE = sys.argv[1].rstrip('/'); PW = sys.argv[2]
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT = os.path.join(ROOT, 'outputs', 'flow'); os.makedirs(OUT, exist_ok=True)
RECEIPT = os.path.join(ROOT, 'app', 'resources', 'demo', 'receipt-sample.jpg')
res = []
def ok(name, cond, note=''):
    res.append(bool(cond)); print('ok ' if cond else 'NG ', name, note)
def login(b, mail):
    ctx = b.new_context(viewport={'width': 1400, 'height': 900}, locale='ja-JP', accept_downloads=True); pg = ctx.new_page()
    pg.goto(BASE + '/admin/login'); pg.wait_for_load_state('networkidle')
    pg.fill('input[type=email]', mail); pg.fill('input[type=password]', PW); pg.click('button[type=submit]'); pg.wait_for_url('**/admin', timeout=30000)
    return ctx, pg
def act(pg, label, fill=None, confirm=None):
    """見出しのボタンを押し、確認の窓の中のボタンを押す"""
    pg.get_by_role('button', name=label, exact=True).first.click()
    dlg = pg.locator('.fi-modal-window:visible').last; dlg.wait_for(timeout=10000)
    if fill:
        dlg.locator('textarea').first.fill(fill)
    dlg.locator('.fi-modal-footer button:not(:has-text("キャンセル"))').first.click()
    pg.wait_for_load_state('networkidle'); pg.wait_for_timeout(800)
def status(pg):
    return pg.locator('.fi-main .fi-badge').first.inner_text().strip()
with sync_playwright() as p:
    b = p.chromium.launch()
    # 1) 申請者: 新しい申請を作る（領収書つき）→ 申請する
    ctx, pg = login(b, 'shinsei@example.com')
    pg.goto(BASE + '/admin/reports/create'); pg.wait_for_load_state('networkidle')
    pg.get_by_label('件名').fill('通しの確認（会議費）')
    pg.get_by_label('費目').select_option(label='会議費（打ち合わせの飲食）')
    pg.get_by_label('金額（税込）').fill('3300')
    pg.get_by_label('支払先').fill('見本カフェ'); pg.get_by_label('内容・目的').fill('通しの確認')
    pg.locator('input[type=file]').first.set_input_files(RECEIPT)
    pg.wait_for_timeout(4000)
    pg.get_by_role('button', name='下書きとして保存する').click(); pg.wait_for_url(re.compile(r'/admin/reports/\d+$'), timeout=20000); pg.wait_for_load_state('networkidle')
    url = pg.url; rid = url.rsplit('/', 1)[1]
    body = pg.inner_text('body'); ok('下書きを保存', '3,300円' in body and '下書き' in status(pg), url)
    with pg.expect_popup() as pop:
        pg.get_by_role('link', name='開く').first.click()
    rp = pop.value; rp.wait_for_load_state()
    r = ctx.request.get(rp.url); ok('領収書を開ける（本人）', r.status == 200 and r.headers.get('content-type', '').startswith('image/'), f"{r.status} {r.headers.get('content-type')} {len(r.body())}B")
    receipt_url = rp.url; rp.close()
    act(pg, '申請する'); ok('申請する', '申請中' in status(pg), status(pg))
    r = pg.goto(f'{BASE}/admin/reports/{rid}/edit'); ok('申請中は直せない', r.status == 403, str(r.status))
    ctx.close()
    # 2) 関係ない申請者（伊藤）は見られない
    ctx, pg = login(b, 'ito@example.com')
    r = pg.goto(url); ok('他人の申請は見られない', r.status in (403, 404), str(r.status))
    r = ctx.request.get(receipt_url); ok('他人の領収書は開けない', r.status in (403, 404), str(r.status))
    ctx.close()
    r = b.new_context().request.get(receipt_url, max_redirects=0); ok('ログインなしで領収書は開けない', r.status in (302, 401, 403), str(r.status))
    # 3) 承認者: 承認する／別の申請を差し戻す
    ctx, pg = login(b, 'shonin@example.com')
    pg.goto(url); pg.wait_for_load_state('networkidle'); act(pg, '承認する'); ok('承認する', '承認済み' in status(pg), status(pg))
    pg.goto(BASE + '/admin/reports/3'); pg.wait_for_load_state('networkidle'); act(pg, '差し戻す', fill='通しの確認: 駐車場の領収書を付け直してください'); ok('差し戻す', '差し戻し' in status(pg), status(pg))
    ok('差し戻しの理由が残る', '駐車場の領収書を付け直して' in pg.inner_text('body'))
    ctx.close()
    # 4) 経理: 確認 → 支払い → 仕訳 CSV
    ctx, pg = login(b, 'keiri@example.com')
    pg.goto(url); pg.wait_for_load_state('networkidle'); act(pg, '経理の確認を済ませる'); ok('経理が確認', '経理確認済み' in status(pg), status(pg))
    act(pg, '支払い済みにする'); ok('支払った', '支払い済み' in status(pg), status(pg))
    pg.screenshot(path=f'{OUT}/paid.png', full_page=True)
    ok('記録に5行（作った・申請・承認・確認・支払い）', pg.locator('.fi-ta-row').count() >= 5, str(pg.locator('.fi-ta-row').count()))
    pg.goto(BASE + '/admin/reports'); pg.wait_for_load_state('networkidle')
    pg.get_by_role('button', name='仕訳の CSV を出す').click(); dlg = pg.locator('.fi-modal-window:visible').last; dlg.wait_for()
    with pg.expect_download(timeout=20000) as dl:
        dlg.locator('.fi-modal-footer button:not(:has-text("キャンセル"))').first.click()
    f = f'{OUT}/journal.csv'; dl.value.save_as(f)
    txt = open(f, 'rb').read().decode('cp932'); rows = [l for l in txt.splitlines() if l.strip()]
    ok('仕訳 CSV', any('会議費' in l and '3300' in l and '未払金' in l for l in rows), f'{len(rows)}行')
    print('\n'.join(rows[:4]))
    ctx.close(); b.close()
print('NG', res.count(False), '/', len(res))
