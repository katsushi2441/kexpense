#!/usr/bin/env python3
"""領収書の読み取りを画面で確かめる（2026-12-10）。申請の画面に見本の領収書（scripts/samples/・架空の店）を付け、欄に入った値を見る。
  /usr/bin/python3 scripts/ocr_test.py <base_url> <デモのパスワード>"""
import os, sys
from playwright.sync_api import sync_playwright
BASE = sys.argv[1].rstrip('/'); PW = sys.argv[2]
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__))); OUT = os.path.join(ROOT, 'outputs', 'ocr'); os.makedirs(OUT, exist_ok=True)
WANT = {'conveni.jpg': {'使った日': '2026-11-28', '金額（税込）': '921', '支払先': '見本マート栄三丁目店', '登録番号（適格請求書）': 'T1234567890123'},
        'taxi.jpg': {'使った日': '2026-12-04', '金額（税込）': '2300', '支払先': '見本交通株式会社', '登録番号（適格請求書）': 'T9876543210987'}}
ng = 0
with sync_playwright() as p:
    b = p.chromium.launch(); ctx = b.new_context(viewport={'width': 390, 'height': 844}, locale='ja-JP'); pg = ctx.new_page()
    errs = []; pg.on('pageerror', lambda e: errs.append(str(e)[:200]))
    pg.goto(BASE + '/admin/login'); pg.wait_for_load_state('networkidle')
    pg.fill('input[type=email]', 'shinsei@example.com'); pg.fill('input[type=password]', PW); pg.click('button[type=submit]'); pg.wait_for_url('**/admin', timeout=30000)
    for name, want in WANT.items():
        pg.goto(BASE + '/admin/reports/create'); pg.wait_for_load_state('networkidle')
        pg.locator('input[type=file]').first.set_input_files(os.path.join(ROOT, 'scripts', 'samples', name))
        try:
            pg.get_by_text('読み取って入れました').wait_for(timeout=120000)
        except Exception:
            pass
        pg.wait_for_timeout(1500)
        msg = pg.locator('[x-data^="kxReceiptOcr"]').first.inner_text()
        for label, v in want.items():
            got = pg.get_by_label(label).first.input_value()
            ok = got == v; ng += (not ok); print('ok ' if ok else 'NG ', name, label, repr(got), '' if ok else f'(want {v})')
        print('   ', msg[:160]); pg.screenshot(path=f'{OUT}/{name}.png', full_page=True)
    if errs: print('js', errs); ng += 1
    b.close()
print('NG', ng)
