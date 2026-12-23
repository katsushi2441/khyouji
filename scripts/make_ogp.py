#!/usr/bin/env python3
"""デモの OGP 画像（1200×630）を作る: /usr/bin/python3 scripts/make_ogp.py → outputs/khyouji-ogp.png
看板は検索の言葉（食品表示の作成）をいちばん大きく。マスコットは public/khyouji-mascot.png をそのまま（変形させない）。"""
import base64, pathlib
from playwright.sync_api import sync_playwright
ROOT = pathlib.Path(__file__).resolve().parent.parent
m = base64.b64encode((ROOT / "public" / "khyouji-mascot.png").read_bytes()).decode()
html = f"""<!doctype html><html lang="ja"><meta charset="utf-8"><style>
body{{margin:0;width:1200px;height:630px;background:#f4faf6;font-family:"Noto Sans CJK JP","Noto Sans JP",sans-serif;color:#16231c}}
.w{{position:absolute;inset:0;padding:60px 70px;border-top:18px solid #1f7a4d}}
.k{{font-size:128px;font-weight:900;line-height:1.1;color:#155c39;letter-spacing:.02em}}
.s{{font-size:44px;font-weight:800;margin-top:22px;line-height:1.45}}
.t{{font-size:30px;font-weight:700;margin-top:14px;color:#3f5247}}
.b{{position:absolute;left:70px;bottom:44px;font-size:34px;font-weight:900;display:flex;flex-direction:column;gap:6px}}
.b small{{font-size:24px;font-weight:700;color:#566259}}
img{{position:absolute;right:70px;bottom:48px;height:240px;width:auto}}
</style><div class="w"><div class="k">食品表示の作成</div><div class="s">アレルゲン表示・栄養成分表示を<br>原材料と配合から組み立てる</div>
<div class="t">取引先の確認を版で残す・カシューナッツの切り替え<br>HACCP に沿った衛生管理の記録</div>
<div class="b">Kurage 食品表示台帳<small>株式会社エクスブリッジ</small></div><img src="data:image/png;base64,{m}" alt=""></div></html>"""
with sync_playwright() as p:
    b = p.chromium.launch(); pg = b.new_page(viewport={"width": 1200, "height": 630}); pg.set_content(html)
    (ROOT / "outputs").mkdir(exist_ok=True); pg.screenshot(path=str(ROOT / "outputs" / "khyouji-ogp.png")); b.close()
print(ROOT / "outputs" / "khyouji-ogp.png")
