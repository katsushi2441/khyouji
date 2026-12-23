#!/usr/bin/env python3
"""画面を通しで確かめる（playwright・/usr/bin/python3）。
デモの置き場（tests/serve_local.sh <ポート> demo）:
  説明のページ → ホーム（見本）→ 取引先 → 取引先を足す → 原材料を足す（アレルゲン）→ CSV で原材料 → 商品を足す → 配合 → 表示の案（個別表示・栄養成分）
  → 取引先の確認を記録 → 配合を変えて取り直しの知らせ → AI の下書きを確かめて登録 → 衛生管理（見本の項目・今日の記録・問題と措置）
  → 確かめることの一覧 → CSV の書き出し → 印刷（表示の案・計算の根拠・アレルゲンの一覧表・衛生管理計画・月の記録表）→ 決まりと出どころ → スマホ幅
普通の置き場（tests/serve_local.sh <ポート>・合言葉 localtest・AI の窓口の合言葉 testtoken123）も --plain で:
  ログイン前は入れない → noindex → ログイン → AI の窓口（?api=mcp）を合言葉あり・なし、下書き
  /usr/bin/python3 tests/e2e.py http://127.0.0.1:18406/khyouji.php --plain http://127.0.0.1:18407/khyouji.php
公開したデモは  /usr/bin/python3 tests/e2e.py https://proto.exbridge.jp/khyouji/khyouji.php
撮影は outputs/shots/、印刷は outputs/print/（PNG と PDF）。
"""
import json
import pathlib
import re
import sys
import urllib.error
import urllib.request

from playwright.sync_api import sync_playwright

ROOT = pathlib.Path(__file__).resolve().parent.parent
argv = sys.argv[1:]
PLAIN = None
if "--plain" in argv:
    i = argv.index("--plain"); PLAIN = argv[i + 1]; del argv[i:i + 2]
URL = argv[0] if argv else "http://127.0.0.1:18406/khyouji.php"
LP = URL.rsplit("/", 1)[0] + "/"
SHOTS = ROOT / "outputs" / "shots"; SHOTS.mkdir(parents=True, exist_ok=True)
PRINT = ROOT / "outputs" / "print"; PRINT.mkdir(parents=True, exist_ok=True)
errors, n = [], [0]


def check(what, got, want):
    n[0] += 1
    ok = got == want
    print(f"  {'OK' if ok else 'NG'}  {what}: {got!r}" + ("" if ok else f"（答え {want!r}）"))
    if not ok:
        errors.append(what)


def no_overflow(page):
    """ページが横にはみ出さない（横に送れる表の箱 .scroll-x / .scroll の中は除く）。"""
    return page.evaluate("""() => { const w = window.innerWidth;
        if (document.scrollingElement.scrollWidth > w + 1 || document.body.scrollWidth > w + 1) return false;
        return ![...document.querySelectorAll('body *')].some(e => !e.closest('.scroll-x,.scroll,#kurage-partner-bar,.kpb') && e.getBoundingClientRect().right > w + 2); }""")


def mcp(url, token, cmd, args=None):
    req = urllib.request.Request(url + "?api=mcp", data=json.dumps({"cmd": cmd, "args": args or {}}).encode(), method="POST",
                                 headers={"Content-Type": "application/json", **({"X-KHYOUJI-Token": token} if token else {})})
    try:
        with urllib.request.urlopen(req, timeout=30) as r:
            return r.status, json.loads(r.read())
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read() or b"{}")


