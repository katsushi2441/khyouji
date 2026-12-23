#!/usr/bin/env bash
# 配布用の zip を作る（設定の見本・説明書つき。合言葉・データ・デモの設定と見本は入れない）
set -euo pipefail
cd "$(dirname "$0")/.."
out=outputs/kurage-hyouji.zip; tmp=$(mktemp -d); d="$tmp/kurage-hyouji"
mkdir -p "$d/docs"
cp public/khyouji.php public/khyouji_seido.php public/khyouji_print.php public/khyouji_mcp.php public/khyouji_config.php.example public/khyouji-mascot.png public/.htaccess README.md LICENSE "$d/"
cp data/NOTICE.md "$d/NOTICE.md"
cp docs/01_setup.md docs/02_ai_mcp.md "$d/docs/"
for f in khyouji.php khyouji_seido.php khyouji_print.php khyouji_mcp.php; do php -l "$d/$f" >/dev/null; done
[ ! -e "$d/khyouji_config.php" ] && [ ! -e "$d/khyouji_data" ] && [ ! -e "$d/demo_seed" ] || { echo "設定かデータが混ざった。止める" >&2; exit 1; }
if find "$d" -name '*.sqlite*' | grep -q .; then echo "データベースが混ざった。止める" >&2; exit 1; fi
if grep -rqE 'sk-[A-Za-z0-9]{20}|KHY_API_TOKEN'"'"', *'"'"'[0-9a-f]{16}' "$d"; then echo "鍵らしい文字がある。止める" >&2; exit 1; fi
rm -f "$out"; (cd "$tmp" && zip -qr - kurage-hyouji) > "$out"; rm -rf "$tmp"
unzip -l "$out" | tail -3
