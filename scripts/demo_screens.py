#!/usr/bin/env python3
"""デモの説明ページに載せる画面と OGP 画像を作る（2026-12-10）。見本データを入れ直した直後に動かす。
  /usr/bin/python3 scripts/demo_screens.py <base_url> <デモのパスワード>  → demo/img/reports.png・report.png・og.png"""
import os, sys, io, urllib.request
from playwright.sync_api import sync_playwright
from PIL import Image, ImageDraw, ImageFont
BASE = sys.argv[1].rstrip('/'); PW = sys.argv[2]
ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__))); OUT = os.path.join(ROOT, 'demo', 'img'); os.makedirs(OUT, exist_ok=True)
def shot(b, mail, path, name, h):
    ctx = b.new_context(viewport={'width': 1400, 'height': h}, locale='ja-JP'); pg = ctx.new_page()
    pg.goto(BASE + '/admin/login'); pg.wait_for_load_state('networkidle')
    pg.fill('input[type=email]', mail); pg.fill('input[type=password]', PW); pg.click('button[type=submit]'); pg.wait_for_url('**/admin', timeout=30000)
    pg.goto(BASE + path); pg.wait_for_load_state('networkidle')
    pg.add_style_tag(content='.fi-topbar ~ *{} body > div[style*="fef3c7"], .kx-demo-banner{display:none!important}')
    pg.screenshot(path=os.path.join(OUT, name)); ctx.close()
with sync_playwright() as p:
    b = p.chromium.launch()
    shot(b, 'keiri@example.com', '/admin/reports?tab=all', 'reports.png', 900)
    shot(b, 'shonin@example.com', '/admin/reports/2', 'report.png', 1100)
    b.close()
# OGP: 探される言葉（経費精算システム）を一番大きく。マスコットは縦横比を変えずに置く
W, H = 1200, 630
F = lambda s, bold=True: ImageFont.truetype('/usr/share/fonts/opentype/noto/NotoSansCJK-%s.ttc' % ('Bold' if bold else 'Regular'), s)
im = Image.new('RGB', (W, H), (255, 255, 255)); d = ImageDraw.Draw(im)
d.rectangle([0, 0, W, 14], fill=(10, 154, 143))
d.text((70, 70), 'Kurage 経費精算', font=F(40), fill=(15, 118, 110))
d.text((66, 150), '経費精算システム', font=F(112), fill=(17, 24, 39))
d.text((70, 300), 'をオンプレミスで', font=F(64), fill=(17, 24, 39))
d.text((70, 420), 'スマホで申請 → 上司が承認 → 経理が確認', font=F(36, False), fill=(55, 65, 81))
d.text((70, 475), '領収書の写真・会計ソフトに取り込める仕訳CSV', font=F(36, False), fill=(55, 65, 81))
d.text((70, 560), '株式会社エクスブリッジ', font=F(26, False), fill=(75, 85, 99))
m = Image.open(io.BytesIO(urllib.request.urlopen(urllib.request.Request('https://kurage.exbridge.jp/images/kurage_mascot_simple_v2.png', headers={'User-Agent': 'Mozilla/5.0'}), timeout=30).read())).convert('RGBA')
m.thumbnail((230, 230)); im.paste(m, (W - m.width - 50, H - m.height - 40), m)
im.save(os.path.join(OUT, 'og.png')); print(os.listdir(OUT))
