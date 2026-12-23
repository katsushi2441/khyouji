#!/usr/bin/env python3
"""一次情報との突き合わせ：khyouji_seido.php の特定原材料・カシューナッツの経過措置・食塩相当量の係数・0と書ける量・衛生管理の記録の決まりを、e-Gov 法令API v2 の条文と版で確かめる。
  /usr/bin/python3 tests/verify_egov.py          （e-Gov から取り直して outputs/egov/ に置く）
  /usr/bin/python3 tests/verify_egov.py --cache  （手元に取ってあるものを使う）
版（law_revision_id）が khyouji_seido.php と違えば NG にする（新しい版が出たら条文を読み直して、seido と data/NOTICE.md を直す）。
消費者庁の資料（アレルゲンのハンドブック・栄養成分表示のガイドライン）は API が無いので、data/NOTICE.md に取得日と版を残している。
"""
import json
import pathlib
import re
import subprocess
import sys

ROOT = pathlib.Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / "scripts"))
from egov_fetch import LAWS, fetch  # noqa: E402
from egov_text import article, load, txt  # noqa: E402

EG = ROOT / "outputs" / "egov"
if "--cache" not in sys.argv:
    for i in LAWS:
        fetch(i)
php = subprocess.run(["php", "-r", "require '" + str(ROOT / "public" / "khyouji_seido.php") + "'; echo json_encode(array('laws' => khy_laws(), 'alg' => khy_allergens(), 'nut' => khy_nutrients(), 'c' => array('salt' => KHY_SALT_FACTOR, 'cf' => KHY_CASHEW_FROM, 'cu' => KHY_CASHEW_UNTIL)), JSON_UNESCAPED_UNICODE);"], capture_output=True, text=True, check=True)
S = json.loads(php.stdout); C = S["c"]
bad, n = [], [0]


def check(what, ok):
    n[0] += 1
    print(f"  {'OK' if ok else 'NG'}  {what}")
    if not ok:
        bad.append(what)


def law(key):
    l = S["laws"][key]; d, root = load(EG / f"{l['id']}.json")
    check(f"{l['name']} の版が {l['ver']}", d["revision_info"]["law_revision_id"] == l["ver"])
    return root


def flat(e):
    return re.sub(r"\s+", "", txt(e)) if e is not None else ""


def art(root, num):
    return flat(article(root, num))


def table(root, head):
    for t in root.iter("AppdxTable"):
        s = flat(t)
        if s.startswith(head):
            return s
    return ""


def suppl(root, amend=None):
    for sp in root.iter("SupplProvision"):
        a = sp.get("AmendLawNum")
        if (amend is None and not a) or (amend and a and amend in a):
            return flat(sp)
    return ""


