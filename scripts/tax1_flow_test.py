#!/usr/bin/env python3
"""飲食料品の消費税 1% を、画面を操作して確かめる（2026-12-27）。見本データを入れ直した直後に動かす。
1% の費目で申請 → 期間の外の知らせ → 承認 → 経理の確認 → 税区分の名前が無いと仕訳 CSV が止まる → 名前を入れると出る。申請済みの 8% の費目は税率を変えられない。
  /usr/bin/python3 scripts/tax1_flow_test.py <base_url> <デモのパスワード>"""
import datetime, os, re, sys
from playwright.sync_api import sync_playwright
BASE = sys.argv[1].rstrip('/'); PW = sys.argv[2]
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
OUT = os.path.join(ROOT, 'outputs', 'tax1'); os.makedirs(OUT, exist_ok=True)
RECEIPT = os.path.join(ROOT, 'app', 'resources', 'demo', 'receipt-sample.jpg')
res = []
def ok(n, c, note=''):
    res.append(bool(c)); print('ok ' if c else 'NG ', n, note)
def login(b, mail):
    c = b.new_context(viewport={'width': 1400, 'height': 900}, locale='ja-JP', accept_downloads=True); pg = c.new_page()
    pg.goto(BASE + '/admin/login'); pg.wait_for_load_state('networkidle')
    pg.fill('input[type=email]', mail); pg.fill('input[type=password]', PW); pg.click('button[type=submit]'); pg.wait_for_url('**/admin', timeout=30000)
    return pg
def act(pg, label):
    pg.get_by_role('button', name=label, exact=True).first.click()
    d = pg.locator('.fi-modal-window:visible').last; d.wait_for(timeout=10000)
    d.locator('.fi-modal-footer button:not(:has-text("キャンセル"))').first.click(); pg.wait_for_load_state('networkidle'); pg.wait_for_timeout(800)
def edit_category(pg, word):
    pg.goto(BASE + '/admin/categories'); pg.wait_for_load_state('networkidle')
    pg.locator('.fi-ta input[type=search]').first.fill(word); pg.wait_for_timeout(2000)
    pg.locator('table tbody tr', has_text=word).first.locator('a').last.click(); pg.wait_for_url(re.compile(r'/categories/\d+/edit')); pg.wait_for_load_state('networkidle')
with sync_playwright() as p:
    b = p.chromium.launch()
    me = login(b, 'shinsei@example.com'); me.goto(BASE + '/admin/reports/create'); me.wait_for_load_state('networkidle')
    me.get_by_label('件名').fill('来客用のお茶（1%）'); me.get_by_label('費目').select_option(label='福利厚生費（お茶・飲食料品 1%・2027年4月から）')
    me.get_by_label('金額（税込）').fill('2020'); me.get_by_label('支払先').fill('見本スーパー'); me.locator('input[type=file]').first.set_input_files(RECEIPT); me.wait_for_timeout(4000)
    used = datetime.date.today().isoformat()
    me.get_by_role('button', name='下書きとして保存する').click(); me.wait_for_url(re.compile(r'/admin/reports/\d+$'), timeout=20000); me.wait_for_load_state('networkidle')
    url = me.url; early = used < '2027-04-01'
    ok('期間の外なら知らせが出る', ('1% の期間' in me.inner_text('body')) == early, used); me.screenshot(path=OUT + '/note.png', full_page=True)
    act(me, '申請する')
    boss = login(b, 'shonin@example.com'); boss.goto(url); boss.wait_for_load_state('networkidle'); act(boss, '承認する')
    acc = login(b, 'keiri@example.com'); acc.goto(url); acc.wait_for_load_state('networkidle')
    names = [x.strip() for x in acc.locator('.fi-header button').all_inner_texts()]; act(acc, next(n for n in names if '確認' in n))
    def export():
        acc.goto(BASE + '/admin/reports'); acc.wait_for_load_state('networkidle'); acc.get_by_role('button', name=re.compile('仕訳')).first.click()
        d = acc.locator('.fi-modal-window:visible').last; d.wait_for(timeout=10000); return d.locator('.fi-modal-footer button:not(:has-text("キャンセル"))').first
    export().click(); acc.wait_for_timeout(2500); ok('税区分の名前が無いと CSV は止まる', '仕訳の CSV を出せません' in acc.inner_text('body')); acc.screenshot(path=OUT + '/stop.png')
    edit_category(acc, '飲食料品 1%'); acc.get_by_label('税区分（会計ソフトでの名前）').fill('見本1%'); acc.get_by_role('button', name='保存').first.click(); acc.wait_for_timeout(2500)
    go = export()
    with acc.expect_download() as dl: go.click()
    csv = open(dl.value.path(), encoding='cp932').read(); ok('名前を入れると出る（2,020円・税20円）', '"見本1%",2020,20,' in csv)
    edit_category(acc, '飲食料品 8%')
    acc.get_by_label('消費税率').select_option('1'); acc.get_by_role('button', name='保存').first.click(); acc.wait_for_timeout(2500)
    ok('申請済みの 8% の費目は税率を変えられない', '税率は変えられません' in acc.inner_text('body')); acc.screenshot(path=OUT + '/lock.png', full_page=True)
    b.close()
print('NG', res.count(False), '/', len(res)); sys.exit(1 if False in res else 0)