with sync_playwright() as p:
    b = p.chromium.launch()
    ctx = b.new_context(viewport={"width": 1280, "height": 900}, locale="ja-JP", accept_downloads=True, user_agent="Mozilla/5.0 (X11; Linux x86_64) Chrome/130 e2e-browser")
    page = ctx.new_page()
    page.on("pageerror", lambda e: errors.append(f"JS: {e}"))
    page.on("dialog", lambda d: d.accept())

    def dl(url):
        with page.expect_download() as d:
            page.evaluate("u => { const a = document.createElement('a'); a.href = u; document.body.appendChild(a); a.click(); a.remove(); }", url)
        return pathlib.Path(d.value.path()).read_text(encoding="utf-8-sig")

    def body():
        return page.inner_text("body")

    def save(label="保存"):
        page.click(f"button:text-is('{label}')")
        page.wait_for_load_state()

    print("■ 説明のページ")
    r = page.goto(LP)
    check("説明のページ 200", r.status, 200)
    check("題名に食品表示", "食品表示" in page.title() and "アレルゲン表示" in page.title(), True)
    check("noindex が無い", page.locator('meta[name="robots"]').get_attribute("content"), "index,follow,max-image-preview:large")
    check("OGP 画像", page.locator('meta[property="og:image"]').get_attribute("content").endswith("khyouji-ogp.png"), True)
    t = body()
    check("特定原材料9品目の表", "特定原材料（表示の義務・9品目）" in t and "カシューナッツ" in t, True)
    check("「無料」と書いていない", "無料" not in t.replace("登録無料", ""), True)
    check("保証しないと書いている", "法令への適合は保証しません" in t, True)
    check("横にはみ出さない", no_overflow(page), True)
    page.screenshot(path=str(SHOTS / "e2e_01_lp.png"), full_page=True)

    print("■ ホーム（見本）")
    r = page.goto(URL)
    t = body()
    check("デモの注意", "これはデモです" in t, True)
    check("デモの画面は noindex を出さない", r.headers.get("x-robots-tag"), None)
    check("カシューナッツの切り替え（グラノーラ）", "カシューナッツのグラノーラ" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_02_home.png"), full_page=True)

    print("■ 取引先・商品（見本）")
    page.click("nav.tabs >> text=取引先")
    check("見本の取引先4件", sum(1 for x in ("見本ベーカリー", "くらげ珈琲店", "海月農園", "くらげ食品（自社・デモ）") if x in body()), 4)
    page.click("nav.tabs >> text=商品")
    check("見本の商品6件", sum(1 for x in ("くるみクッキー", "カシューナッツのグラノーラ", "ピスタチオのフィナンシェ", "チョコレートマフィン", "いちごジャム", "はちみつオーツクッキー") if x in body()), 6)
    page.screenshot(path=str(SHOTS / "e2e_03_products.png"), full_page=True)
    page.click("text=くるみクッキー")
    t = body()
    check("くるみクッキーの原材料名", "薄力粉（国内製造、小麦を含む）、バター（乳成分を含む）、砂糖、くるみ、鶏卵、食塩" in t, True)
    check("注意喚起", "本品製造工場では落花生・カシューナッツを含む製品を生産しています。" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_04_product.png"), full_page=True)

    print("■ 取引先を足す → 原材料を足す → 商品と配合")
    page.goto(URL + "?p=clients")
    page.click("text=＋ 取引先を足す")
    page.fill("#f_name", "試験洋菓子店（e2e）"); page.fill("#f_kana", "しけんようがしてん"); page.select_option("#f_pref", "愛知県")
    page.fill("#f_label_name", "販売者 試験洋菓子店（e2e）"); page.fill("#f_label_addr", "愛知県見本市試験町1")
    save()
    check("取引先が入った", "試験洋菓子店（e2e）" in body(), True)
    cid = re.search(r"id=(\d+)", page.url).group(1)
    page.goto(URL + "?p=ingredients")
    page.click("text=＋ 原材料を足す")
    page.fill("#f_name", "e2e の強力粉"); page.fill("#f_supplier", "試験製粉"); page.select_option("#f_origin_kind", "seizo"); page.fill("#f_origin", "国内製造"); page.fill("#f_spec_on", "2026-11-01")
    page.check("#f_allergen_ok"); page.check("input[name='alg[]'][value='komugi']")
    page.fill("#f_kcal", "３４０"); page.fill("#f_prot", "12"); page.fill("#f_fat", "1.8"); page.fill("#f_carb", "71"); page.fill("#f_na_mg", "0")
    save()
    check("原材料が入った", "e2e の強力粉" in body(), True)
    page.goto(URL + "?p=ing_csv")
    page.fill("textarea[name=csv_text]", "名前,種類,アレルゲン,熱量,たんぱく質,脂質,炭水化物,食塩相当量,仕入先\ne2e の卵黄,原材料,卵,336,16.5,34.3,0.2,0.1,試験鶏卵\ne2e のレシチン,添加物,大豆,0,0,0,0,0,試験商事\n")
    save("取り込む")
    check("CSV で2件", "足した原材料 2件" in body(), True)
    page.screenshot(path=str(SHOTS / "e2e_05_ing_csv.png"), full_page=True)
    page.goto(URL + f"?p=product_edit&client={cid}")
    page.select_option("#f_client_id", cid)
    page.fill("#f_title", "e2e のカスタードパン"); page.fill("#f_name", "菓子パン"); page.fill("#f_content", "1個"); page.fill("#f_hozon", "直射日光・高温多湿を避けて保存してください")
    page.select_option("#f_kigen_kind", "shohi"); page.fill("#f_unit_g", "80"); page.fill("#f_unit_label", "1個"); page.fill("#f_yield_g", "460")
    page.check("input[name='contam[]'][value='rakkasei']")
    save()
    pid = re.search(r"id=(\d+)", page.url).group(1)
    page.goto(URL + f"?p=recipe&id={pid}")
    for i, (name, g) in enumerate((("e2e の強力粉", "300"), ("e2e の卵黄", "120"), ("e2e のレシチン", "２"))):
        page.select_option(f"select[name='ing[{i}]']", label=name if name != "e2e のレシチン" else name + "（添加物）")
        page.fill(f"input[name='g[{i}]']", g)
    page.screenshot(path=str(SHOTS / "e2e_06_recipe.png"), full_page=True)
    save("保存して表示の案を見る")
    t = body()
    check("原材料名（卵黄は「含む」を省けない）", "e2e の強力粉（国内製造、小麦を含む）、e2e の卵黄（卵を含む）" in t, True)
    check("添加物の大豆は「大豆由来」", "e2e のレシチン（大豆由来）" in t, True)
    check("販売者と製造者", "販売者 試験洋菓子店（e2e）" in t and "くらげ食品（デモ・架空）" in t, True)
    check("1個（80g）当たり", "1個（80g）当たり" in t, True)
    check("注意喚起（落花生）", "落花生を含む製品を生産しています" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_07_label.png"), full_page=True)

    print("■ 取引先の確認 → 配合を変えて取り直し")
    page.goto(URL + f"?p=approve&id={pid}")
    page.fill("input[name=approved_on]", "2026-12-20"); page.fill("input[name=approved_by]", "e2e 担当")
    save("確認を記録する")
    check("確認の版1が残った", "第1版" in body(), True)
    page.goto(URL + f"?p=recipe&id={pid}")
    page.fill("input[name='g[1]']", "140")
    save("保存して表示の案を見る")
    check("取り直しの知らせ", "確認を取り直して" in body(), True)
    r = page.goto(URL + f"?p=print&f=label&id={pid}")
    check("表示の案の印刷 200", r.status, 200)
    page.screenshot(path=str(PRINT / "label.png"), full_page=True); page.pdf(path=str(PRINT / "label.pdf"), format="A4", print_background=True, prefer_css_page_size=True)
    r = page.goto(URL + f"?p=print&f=basis&id={pid}")
    check("計算の根拠の印刷 200", r.status, 200)
    check("計算の根拠に係数2.54", "2.54" in body(), True)
    page.screenshot(path=str(PRINT / "basis.png"), full_page=True); page.pdf(path=str(PRINT / "basis.pdf"), format="A4", print_background=True, prefer_css_page_size=True)

    print("■ AI の下書きを確かめて登録")
    page.goto(URL + "?p=ingredients&st=draft")
    page.click("text=コーヒー粉末")
    check("下書きの注意", "AI の下書き" in body(), True)
    page.check("#f_allergen_ok"); page.fill("#f_kcal", "300"); page.fill("#f_prot", "14"); page.fill("#f_fat", "16"); page.fill("#f_carb", "60"); page.fill("#f_na_mg", "4")
    save("確かめて登録する")
    page.goto(URL + "?p=ingredients")
    check("登録された", "コーヒー粉末" in body(), True)

    print("■ 衛生管理")
    page.goto(URL + f"?p=haccp&client={cid}")
    save("見本の項目（8項目）を入れる")
    check("見本の項目が入った", "冷蔵" in body(), True)
    page.click("text=今日の記録を付ける")
    radios = page.locator("input[type=radio][value=ok]")
    for i in range(radios.count()):
        radios.nth(i).check()
    first = page.locator("input[type=radio][value=ng]").first
    first.check()
    page.locator("input[name^='act[']").first.fill("e2e：手洗いの石けんを補充")
    page.fill("input[name=checker]", "e2e 品質")
    save()
    page.goto(URL + f"?p=haccp&client={cid}")
    check("月の表に記録", page.locator("table").count() >= 1, True)
    page.screenshot(path=str(SHOTS / "e2e_08_haccp.png"), full_page=True)
    for name, u, land in (("hplan", f"?p=print&f=hplan&client={cid}", False), ("haccp", f"?p=print&f=haccp&client={cid}", True), ("matrix", "?p=print&f=matrix&client=0", True)):
        r = page.goto(URL + u)
        check(f"印刷 {name} 200", r.status, 200)
        page.screenshot(path=str(PRINT / f"{name}.png"), full_page=True)
        page.pdf(path=str(PRINT / f"{name}.pdf"), format="A4", landscape=land, print_background=True, prefer_css_page_size=True)
    check("一覧表にカシューナッツの列", "カシューナッツ" in body(), True)

    print("■ 確かめることの一覧")
    page.goto(URL + "?p=due")
    t = body()
    check("カシューナッツの切り替え", "カシューナッツのグラノーラ" in t, True)
    check("古い規格書（植物油脂）", "植物油脂" in t, True)
    check("試験の商品の取り直し", "e2e のカスタードパン" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_09_due.png"), full_page=True)

    print("■ CSV の書き出し")
    csv = dl(URL + "?p=csv&t=products")
    check("商品の CSV に試験の商品", "e2e のカスタードパン" in csv, True)
    csv = dl(URL + "?p=csv&t=ingredients")
    check("原材料の CSV に卵", "e2e の卵黄" in csv and "卵" in csv, True)
    csv = dl(URL + "?p=csv&t=due")
    check("確かめることの CSV", len(csv.splitlines()) > 3, True)

    print("■ 決まりと出どころ")
    page.goto(URL + "?p=rules")
    t = body()
    check("e-Gov の版（食品表示基準）", "427M60000002010_20261001_508M60000002089" in t, True)
    check("消費者庁の資料", "消費者庁" in t, True)
    page.screenshot(path=str(SHOTS / "e2e_10_rules.png"), full_page=True)

    print("■ デモで AI の窓口は開かない")
    st, js = mcp(URL, "testtoken123", "summary")
    check("デモの窓口は 404", st, 404)

    print("■ スマホ幅（390px）")
    m = b.new_context(viewport={"width": 390, "height": 844}, locale="ja-JP", device_scale_factor=2, is_mobile=True, user_agent="Mozilla/5.0 (iPhone) e2e-mobile")
    mp = m.new_page()
    for name, u in (("lp", LP), ("home", URL), ("clients", URL + "?p=clients"), ("products", URL + "?p=products"), ("product", URL + "?p=product&id=1"), ("product_edit", URL + "?p=product_edit&id=1"),
                    ("recipe", URL + "?p=recipe&id=1"), ("ingredients", URL + "?p=ingredients"), ("ing", URL + "?p=ing&id=1"), ("haccp", URL + "?p=haccp&client=4"), ("hday", URL + "?p=hday&client=4"), ("due", URL + "?p=due"), ("rules", URL + "?p=rules")):
        mp.goto(u)
        check(f"スマホで横にはみ出さない（{name}）", no_overflow(mp), True)
        mp.screenshot(path=str(SHOTS / f"e2e_m_{name}.png"), full_page=True)
    m.close()

    if PLAIN:
        print("■ 普通の置き場（合言葉）")
        pc = b.new_context(viewport={"width": 1280, "height": 900}, locale="ja-JP")
        pp = pc.new_page()
        r = pp.goto(PLAIN)
        check("ログインの画面", "合言葉" in pp.inner_text("body"), True)
        check("noindex（見出し）", "noindex" in (r.headers.get("x-robots-tag") or ""), True)
        check("noindex（meta）", "noindex" in (pp.locator('meta[name="robots"]').get_attribute("content") or ""), True)
        pp.goto(PLAIN + "?p=products")
        check("入る前は台帳を見せない", "ログアウト" not in pp.inner_text("body") and "合言葉" in pp.inner_text("body"), True)
        pp.fill("input[name=pass]", "違う合言葉"); pp.click("button:has-text('入る')")
        check("違う合言葉では入れない", "ログアウト" not in pp.inner_text("body"), True)
        pp.fill("input[name=pass]", "localtest"); pp.click("button:has-text('入る')")
        check("入れた", "ログアウト" in pp.inner_text("body"), True)
        check("普通の置き場には見本が入っていない", "見本ベーカリー" not in pp.inner_text("body"), True)
        pp.screenshot(path=str(SHOTS / "e2e_20_plain_home.png"), full_page=True)
        pp.goto(PLAIN + "?p=client_edit")
        pp.fill("#f_name", "窓口 試験 商店"); pp.click("button:text-is('保存')"); pp.wait_for_load_state()

        print("■ AI の窓口（MCP）")
        st, js = mcp(PLAIN, "", "summary")
        check("合言葉なしは 401", st, 401)
        st, js = mcp(PLAIN, "wrong", "summary")
        check("違う合言葉は 401", st, 401)
        st, js = mcp(PLAIN, "testtoken123", "summary")
        check("合言葉ありは 200", st, 200)
        check("概要：取引先が入っている", js["result"]["clients"] >= 1, True)
        st, js = mcp(PLAIN, "testtoken123", "draft_ingredient", {"name": "窓口の米粉", "allergens": ["なし"], "kcal": 356, "by": "e2e"})
        check("下書きを作れる", st == 200 and js["result"]["draft_id"] > 0, True)
        pp.goto(PLAIN + "?p=ingredients&st=draft")
        check("画面の下書きの一覧に出る", "窓口の米粉" in pp.inner_text("body"), True)
        st, js = mcp(PLAIN, "testtoken123", "rules")
        check("決まり：義務9品目・係数2.54", (len(js["result"]["allergens_required"]), js["result"]["salt_factor"]), (9, 2.54))
        st, js = mcp(PLAIN, "testtoken123", "nope")
        check("知らない命令は 400", st, 400)
        pc.close()

    b.close()

print(f"\n確かめた数: {n[0]}  違い: {len(errors)}")
for e in errors:
    print("  NG:", e)
sys.exit(1 if errors else 0)
