#!/usr/bin/env python3
"""e-Gov 法令API v2 から法令の全文（XML 入りの JSON）を取って outputs/egov/<法令ID>.json に置く。
  /usr/bin/python3 scripts/egov_fetch.py [法令ID ...]   （省くと khyouji が使う法令を全部）"""
import pathlib
import sys
import urllib.request

ROOT = pathlib.Path(__file__).resolve().parent.parent
OUT = ROOT / "outputs" / "egov"
LAWS = {
    "425AC0000000070": "食品表示法",
    "427M60000002010": "食品表示基準",
    "322AC0000000233": "食品衛生法",
    "323M40000100023": "食品衛生法施行規則",
    "328CO0000000229": "食品衛生法施行令",
    "338AC0000000154": "中小企業基本法",
}
UA = {"User-Agent": "khyouji-verify/0.1"}


def fetch(law_id):
    OUT.mkdir(parents=True, exist_ok=True)
    req = urllib.request.Request(f"https://laws.e-gov.go.jp/api/2/law_data/{law_id}?law_full_text_format=xml&response_format=json", headers=UA)
    (OUT / f"{law_id}.json").write_bytes(urllib.request.urlopen(req, timeout=120).read())


if __name__ == "__main__":
    for i in sys.argv[1:] or LAWS:
        try:
            fetch(i); print(i, LAWS.get(i, ""), "ok")
        except Exception as e:
            print(i, LAWS.get(i, ""), "NG", e)
