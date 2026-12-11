#!/usr/bin/env python3
"""Kurage 経費精算にログインして、役割ごとに主な画面を撮る（確認用・2026-12-10）。
使い捨てのブラウザ（Playwright の Chromium）で開く。見本データ（kexpense:demo-seed）が入っている前提。
  /usr/bin/python3 scripts/screens.py <base_url> <デモのパスワード>  → outputs/screens/*.png と、画面ごとのエラーの有無"""
import os, sys
from playwright.sync_api import sync_playwright
BASE = sys.argv[1].rstrip('/'); PW = sys.argv[2]
OUT = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), 'outputs', 'screens'); os.makedirs(OUT, exist_ok=True)
ROLES = {
    'shinsei': ('shinsei@example.com', [('dashboard', '/admin'), ('reports', '/admin/reports'), ('report_create', '/admin/reports/create'), ('report_edit', '/admin/reports/1/edit'), ('report_view', '/admin/reports/2')]),
    'shonin': ('shonin@example.com', [('dashboard', '/admin'), ('reports', '/admin/reports'), ('report_view', '/admin/reports/2')]),
    'keiri': ('keiri@example.com', [('dashboard', '/admin'), ('reports', '/admin/reports'), ('report_view', '/admin/reports/4'), ('mcp_logs', '/admin/mcp-logs'), ('categories', '/admin/categories'), ('departments', '/admin/departments'), ('users', '/admin/users')]),
}
ng = 0
with sync_playwright() as p:
    b = p.chromium.launch()
    states = {}
    for role, (mail, _) in ROLES.items():   # ログインは役割ごとに1回（続けて何度も入ると Filament が止める）
        ctx = b.new_context(viewport={'width': 1400, 'height': 900}, locale='ja-JP'); pg = ctx.new_page()
        pg.goto(BASE + '/admin/login'); pg.wait_for_load_state('networkidle')
        if role == 'shinsei':
            pg.screenshot(path=f'{OUT}/pc_login.png'); pg.set_viewport_size({'width': 390, 'height': 844}); pg.screenshot(path=f'{OUT}/sp_login.png', full_page=True)
        pg.fill('input[type=email]', mail); pg.fill('input[type=password]', PW)
        pg.click('button[type=submit]'); pg.wait_for_url('**/admin', timeout=30000)
        states[role] = ctx.storage_state(); ctx.close()
    for label, w, h in [('pc', 1400, 900), ('sp', 390, 844)]:
        for role, (mail, pages) in ROLES.items():
            ctx = b.new_context(viewport={'width': w, 'height': h}, locale='ja-JP', storage_state=states[role]); pg = ctx.new_page(); errs = []
            pg.on('pageerror', lambda e: errs.append(str(e)[:150]))
            for name, path in pages:
                errs.clear(); r = pg.goto(BASE + path); pg.wait_for_load_state('networkidle')
                pg.screenshot(path=f'{OUT}/{label}_{role}_{name}.png', full_page=True)
                body = pg.inner_text('body')[:20000]
                bad = [x for x in ['Server Error', 'Internal Server Error', 'Whoops', 'Exception', 'SQLSTATE'] if x in body]
                sw = pg.evaluate('document.documentElement.scrollWidth')
                st = r.status if r else 0
                if bad or errs or st >= 400 or sw > w + 2: ng += 1
                print(label, role, name, st, 'NG' + str(bad) if bad else 'ok', 'js' + str(errs) if errs else '', f'scrollW={sw}' if sw > w + 2 else '')
            ctx.close()
    b.close()
print('NG', ng)