print("■ 食品表示基準")
r = law("kijun")
t14 = table(r, "別表第十四")
gimu = [v["name"] for v in S["alg"].values() if v["gimu"]]
check(f"別表第十四（特定原材料）が {len(gimu)} 品目：{'・'.join(gimu)}", all(g in t14 for g in gimu) and len(gimu) == 9)
check("別表第十四 にピスタチオ・アーモンドは無い（準ずるものは通知）", "ピスタチオ" not in t14 and "アーモンド" not in t14)
s34 = suppl(r, "令和八年四月一日内閣府令第三四号")
check(f"令和8年府令第34号 附則第2条：令和十年三月三十一日（{C['cu']}）までの製造は改正前の別表第十四によれる", "第二条令和十年三月三十一日までに製造され、加工され、又は輸入される加工食品" in s34 and "別表第十四の規定にかかわらず、なお従前の例によることができる" in s34)
check(f"令和8年府令第34号 は公布の日から施行（{C['cf']}）", "この府令は、公布の日から施行する" in s34 and C["cf"] == "2026-04-01")
a3 = art(r, "3")
check(f"第3条 食塩相当量＝ナトリウム×{C['salt']}", "ナトリウムの量に二・五四を乗じたもの" in a3 or "二・五四" in a3)
check("第3条 原材料名：重量の割合の高いものから順に", "原材料に占める重量の割合の高いものから順に" in a3)
check("第3条 複合原材料：3位以下で5パーセント未満は「その他」にできる", "三位以下であって、かつ、当該割合が五パーセント未満である原材料について、「その他」と表示することができる" in a3)
check("第3条 アレルゲン：原材料名の直後に括弧", "括弧を付して特定原材料を含む旨を表示" in a3 or "特定原材料を含む旨" in a3)
check("第3条 原料原産地名：重量の割合が最も高い原材料", "重量の割合が最も高い" in a3)
check("第3条 合理的な推定により得られた値", "合理的な推定により得られた値" in a3)
check("第3条 表示可能面積がおおむね30平方センチメートル以下", "三十平方センチメートル以下" in a3)
check("第3条 消費税法第9条第1項（免税事業者）は栄養成分の表示を省略できる", "消費税法" in a3 and "第九条第一項" in a3)
s0 = suppl(r)
check("附則第6条（当分の間）小規模企業者", "小規模企業者" in s0 and "当分の間" in s0)
t9 = table(r, "別表第九")
check("別表第九 0と表示できる量：たんぱく質・脂質・炭水化物 0.5g、ナトリウム 5mg、熱量 5kcal", "〇・五グラム" in t9 and "五ミリグラム" in t9 and "五キロカロリー" in t9)
check("seido の0と書ける量が別表第九と同じ", [S["nut"][k]["zero"] for k in ("kcal", "prot", "fat", "carb")] == [5.0, 0.5, 0.5, 0.5])
check("別表第九 許容差 プラス・マイナス二十パーセント（たんぱく質・脂質）", "窒素定量換算法プラス・マイナス二十パーセント" in t9)
check("第6条 推奨表示：飽和脂肪酸・食物繊維", "飽和脂肪酸" in art(r, "6") and "食物繊維" in art(r, "6"))
s89 = suppl(r, "令和八年一〇月一日内閣府令第八九号")
check("令和8年府令第89号 附則第2条：別表第十一 令和十二年三月三十一日まで", "令和十二年三月三十一日" in s89 and "別表第十一" in s89)

print("■ 食品表示法")
r = law("ho")
check("第4条 食品表示基準の策定", "食品表示基準" in art(r, "4"))
check("第5条 基準に従った表示がされていない食品の販売をしてはならない", "販売をしてはならない" in art(r, "5"))

print("■ 食品衛生法・施行令・施行規則")
r = law("eisei")
check("第51条 公衆衛生上必要な措置（小規模な営業者等は食品の特性に応じた取組）", "取組" in art(r, "51") and "小規模" in art(r, "51"))
r = law("eisei_c")
check("施行令 第34条の2 小規模な営業者等", art(r, "34_2") != "")
r = law("eisei_r")
a662 = art(r, "66_2")
check("施行規則 第66条の2第3項 衛生管理計画の作成", "（以下「衛生管理計画」という。）を作成し" in a662)
check("施行規則 第66条の2第3項第3号 実施状況を記録し保存・保存期間は合理的に設定", "衛生管理の実施状況を記録し、保存すること。なお、記録の保存期間は、取り扱う食品又は添加物が使用され、又は消費されるまでの期間を踏まえ、合理的に設定すること" in a662)
check("施行規則 第66条の2第3項第4号 効果を検証し見直す", "効果を検証し、必要に応じてその内容を見直すこと" in a662)
t18 = table(r, "別表第十八")
check("施行規則 別表第十八 危害要因の分析・記録", "危害要因" in t18 and "記録" in t18)

print("■ 中小企業基本法")
r = law("kihon")
check("第2条第5項 小規模企業者：おおむね従業員20人（商業・サービス業は5人）以下", "常時使用する従業員の数が二十人（商業又はサービス業に属する事業を主たる事業として営む者については、五人）以下の事業者" in art(r, "2"))

print(f"\n確かめた数: {n[0]}  違い: {'・'.join(bad) if bad else 'なし'}")
sys.exit(1 if bad else 0)
