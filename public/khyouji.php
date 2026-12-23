<?php
/**
 * Kurage 食品表示台帳（khyouji）
 *
 * 食品を製造する会社が、取引先（菓子店・飲食店・農園・自社の店など）から預かった商品の食品表示の「案」と、衛生管理（HACCP の考え方を取り入れた衛生管理）の記録を作るための台帳。
 * 原材料（規格書で確かめたアレルゲン・栄養成分の値・原産地）を登録し、商品の配合（何 g ずつ使うか）を入れると、
 * 重量の順の原材料名・添加物・アレルゲン（特定原材料9品目と準ずるもの20品目）・栄養成分表示（最小表示の位・0と表示できる量）・対象原材料の原産地を並べた表示の案を作る。
 * 取引先が確認した版を残し、確認のあとに配合や原材料が変わったら知らせる。カシューナッツ（2026-04-01 に特定原材料へ・経過措置 2028-03-31 まで）の切り替えの漏れも一覧にする。
 * 表示の案は入れた記録から機械的に組み立てた「案」で、法令に適合することを保証するものではない。最終判断は表示内容に責任を有する事業者が行う。
 *
 *   ?p=            ホーム          ?p=clients 取引先     ?p=client&id= 取引先（商品・衛生管理）
 *   ?p=ingredients 原材料          ?p=ing&id= 原材料     ?p=ing_csv 原材料の CSV の取り込み
 *   ?p=products    商品            ?p=product&id= 商品（表示の案・確かめること・確認の記録）   ?p=recipe&id= 配合
 *   ?p=haccp&client= 衛生管理の記録（月）  ?p=due 確かめることの一覧   ?p=rules 決まりと出どころ
 *
 * 置くもの: khyouji.php / khyouji_seido.php / khyouji_print.php / khyouji-mascot.png / khyouji_config.php
 * データ : khyouji_data/（SQLite。初回に .htaccess で外から読めないようにする）
 * 必要  : PHP 8.1 以上・PDO SQLite・mbstring
 *
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
require __DIR__ . '/khyouji_seido.php';
require __DIR__ . '/khyouji_print.php';
define('KHY_HOME', PHP_SAPI === 'cli' && !getenv('KHY_WEB_TEST') ? __DIR__ : dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? __FILE__)));
if (is_file(KHY_HOME . '/khyouji_config.php')) require KHY_HOME . '/khyouji_config.php';
function khy_def(string $k, $v): void { if (!defined($k)) define($k, $v); }
khy_def('KHY_ORG_NAME', '株式会社サンプル食品');   // 画面と印刷に出す会社の名前（表示の案を作った会社）
khy_def('KHY_ORG_ADDR', '');                         // 製造者の住所の初めの値（商品ごとに変えられる）
khy_def('KHY_ORG_TEL', '');                          // 印刷に出す電話番号
khy_def('KHY_PASS', '');                             // 入る合言葉（空のままでは入れない。デモを除く）
khy_def('KHY_DATA_DIR', KHY_HOME . '/khyouji_data');
khy_def('KHY_DEMO', false);                          // デモ（訪問者ごとに別のデータを作り、2日で消す）
khy_def('KHY_API_TOKEN', '');                        // AI（MCP）の窓口の合言葉（空なら窓口は閉じている）
khy_def('KHY_BRAND_COLOR', '#1f7a4d');
const KHY_NAME = 'Kurage 食品表示台帳';

/* ================= 共通 ================= */
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function khy_self(): string { return strtok((string)($_SERVER['REQUEST_URI'] ?? '/khyouji.php'), '?'); }
function khy_u(string $p = '', array $q = array()): string { $q = ($p !== '' ? array('p' => $p) : array()) + $q; return khy_self() . ($q ? '?' . http_build_query($q) : ''); }
function khy_https(): bool { return isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'; }
function khy_now(): string { return date('Y-m-d H:i:s'); }
function khy_today(): string { return defined('KHY_TODAY') ? KHY_TODAY : date('Y-m-d'); }
/** 日付の入力を Y-m-d にする（2026-04-01・2026/4/1・2026年4月1日・令和8年4月1日・20260401）。読めなければ ''。 */
function khy_date(string $s): string
{
    $s = trim(mb_convert_kana($s, 'as', 'UTF-8'));
    if ($s === '') return '';
    $era = array('令和' => 2018, 'R' => 2018, '平成' => 1988, 'H' => 1988);
    if (preg_match('/^(令和|平成|R|H)\s*(\d{1,2}|元)\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})/u', $s, $m)) { $y = ($m[2] === '元' ? 1 : (int)$m[2]) + $era[$m[1]]; $mo = (int)$m[3]; $d = (int)$m[4]; }
    elseif (preg_match('/^(\d{4})\s*[年.\/-]\s*(\d{1,2})\s*[月.\/-]\s*(\d{1,2})/u', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    elseif (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $s, $m)) { $y = (int)$m[1]; $mo = (int)$m[2]; $d = (int)$m[3]; }
    else return '';
    return checkdate($mo, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $mo, $d) : '';
}
function khy_ym(string $s): string { $s = trim(mb_convert_kana($s, 'as', 'UTF-8')); if (preg_match('/^(\d{4})[-\/年](\d{1,2})/u', $s, $m) && (int)$m[2] >= 1 && (int)$m[2] <= 12) return sprintf('%04d-%02d', (int)$m[1], (int)$m[2]); return ''; }
function khy_wareki(string $ymd): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return $ymd;
    $y = (int)$m[1]; $md = (int)$m[2] . '月' . (int)$m[3] . '日';
    if ($ymd >= '2019-05-01') return '令和' . ($y - 2018 === 1 ? '元' : $y - 2018) . '年' . $md;
    return '平成' . ($y - 1988 === 1 ? '元' : $y - 1988) . '年' . $md;
}
function khy_days(string $from, string $to): int { return (int)round((strtotime($to . ' 12:00') - strtotime($from . ' 12:00')) / 86400); }
function khy_add_days(string $ymd, int $n): string { return $ymd === '' ? '' : date('Y-m-d', strtotime($ymd . ' 12:00 ' . ($n >= 0 ? '+' : '') . $n . ' days')); }
function khy_add_months(string $ymd, int $months): string
{
    if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $ymd, $m)) return '';
    $t = (int)$m[2] - 1 + $months; $y = (int)$m[1] + intdiv($t, 12); $t %= 12; if ($t < 0) { $t += 12; $y--; }
    $mo = $t + 1; $d = min((int)$m[3], (int)date('t', mktime(0, 0, 0, $mo, 1, $y)));
    return sprintf('%04d-%02d-%02d', $y, $mo, $d);
}
function khy_num(string $s): ?float { $s = str_replace(array(',', ' ', 'g', 'ｇ', 'kcal', 'mg'), '', mb_convert_kana(trim($s), 'as', 'UTF-8')); return is_numeric($s) ? (float)$s : null; }
function khy_fmt(?float $n, int $dec = 1): string { if ($n === null) return ''; $s = number_format($n, $dec, '.', ','); return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s; }
function khy_join(array $a, string $sep = '・'): string { return implode($sep, array_values(array_filter(array_map('trim', array_map('strval', $a)), fn($x) => $x !== ''))); }

/* ================= 入力欄の決まり ================= */
/** k=列 l=見出し t=text|date|select|textarea|check|client|num o=選ぶ欄 ph=例 w=幅（1=全幅・2=半分・3=3分の1） req=必須 help=説明 g=見出し */
function khy_spec(string $t): array
{
    $pref = array('' => '（選ぶ）'); foreach (khy_prefs() as $p) $pref[$p] = $p;
    $S = array(
        'client' => array(
            array('k' => 'name', 'l' => '取引先の名前', 'req' => 1, 'ph' => '例：株式会社〇〇・〇〇菓子店', 'w' => 2), array('k' => 'kana', 'l' => 'ふりがな', 'w' => 3), array('k' => 'person', 'l' => '担当の人', 'w' => 3),
            array('k' => 'tel', 'l' => '電話番号', 'w' => 3), array('k' => 'email', 'l' => 'メール', 'w' => 3), array('k' => 'pref', 'l' => '都道府県', 't' => 'select', 'o' => $pref, 'w' => 3),
            array('k' => 'address', 'l' => '住所', 'w' => 1),
            array('g' => '表示に載せる名前（食品関連事業者）', 'k' => 'label_name', 'l' => '表示内容に責任を有する者の名前', 'ph' => '例：販売者 株式会社〇〇', 'w' => 2, 'help' => '取引先が販売者として表示に載るときに入れます。空なら製造者（自社）だけを載せます'),
            array('k' => 'label_addr', 'l' => 'その住所', 'w' => 2),
            array('k' => 'small', 'l' => '消費税の免税事業者か、小規模企業者（おおむね従業員20人以下・商業とサービス業は5人以下）', 't' => 'check', 'w' => 1, 'help' => '栄養成分表示を省略できる場合の目安に使います（食品表示基準 第3条第3項・附則 第6条）。取引先から聞いたことを入れてください'),
            array('k' => 'note', 'l' => 'メモ', 't' => 'textarea', 'w' => 1),
        ),
        'ing' => array(
            array('k' => 'name', 'l' => '表示に使う名前', 'req' => 1, 'ph' => '例：小麦粉・バター・乳化剤', 'w' => 2, 'help' => '添加物は「着色料（カラメル）」のように、表示する形で入れます'), array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => khy_ing_kinds(), 'w' => 3), array('k' => 'supplier', 'l' => '仕入先', 'w' => 3),
            array('k' => 'sub', 'l' => '複合原材料の中身（重量の順）', 'ph' => '例：砂糖、カカオマス、全粉乳、ココアバター', 'w' => 1, 'help' => '2種類以上の原材料からなる原材料（チョコレート・マーガリンなど）は、規格書の中身を重量の順に入れると括弧で表示します（第3条第1項の表 原材料名 1の二）'),
            array('g' => '原産地（対象原材料になったとき＝商品でいちばん重いとき）', 'k' => 'origin_kind', 'l' => '書き方', 't' => 'select', 'o' => khy_origin_kinds(), 'w' => 3), array('k' => 'origin', 'l' => '原産地・製造地', 'ph' => '例：国産／アメリカ／国内製造', 'w' => 3),
            array('k' => 'spec_on', 'l' => '規格書の日付', 't' => 'date', 'w' => 3, 'help' => '仕入先の規格書（アレルゲン・原産地・成分）の版の日付'),
            array('g' => 'アレルゲン', 'k' => 'allergen_ok', 'l' => '規格書でアレルゲン（特定原材料と準ずるもの）を確かめた', 't' => 'check', 'w' => 1, 'help' => '何も含まない原材料も、確かめたら印を付けます。印のない原材料は「確かめること」に出ます'),
            array('g' => '栄養成分（100g 当たり）', 'k' => 'kcal', 'l' => '熱量（kcal）', 't' => 'num', 'w' => 3), array('k' => 'prot', 'l' => 'たんぱく質（g）', 't' => 'num', 'w' => 3), array('k' => 'fat', 'l' => '脂質（g）', 't' => 'num', 'w' => 3),
            array('k' => 'carb', 'l' => '炭水化物（g）', 't' => 'num', 'w' => 3), array('k' => 'na_mg', 'l' => 'ナトリウム（mg）', 't' => 'num', 'w' => 3, 'help' => '食塩相当量（g）しか無いときは、×1000÷2.54 で mg にします'), array('k' => 'nut_src', 'l' => '値の出どころ', 'ph' => '例：日本食品標準成分表（八訂）・規格書・分析値', 'w' => 3),
            array('k' => 'note', 'l' => 'メモ', 't' => 'textarea', 'w' => 1),
        ),
        'product' => array(
            array('k' => 'client_id', 'l' => '取引先', 't' => 'client', 'req' => 1, 'w' => 3), array('k' => 'title', 'l' => '商品名', 'req' => 1, 'ph' => '例：くるみクッキー', 'w' => 3), array('k' => 'status', 'l' => '状態', 't' => 'select', 'o' => khy_status_list(), 'w' => 3),
            array('g' => '表示の項目', 'k' => 'name', 'l' => '名称（内容を表す一般的な名称）', 'ph' => '例：焼菓子', 'w' => 3), array('k' => 'content', 'l' => '内容量', 'ph' => '例：6枚・120g', 'w' => 3), array('k' => 'hozon', 'l' => '保存方法', 'ph' => '例：直射日光・高温多湿を避けて保存してください', 'w' => 3),
            array('k' => 'kigen_kind', 'l' => '期限', 't' => 'select', 'o' => array('' => '（選ぶ）') + khy_kigen_kinds(), 'w' => 3), array('k' => 'kigen_days', 'l' => '製造日から何日', 't' => 'num', 'w' => 3, 'help' => '保存試験などで決めた日数。表示の案には「欄外に記載」と出します'), array('k' => 'kigen_place', 'l' => '期限の書き場所', 'ph' => '例：欄外に記載', 'w' => 3),
            array('k' => 'maker_name', 'l' => '製造者の名前', 'ph' => '空なら自社の名前', 'w' => 2), array('k' => 'maker_addr', 'l' => '製造者の住所', 'ph' => '空なら自社の住所', 'w' => 2),
            array('k' => 'allergen_mode', 'l' => 'アレルゲンの書き方', 't' => 'select', 'o' => array('kobetsu' => '個別表示（原則）', 'ikkatsu' => '一括表示（例外）'), 'w' => 3), array('k' => 'tenka_mode', 'l' => '添加物の書き方', 't' => 'select', 'o' => array('col' => '添加物の欄に分ける', 'slash' => '原材料名の欄に「／」で続ける'), 'w' => 3),
            array('k' => 'small_area', 'l' => '表示できる面積がおおむね30cm²以下', 't' => 'check', 'w' => 3),
            array('g' => '栄養成分表示', 'k' => 'unit_g', 'l' => '食品単位の重さ（g）', 't' => 'num', 'ph' => '空なら100g当たり', 'w' => 3), array('k' => 'unit_label', 'l' => '食品単位の名前', 'ph' => '例：1枚・1個', 'w' => 3), array('k' => 'yield_g', 'l' => '仕上がりの重さ（g）', 't' => 'num', 'w' => 3, 'help' => '焼く・煮るで重さが変わるときに入れます（配合1回分の出来上がり）。空なら配合の合計'),
            array('k' => 'nut_note', 'l' => '推定値である旨の文言', 'ph' => 'この表示値は、目安です。', 'w' => 2, 'help' => '計算で出した値は「推定値」か「この表示値は、目安です。」を栄養成分表示の近くに書き、根拠資料を保管します（ガイドライン 第6版）'),
            array('k' => 'seller', 'l' => '販売する者', 't' => 'select', 'o' => khy_sellers(), 'w' => 2),
            array('k' => 'note', 'l' => 'メモ', 't' => 'textarea', 'w' => 1),
        ),
        'hitem' => array(
            array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => khy_haccp_kinds(), 'w' => 3), array('k' => 'name', 'l' => '項目', 'req' => 1, 'ph' => '例：冷蔵庫の温度の確認', 'w' => 3), array('k' => 'sort', 'l' => '並び', 't' => 'num', 'w' => 3),
            array('k' => 'when', 'l' => 'いつ', 'ph' => '例：始業前', 'w' => 3), array('k' => 'how', 'l' => 'どのように', 'ph' => '例：温度計で10℃以下を見る', 'w' => 3), array('k' => 'ng', 'l' => '問題があったとき', 'w' => 3),
        ),
    );
    return $S[$t];
}

/* ================= データの置き場 ================= */
function khy_sandbox(): string
{
    static $id = null;
    if ($id !== null) return $id;
    $id = '';
    if (!KHY_DEMO) return $id;
    $c = (string)($_COOKIE['khy_d'] ?? '');
    if (preg_match('/^[a-f0-9]{16}$/', $c) && is_dir(KHY_DATA_DIR . '/demo/' . $c)) $id = $c;
    elseif (preg_match('/bot|crawl|spider|slurp|preview|fetch|curl|python|http|monitor/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot'))) return $id = '0000000000000000';
    else $id = bin2hex(random_bytes(8));
    if ($id !== $c && PHP_SAPI !== 'cli') setcookie('khy_d', $id, array('expires' => time() + 86400 * 2, 'path' => rtrim(str_replace('\\', '/', dirname(khy_self())), '/') . '/', 'secure' => khy_https(), 'httponly' => true, 'samesite' => 'Lax'));
    return $id;
}
function khy_dir(): string
{
    $d = KHY_DATA_DIR . (KHY_DEMO ? '/demo/' . khy_sandbox() : '');
    if (!is_dir($d)) { mkdir($d, 0700, true); if (KHY_DEMO) khy_demo_sweep(); }
    if (!is_file(KHY_DATA_DIR . '/.htaccess')) @file_put_contents(KHY_DATA_DIR . '/.htaccess', "Require all denied\n");
    return $d;
}
function khy_rmtree(string $d): void { foreach (glob($d . '/{,.}[!.,!..]*', GLOB_BRACE) ?: array() as $f) is_dir($f) ? khy_rmtree($f) : @unlink($f); @rmdir($d); }
function khy_demo_sweep(): void { foreach (glob(KHY_DATA_DIR . '/demo/*', GLOB_ONLYDIR) ?: array() as $d) if (filemtime($d) < time() - 86400 * 2) khy_rmtree($d); }
function khy_ensure_table(PDO $db, string $table, array $spec, string $extra): void
{
    $db->exec('CREATE TABLE IF NOT EXISTS ' . $table . ' (id INTEGER PRIMARY KEY AUTOINCREMENT, created_at TEXT, updated_at TEXT' . ($extra !== '' ? ', ' . $extra : '') . ')');
    $have = array_column($db->query('PRAGMA table_info(' . $table . ')')->fetchAll(), 'name');
    foreach ($spec as $f) {
        if (in_array($f['k'], $have, true)) continue;
        $t = $f['t'] ?? 'text';
        $db->exec('ALTER TABLE ' . $table . ' ADD COLUMN "' . $f['k'] . '" ' . (in_array($t, array('check', 'client'), true) ? 'INTEGER' : "TEXT NOT NULL DEFAULT ''"));
    }
}
function khy_db(): PDO
{
    static $db = null;
    if ($db) return $db;
    $path = khy_dir() . '/khyouji.sqlite'; $new = !is_file($path);
    $db = new PDO('sqlite:' . $path, null, null, array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC));
    $db->exec('PRAGMA journal_mode=' . (KHY_DEMO ? 'DELETE' : 'WAL') . '; PRAGMA busy_timeout=5000; PRAGMA foreign_keys=ON;');
    $db->exec('CREATE TABLE IF NOT EXISTS settings (k TEXT PRIMARY KEY, v TEXT)');
    khy_ensure_table($db, 'clients', khy_spec('client'), '');
    khy_ensure_table($db, 'ingredients', khy_spec('ing'), "allergens TEXT NOT NULL DEFAULT '[]', status TEXT NOT NULL DEFAULT '', draft_by TEXT NOT NULL DEFAULT ''");
    khy_ensure_table($db, 'products', khy_spec('product'), "contam TEXT NOT NULL DEFAULT '[]', recipe_at TEXT NOT NULL DEFAULT ''");
    $db->exec("CREATE TABLE IF NOT EXISTS recipe (id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE, ingredient_id INTEGER NOT NULL REFERENCES ingredients(id), grams REAL NOT NULL, sort INTEGER NOT NULL DEFAULT 0)");
    $db->exec("CREATE TABLE IF NOT EXISTS versions (id INTEGER PRIMARY KEY AUTOINCREMENT, product_id INTEGER NOT NULL REFERENCES products(id) ON DELETE CASCADE, ver INTEGER NOT NULL, label TEXT NOT NULL, hash TEXT NOT NULL, approved_on TEXT NOT NULL, approved_by TEXT NOT NULL DEFAULT '', note TEXT NOT NULL DEFAULT '', created_at TEXT, updated_at TEXT)");
    khy_ensure_table($db, 'haccp_items', khy_spec('hitem'), 'client_id INTEGER NOT NULL REFERENCES clients(id) ON DELETE CASCADE');
    $db->exec("CREATE TABLE IF NOT EXISTS haccp_records (id INTEGER PRIMARY KEY AUTOINCREMENT, item_id INTEGER NOT NULL REFERENCES haccp_items(id) ON DELETE CASCADE, day TEXT NOT NULL, result TEXT NOT NULL DEFAULT '', value TEXT NOT NULL DEFAULT '', action TEXT NOT NULL DEFAULT '', checker TEXT NOT NULL DEFAULT '', created_at TEXT, updated_at TEXT, UNIQUE(item_id, day))");
    $db->exec('CREATE INDEX IF NOT EXISTS p_c ON products(client_id); CREATE INDEX IF NOT EXISTS r_p ON recipe(product_id); CREATE INDEX IF NOT EXISTS r_i ON recipe(ingredient_id); CREATE INDEX IF NOT EXISTS v_p ON versions(product_id); CREATE INDEX IF NOT EXISTS hi_c ON haccp_items(client_id)');
    if ($new && KHY_DEMO) khy_demo_seed($db);
    if (KHY_DEMO) @touch(khy_dir());
    return $db;
}
function khy_one(string $sql, array $a = array()): ?array { $s = khy_db()->prepare($sql); $s->execute($a); return $s->fetch() ?: null; }
function khy_all(string $sql, array $a = array()): array { $s = khy_db()->prepare($sql); $s->execute($a); return $s->fetchAll(); }
function khy_exec(string $sql, array $a = array()): void { khy_db()->prepare($sql)->execute($a); }
function khy_set(string $k, ?string $v = null): string
{
    if ($v !== null) { khy_exec('INSERT INTO settings (k, v) VALUES (?, ?) ON CONFLICT(k) DO UPDATE SET v = excluded.v', array($k, $v)); return $v; }
    return (string)(khy_one('SELECT v FROM settings WHERE k = ?', array($k))['v'] ?? '');
}
/** 会社で決める値（法令の値ではない）：規格書を見直す月数・衛生管理の記録の抜けを見る日数。 */
function khy_conf(string $what): int { $d = array('spec' => 12, 'haccp' => 7); $v = (int)khy_set('conf_' . $what); return $v > 0 ? $v : $d[$what]; }
function khy_insert(string $table, array $v): int
{
    $v += array('created_at' => khy_now(), 'updated_at' => khy_now());
    khy_exec('INSERT INTO ' . $table . ' (' . implode(', ', array_map(fn($k) => '"' . $k . '"', array_keys($v))) . ') VALUES (' . implode(', ', array_fill(0, count($v), '?')) . ')', array_values($v));
    return (int)khy_db()->lastInsertId();
}
function khy_update(string $table, int $id, array $v): void
{
    $v['updated_at'] = khy_now();
    khy_exec('UPDATE ' . $table . ' SET ' . implode(', ', array_map(fn($k) => '"' . $k . '" = ?', array_keys($v))) . ' WHERE id = ?', array_merge(array_values($v), array($id)));
}
function khy_get(string $table, int $id): ?array { return $id ? khy_one('SELECT * FROM ' . $table . ' WHERE id = ?', array($id)) : null; }
function khy_cname(?int $id): string { static $c = array(); if (!$id) return ''; if (!isset($c[$id])) $c[$id] = (string)(khy_get('clients', $id)['name'] ?? ''); return $c[$id]; }
function khy_pname(array $p): string { return khy_cname((int)$p['client_id']) . '・' . $p['title']; }

/* ================= 原材料・配合・表示の案 ================= */
function khy_ing_allergens(array $i): array { $a = json_decode((string)$i['allergens'], true); return is_array($a) ? array_values(array_intersect(array_keys(khy_allergens()), $a)) : array(); }
/** 配合の行（原材料をつないだもの）。重量の重い順。 */
function khy_recipe(int $pid): array
{
    return khy_all('SELECT r.id rid, r.ingredient_id, r.grams, r.sort, i.* FROM recipe r JOIN ingredients i ON i.id = r.ingredient_id WHERE r.product_id = ? ORDER BY r.grams DESC, r.sort, r.id', array($pid));
}
/** 代替表記（ハンドブックの表に載っているもの）と、名前に入っていれば「含む」を省ける言葉。卵白・卵黄は省けない。乳は「乳」の字では見ない（乳化剤・乳酸があるため）。 */
function khy_alias(string $k): array
{
    $a = array('ebi' => array('えび', '海老', 'エビ'), 'kani' => array('かに', '蟹', 'カニ'), 'kurumi' => array('くるみ', 'クルミ'), 'komugi' => array('小麦', 'こむぎ', 'コムギ'), 'soba' => array('そば', 'ソバ'),
        'tamago' => array('卵', '玉子', 'たまご', 'タマゴ', 'エッグ'), 'nyu' => array('牛乳', '生乳', '粉乳', '乳糖', '乳たんぱく', '濃縮乳', 'れん乳', '練乳'), 'rakkasei' => array('落花生', 'ピーナッツ'), 'cashew' => array('カシューナッツ'),
        'almond' => array('アーモンド'), 'awabi' => array('あわび', 'アワビ'), 'ika' => array('いか', 'イカ'), 'ikura' => array('いくら', 'イクラ', 'すじこ', 'スジコ'), 'orange' => array('オレンジ'), 'kiwi' => array('キウイ', 'キウィ', 'キーウィ'),
        'gyuniku' => array('牛肉', '牛', 'ビーフ'), 'goma' => array('ごま', 'ゴマ', '胡麻'), 'sake' => array('さけ', '鮭', 'サケ', 'サーモン', 'しゃけ', 'シャケ'), 'saba' => array('さば', '鯖', 'サバ'), 'daizu' => array('大豆', 'だいず', 'ダイズ'),
        'toriniku' => array('鶏肉', 'とり肉', '鳥肉', 'チキン', '鶏'), 'banana' => array('バナナ', 'ばなな'), 'pistachio' => array('ピスタチオ'), 'butaniku' => array('豚肉', '豚', 'ポーク'), 'macadamia' => array('マカダミア', 'マカデミア'),
        'momo' => array('もも', 'モモ', '桃', 'ピーチ'), 'yamaimo' => array('やまいも', '山芋', 'ヤマイモ', '山いも'), 'ringo' => array('りんご', 'リンゴ', 'アップル'), 'gelatin' => array('ゼラチン'));
    return $a[$k] ?? array(khy_allergen_name($k));
}
function khy_name_shows(string $name, string $k): bool
{
    if ($k === 'tamago' && preg_match('/卵白|卵黄/u', $name) && !preg_match('/鶏卵|全卵/u', $name)) return false;
    foreach (khy_alias($k) as $w) if (mb_strpos($name, $w) !== false) return true;
    return false;
}
/** 「含む」の書き方の名前（乳は「乳成分」、添加物の「由来」は「乳」）。 */
function khy_fukumu_name(string $k, bool $tenka = false): string { return $k === 'nyu' ? ($tenka ? '乳' : '乳成分') : khy_allergen_name($k); }
/** 配合と原材料の中身から指紋を作る（取引先の確認のあとに変わったかを見る）。 */
function khy_recipe_hash(int $pid): string
{
    $p = khy_get('products', $pid); $parts = array();
    foreach (khy_recipe($pid) as $r) $parts[] = array($r['ingredient_id'], round((float)$r['grams'], 3), $r['name'], $r['kind'], $r['sub'], $r['allergens'], $r['origin_kind'], $r['origin'], $r['kcal'], $r['prot'], $r['fat'], $r['carb'], $r['na_mg']);
    $keys = array('name', 'content', 'hozon', 'kigen_kind', 'kigen_days', 'maker_name', 'maker_addr', 'allergen_mode', 'tenka_mode', 'unit_g', 'yield_g', 'contam');
    foreach ($keys as $k) $parts[] = (string)($p[$k] ?? '');
    return substr(hash('sha256', json_encode($parts, JSON_UNESCAPED_UNICODE)), 0, 16);
}
/**
 * 表示の案を組み立てる。戻り値：
 *  rows（名称・原材料名・添加物・内容量・期限・保存方法・製造者 など [見出し, 文字]）、allergens（含むもの key）、gimu／rec（名前）、
 *  nut（[label, 文字, 単位]）、nut_head（「100g当たり」など）、nut_ok（全部の原材料に値がある）、per100（100g当たりの値）、total（配合の合計 g）、yield（仕上がり g）、contam（注意喚起の文）、checks（確かめること）
 */
function khy_label(array $p): array
{
    $lines = khy_recipe((int)$p['id']); $total = 0.0; foreach ($lines as $l) $total += (float)$l['grams'];
    $gen = array_values(array_filter($lines, fn($l) => $l['kind'] !== 'tenka')); $ten = array_values(array_filter($lines, fn($l) => $l['kind'] === 'tenka'));
    $ikkatsu = $p['allergen_mode'] === 'ikkatsu'; $shown = array(); $all = array(); $genA = array(); $tenA = array();
    $gparts = array();
    foreach ($gen as $n => $l) {
        $d = (string)$l['name']; $inner = array();
        if ($l['sub'] !== '') $inner[] = trim((string)$l['sub']);
        if ($n === 0 && $l['origin_kind'] !== '' && $l['origin'] !== '') $inner[] = trim((string)$l['origin']);
        $new = array();
        foreach (khy_ing_allergens($l) as $k) {
            $all[$k] = true; $genA[$k] = true;
            if (isset($shown[$k])) continue;
            $shown[$k] = true;
            if (!$ikkatsu && !khy_name_shows($d . ' ' . (string)$l['sub'], $k)) $new[] = khy_fukumu_name($k);
        }
        if ($new) $inner[] = ($l['sub'] !== '' ? '一部に' : '') . implode('・', $new) . 'を含む';
        $gparts[] = $d . ($inner ? '（' . implode('、', $inner) . '）' : '');
    }
    $tparts = array();
    foreach ($ten as $l) {
        $d = (string)$l['name']; $new = array();
        foreach (khy_ing_allergens($l) as $k) {
            $all[$k] = true; $tenA[$k] = true;
            if (isset($shown[$k])) continue;
            $shown[$k] = true;
            if (!$ikkatsu) $new[] = khy_fukumu_name($k, true);
        }
        if ($new) { $add = implode('・', $new) . '由来'; $d = str_ends_with($d, '）') ? mb_substr($d, 0, -1) . '：' . $add . '）' : $d . '（' . $add . '）'; }
        $tparts[] = $d;
    }
    $order = array_keys(khy_allergens());
    $sortk = function (array $ks) use ($order) { $ks = array_keys($ks); usort($ks, fn($a, $b) => array_search($a, $order, true) <=> array_search($b, $order, true)); return $ks; };
    $genzai = implode('、', $gparts); $tenka = implode('、', $tparts);
    $slash = $p['tenka_mode'] === 'slash';
    if ($ikkatsu) {
        $names = fn(array $ks) => implode('・', array_map(fn($k) => khy_fukumu_name($k), $ks));
        if ($slash) { if ($all) { $fk = '（一部に' . $names($sortk($all)) . 'を含む）'; if ($tenka !== '') $tenka .= '、' . $fk; else $genzai .= '、' . $fk; } }
        else { if ($genA) $genzai .= '、（一部に' . $names($sortk($genA)) . 'を含む）'; if ($tenA) $tenka .= '、（一部に' . $names($sortk($tenA)) . 'を含む）'; }
    }
    $c = khy_get('clients', (int)$p['client_id']) ?: array('label_name' => '', 'label_addr' => '', 'small' => 0, 'name' => '');
    $maker = trim((string)$p['maker_name']) !== '' ? (string)$p['maker_name'] : KHY_ORG_NAME; $maddr = trim((string)$p['maker_addr']) !== '' ? (string)$p['maker_addr'] : KHY_ORG_ADDR;
    $rows = array(array('名称', (string)$p['name']));
    if ($slash) $rows[] = array('原材料名', $genzai . ($tenka !== '' ? '／' . $tenka : ''));
    else { $rows[] = array('原材料名', $genzai); if ($tenka !== '') $rows[] = array('添加物', $tenka); }
    $rows[] = array('内容量', (string)$p['content']);
    if ($p['kigen_kind'] !== '') $rows[] = array(khy_kigen_kinds()[$p['kigen_kind']], $p['kigen_place'] !== '' ? (string)$p['kigen_place'] : '欄外に記載');
    $rows[] = array('保存方法', (string)$p['hozon']);
    if (trim((string)$c['label_name']) !== '') { $rows[] = array('販売者', trim($c['label_name'] . ' ' . $c['label_addr'])); $rows[] = array('製造者', trim($maker . ' ' . $maddr)); }
    else $rows[] = array('製造者', trim($maker . ' ' . $maddr));
    // 栄養成分
    $yield = khy_num((string)$p['yield_g']) ?: $total; $sum = array('kcal' => 0.0, 'prot' => 0.0, 'fat' => 0.0, 'carb' => 0.0, 'na' => 0.0); $miss = array();
    foreach ($lines as $l) {
        $g = (float)$l['grams'];
        foreach (array('kcal', 'prot', 'fat', 'carb', 'na_mg') as $k) { $v = khy_num((string)$l[$k]); if ($v === null) { $miss[$l['name']] = true; continue; } $sum[$k === 'na_mg' ? 'na' : $k] += $g * $v / 100; }
    }
    $per100 = array(); foreach (array('kcal', 'prot', 'fat', 'carb') as $k) $per100[$k] = $yield > 0 ? $sum[$k] / $yield * 100 : 0.0;
    $per100['salt'] = $yield > 0 ? $sum['na'] / $yield * 100 * KHY_SALT_FACTOR / 1000 : 0.0;
    $ug = khy_num((string)$p['unit_g']); $unit = $ug && $ug > 0 ? $ug : 100.0;
    $nut = array(); foreach (khy_nutrients() as $k => $n) $nut[] = array($n['label'], khy_nut_text($k, $per100[$k] * $unit / 100, $per100[$k]), $n['unit']);
    $nhead = $ug && $ug > 0 ? (($p['unit_label'] !== '' ? $p['unit_label'] : '1個') . '（' . khy_fmt($ug, 1) . 'g）当たり') : '100g当たり';
    $contam = array_values(array_filter(json_decode((string)$p['contam'], true) ?: array(), fn($k) => isset(khy_allergens()[$k]) && !isset($all[$k])));
    $ctext = $contam ? '本品製造工場では' . implode('・', array_map(fn($k) => khy_fukumu_name($k), $contam)) . 'を含む製品を生産しています。' : '';
    $L = array('rows' => $rows, 'allergens' => $sortk($all), 'gimu' => array(), 'rec' => array(), 'nut' => $nut, 'nut_head' => $nhead, 'nut_ok' => !$miss && $lines, 'nut_miss' => array_keys($miss), 'per100' => $per100,
        'nut_note' => trim((string)$p['nut_note']) !== '' ? (string)$p['nut_note'] : 'この表示値は、目安です。', 'total' => $total, 'yield' => $yield, 'contam' => $ctext, 'lines' => $lines);
    foreach ($L['allergens'] as $k) $L[khy_is_gimu($k) ? 'gimu' : 'rec'][] = khy_allergen_name($k);
    $L['checks'] = khy_checks($p, $L, $c);
    return $L;
}
/** 確かめること。[lv(todo|q|info), 文, 根拠]。 */
function khy_checks(array $p, array $L, array $c): array
{
    $o = array(); $lines = $L['lines'];
    foreach (array('name' => '名称', 'content' => '内容量', 'hozon' => '保存方法', 'kigen_kind' => '期限（消費期限か賞味期限か）') as $k => $l) if (trim((string)$p[$k]) === '') $o[] = array('todo', $l . 'が空です', '食品表示基準 第3条第1項');
    if (!$lines) { $o[] = array('todo', '配合が入っていません（原材料と g を入れると表示の案ができます）', ''); return $o; }
    foreach ($lines as $l) {
        if ($l['status'] === 'draft') $o[] = array('todo', '「' . $l['name'] . '」は AI の下書きのままです。原材料の画面で確かめてください', '');
        if (!(int)$l['allergen_ok']) $o[] = array('todo', '「' . $l['name'] . '」のアレルゲンを規格書で確かめた印がありません', '第3条第2項の表 アレルゲン');
        if ($l['spec_on'] !== '' && $l['spec_on'] < khy_add_months(khy_today(), -khy_conf('spec'))) $o[] = array('q', '「' . $l['name'] . '」の規格書が ' . $l['spec_on'] . ' のものです（' . khy_conf('spec') . 'か月より前）', '会社の決まり（設定）');
        if ($l['sub'] === '' && preg_match('/チョコ|マーガリン|ショートニング|ミックス|ソース|たれ|ドレッシング|マヨネーズ|ジャム|あん|パン粉|ルウ|カレー/u', (string)$l['name']) && $L['total'] > 0 && $l['grams'] / $L['total'] >= 0.05) $o[] = array('q', '「' . $l['name'] . '」は複合原材料かもしれません。5％以上なら中身を書きます', '第3条第1項の表 原材料名 1の二');
    }
    $first = array_values(array_filter($lines, fn($l) => $l['kind'] !== 'tenka'))[0] ?? null;
    if ($first && ($first['origin_kind'] === '' || trim((string)$first['origin']) === '')) $o[] = array('todo', 'いちばん重い原材料「' . $first['name'] . '」（対象原材料）の原産地・製造地が空です', '第3条第2項の表 原料原産地名');
    if ($L['nut_miss']) $o[] = array('todo', '栄養成分の値が無い原材料：' . implode('・', $L['nut_miss']), '第3条第1項の表 栄養成分の量及び熱量');
    if (in_array('cashew', $L['allergens'], true)) {
        $v = khy_last_version((int)$p['id']); $lab = $v ? json_decode((string)$v['label'], true) : null;
        if ($v && !in_array('cashew', (array)($lab['allergens'] ?? array()), true)) $o[] = array('todo', 'カシューナッツを含みますが、取引先が確認した表示（第' . $v['ver'] . '版）に入っていません。' . KHY_CASHEW_UNTIL . ' までに製造したものまでは前の表示でよい経過措置です', '令和8年内閣府令第34号 附則 第2条');
    }
    if (in_array('pistachio', $L['allergens'], true)) $o[] = array('info', 'ピスタチオは ' . KHY_PISTACHIO_FROM . ' から特定原材料に準ずるもの（表示の推奨）です', '消費者庁 事務連絡（令和8年4月1日）');
    $v = khy_last_version((int)$p['id']);
    if ($v && $v['hash'] !== khy_recipe_hash((int)$p['id'])) $o[] = array('q', '取引先が確認した第' . $v['ver'] . '版（' . $v['approved_on'] . '）のあとに、配合・原材料・表示の項目が変わりました。表示の案を見直して確認を取り直してください', '');
    if ((int)$c['small']) $o[] = array('info', $p['seller'] === 'retail' ? '取引先は小規模の事業者ですが、小規模でない店が販売するなら、その店の販売には栄養成分表示が要ります（どちらが表示してもよい）' : '取引先が小規模の事業者で自分で販売するなら、栄養成分表示を省略できる場合があります（栄養成分の名前を表示しているときは省略できません）', '第3条第3項・附則 第6条・消費者庁の資料');
    if ((int)$p['small_area']) $o[] = array('info', '表示できる面積がおおむね30cm²以下なら、原材料名・添加物・原料原産地名・栄養成分などを省略できます。アレルゲンは省略できる項目にありません', '第3条第3項の表');
    return $o;
}
function khy_last_version(int $pid): ?array { return khy_one('SELECT * FROM versions WHERE product_id = ? ORDER BY ver DESC LIMIT 1', array($pid)); }
function khy_products(): array { return khy_all('SELECT * FROM products ORDER BY client_id, id'); }

/* ================= 一覧（確かめること） ================= */
/** 商品ごとの確かめること（todo と q があるもの）。 */
function khy_due_products(): array
{
    $o = array();
    foreach (khy_all("SELECT * FROM products WHERE status <> 'stop' ORDER BY client_id, id") as $p) { $L = khy_label($p); $c = array_values(array_filter($L['checks'], fn($x) => $x[0] !== 'info')); if ($c) $o[] = array('p' => $p, 'checks' => $c); }
    return $o;
}
function khy_due_wait(): array { return khy_all("SELECT * FROM products WHERE status = 'wait' ORDER BY updated_at"); }
/** カシューナッツの切り替え：含むのに、確認した版に入っていない商品。 */
function khy_due_cashew(): array
{
    $o = array();
    foreach (khy_all("SELECT * FROM products WHERE status <> 'stop'") as $p) {
        $has = false; foreach (khy_recipe((int)$p['id']) as $l) if (in_array('cashew', khy_ing_allergens($l), true)) $has = true;
        if (!$has) continue;
        $v = khy_last_version((int)$p['id']); $lab = $v ? json_decode((string)$v['label'], true) : null;
        if ($v && !in_array('cashew', (array)($lab['allergens'] ?? array()), true)) $o[] = array('p' => $p, 'v' => $v);   // 確認した版が無い商品は、今の表示の案にカシューナッツが入る
    }
    return $o;
}
/** 規格書の見直し（日付が設定の月数より前・日付が無い）。使っている商品の数つき。 */
function khy_due_spec(): array
{
    $lim = khy_add_months(khy_today(), -khy_conf('spec')); $o = array();
    foreach (khy_all("SELECT i.*, (SELECT COUNT(DISTINCT product_id) FROM recipe r WHERE r.ingredient_id = i.id) n FROM ingredients i WHERE i.status = '' ORDER BY i.spec_on") as $i) if ((int)$i['n'] > 0 && ($i['spec_on'] === '' || $i['spec_on'] < $lim)) $o[] = $i;
    return $o;
}
function khy_ing_drafts(): array { return khy_all("SELECT * FROM ingredients WHERE status = 'draft' ORDER BY id DESC"); }
/** 衛生管理の記録の抜け：直近 N 日（今日を除く）で、記録の無い日がある取引先。 */
function khy_due_haccp(): array
{
    $o = array(); $n = khy_conf('haccp');
    foreach (khy_all('SELECT c.* FROM clients c WHERE EXISTS (SELECT 1 FROM haccp_items i WHERE i.client_id = c.id) ORDER BY c.kana, c.name') as $c) {
        $miss = array(); $ng = 0;
        for ($i = 1; $i <= $n; $i++) {
            $d = khy_add_days(khy_today(), -$i);
            $r = khy_one('SELECT COUNT(*) n, SUM(r.result = \'ng\') ng FROM haccp_records r JOIN haccp_items i ON i.id = r.item_id WHERE i.client_id = ? AND r.day = ?', array((int)$c['id'], $d));
            if (!(int)$r['n']) $miss[] = $d; $ng += (int)$r['ng'];
        }
        if ($miss || $ng) $o[] = array('c' => $c, 'miss' => $miss, 'ng' => $ng);
    }
    return $o;
}

/* ================= 画面の共通部品 ================= */
function khy_head(string $title): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin');
    $robots = !KHY_DEMO;   // 社内に置く前提なので、デモ以外は検索に出さない
    if ($robots) header('X-Robots-Tag: noindex');
    $c = h(KHY_BRAND_COLOR);
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">'
       . ($robots ? '<meta name="robots" content="noindex">' : '') . '<meta name="color-scheme" content="light only"><meta name="theme-color" content="' . $c . '"><title>' . h($title) . '</title><style>'
       . ':root{--b:' . $c . ';--bd:#14583a;--ink:#17231c;--mut:#5b6b61;--line:#dbe7df;--paper:#f6faf7;--soft:#e6f3ea}'
       . '*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}'
       . 'body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",Meiryo,sans-serif;line-height:1.7;-webkit-text-size-adjust:100%}'
       . 'img{max-width:100%}.wrap{max-width:1140px;margin:0 auto;padding:14px}a{color:var(--bd)}'
       . 'header.top{background:#fff;border-bottom:3px solid var(--b)}header.top .wrap{display:flex;align-items:center;gap:10px;padding:9px 14px;flex-wrap:wrap}'
       . 'a.brand{display:flex;align-items:center;gap:8px;color:var(--ink);text-decoration:none;font-weight:900;font-size:16.5px;min-width:0}a.brand img{width:32px;height:36px;object-fit:contain;flex:0 0 auto}a.brand small{display:block;font-size:11px;font-weight:400;color:var(--mut);line-height:1.2}'
       . 'nav.tabs{display:flex;gap:6px;flex-wrap:wrap;margin-left:auto;align-items:center}nav.tabs a{font-size:13px;padding:5px 11px;border:1px solid var(--line);border-radius:99px;text-decoration:none;color:var(--mut);background:#fff;white-space:nowrap}nav.tabs a.on{border-color:var(--b);color:var(--bd);font-weight:800}'
       . '.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:16px;margin:12px 0;min-width:0}'
       . 'h1{font-size:21px;margin:2px 0 8px;line-height:1.4;word-break:break-word}h2{font-size:16.5px;margin:0 0 8px}h3{font-size:15px;margin:12px 0 6px}p{margin:0 0 8px}.mut{color:var(--mut);font-size:13.5px}'
       . '.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;background:var(--b);color:#fff;border:0;border-radius:12px;padding:11px 18px;font-size:15px;font-weight:800;cursor:pointer;text-decoration:none;font-family:inherit;-webkit-appearance:none}'
       . '.btn.ghost{background:#fff;color:var(--bd);border:2px solid var(--b)}.btn.gray{background:#fff;color:var(--mut);border:2px solid #cddbd2}.btn.sm{font-size:13px;padding:6px 12px;border-radius:9px}'
       . '.lv{display:inline-block;border-radius:7px;padding:1px 9px;font-size:12.5px;font-weight:900;white-space:nowrap}.lv.over,.lv.ng,.lv.todo{background:#fdeaea;color:#a11d1d;border:1px solid #eab6b6}.lv.near,.lv.q,.lv.wait,.lv.draft{background:#fff4d6;color:#7a5200;border:1px solid #ecd08a}.lv.ok,.lv.done{background:#e7f5ea;color:#1c5e2c;border:1px solid #addcb7}.lv.gray,.lv.na,.lv.info,.lv.stop{background:#eef0f2;color:#4b5563;border:1px solid #d1d5db}.lv.gimu{background:#fdeaea;color:#8a1c1c;border:1px solid #eab6b6}.lv.rec{background:#fff4d6;color:#6b4800;border:1px solid #ecd08a}'
       . 'input[type=text],input[type=password],input[type=search],input[type=file],select,textarea{width:100%;font-size:16px;font-family:inherit;border:2px solid var(--line);border-radius:11px;padding:9px 12px;background:#fff;color:var(--ink)}textarea{min-height:80px;line-height:1.7}'
       . 'label.f{display:block;font-size:13px;font-weight:800;margin:10px 0 4px}label.c{display:inline-flex;gap:6px;align-items:flex-start;margin:8px 12px 2px 0;font-size:14.5px;font-weight:700}label.c input{margin-top:6px}.req{color:#b42318}'
       . '.fg{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:0 12px}.fg>*{min-width:0}.w1{grid-column:span 6}.w2{grid-column:span 3}.w3{grid-column:span 2}.fg h3.g{grid-column:span 6;border-top:1px dashed var(--line);padding-top:10px;margin:14px 0 0;color:var(--bd)}'
       . '.grid2{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px}.grid2>*{min-width:0}.grid4{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:10px}.grid4>*{min-width:0}'
       . '.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch;max-width:100%}table{border-collapse:collapse;width:100%;font-size:13.5px}th,td{border-bottom:1px solid var(--line);padding:7px 9px;text-align:left;vertical-align:top;word-break:break-word}th{background:#edf5f0;white-space:nowrap;font-size:12.5px}td.n,th.n{text-align:right;font-variant-numeric:tabular-nums;white-space:nowrap}td.d{white-space:nowrap}'
       . 'td input[type=text]{font-size:14px;padding:5px 8px;min-width:80px}td select{font-size:14px;padding:5px 8px}'
       . 'dl.meta{display:grid;grid-template-columns:max-content minmax(0,1fr);gap:3px 14px;margin:0;font-size:13.5px}dl.meta dt{color:var(--mut)}dl.meta dd{margin:0;word-break:break-word}'
       . '.stat{background:#fff;border:1px solid var(--line);border-radius:14px;padding:12px 14px;min-width:0;display:block}.stat b{display:block;font-size:24px;line-height:1.2}.stat span{font-size:12.5px;color:var(--mut)}a.stat{text-decoration:none;color:var(--ink)}.stat b.ng{color:#a11d1d}'
       . '.note{background:#fff8e6;border:1px solid #e9c46a;color:#5e4500;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.info{background:#eaf5ee;border:1px solid #bfdcc9;color:#1d4a30;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}'
       . '.demo{background:#fff8e6;border:1px solid #e3b440;color:#6b4d00;border-radius:10px;padding:8px 12px;font-size:13px;margin:10px 0}.err{background:#fdeaea;border:1px solid #eab6b6;color:#8a2f2f;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}.ok-msg{background:#e7f5ea;border:1px solid #addcb7;color:#1c5e2c;border-radius:10px;padding:8px 12px;font-size:14px;margin:10px 0}'
       . '.bar{display:flex;gap:8px;align-items:center;flex-wrap:wrap}.bar select{width:auto;max-width:100%}.bar input[type=search]{max-width:320px}li{overflow-wrap:anywhere}'
       . 'table.lab{border:2px solid #17231c;font-size:14px}table.lab th{background:#f3f7f4;border:1px solid #17231c;width:8.5em;white-space:normal}table.lab td{border:1px solid #17231c;line-height:1.6}'
       . 'table.nut{border:2px solid #17231c;max-width:340px;font-size:14px}table.nut td,table.nut th{border-bottom:1px solid #17231c}table.nut caption{text-align:left;font-weight:800;padding:2px 0}'
       . '.alg{display:flex;flex-wrap:wrap;gap:4px 12px}.alg label.c{margin:2px 10px 2px 0;font-weight:600}'
       . 'table.mx td,table.mx th{text-align:center;padding:4px 5px;font-size:12px}table.mx td:first-child,table.mx th:first-child{text-align:left}'
       . 'details.box{background:#f7fbf8;border:1px solid var(--line);border-radius:12px;padding:10px 14px;margin:8px 0}'
       . '[hidden]{display:none!important}footer{text-align:center;font-size:12px;color:var(--mut);padding:14px 0 calc(26px + env(safe-area-inset-bottom))}footer a{color:var(--mut)}'
       . '@media(max-width:760px){.grid2{grid-template-columns:minmax(0,1fr)}.grid4{grid-template-columns:repeat(2,minmax(0,1fr))}.w2,.w3{grid-column:span 6}nav.tabs{margin-left:0;width:100%}.scroll-x>table{min-width:640px}.scroll-x>table.lab,.scroll-x>table.nut{min-width:0}}'
       . '@media print{header.top,.noprint,footer,.demo{display:none!important}body{background:#fff;font-size:10.5pt}.card{border:0;padding:0;margin:0 0 10px}.wrap{max-width:none;padding:0}th{background:#eee!important;-webkit-print-color-adjust:exact;print-color-adjust:exact}.scroll-x{overflow:visible}}'
       . '</style></head><body>';
}
function khy_top(string $on = ''): void
{
    $tabs = array('' => 'ホーム', 'clients' => '取引先', 'products' => '商品', 'ingredients' => '原材料', 'haccp' => '衛生管理', 'due' => '確かめること');
    echo '<header class="top"><div class="wrap"><a class="brand" href="' . h(khy_u()) . '"><img src="khyouji-mascot.png" width="32" height="36" alt="Kurage"><span>' . KHY_NAME . '<small>' . h(KHY_ORG_NAME) . '</small></span></a>';
    if ($on !== 'login') { echo '<nav class="tabs">'; foreach ($tabs as $p => $t) echo '<a class="' . ($p === $on ? 'on' : '') . '" href="' . h(khy_u($p)) . '">' . h($t) . '</a>'; echo '</nav>'; }
    echo '</div></header><div class="wrap">';
    if (KHY_DEMO) echo '<div class="demo">これはデモです。入っているのは架空の食品製造会社と取引先・商品・原材料の見本のデータで、あなた専用です（ほかの人には見えません）。2日たつと消えます。原材料や配合を変えて表示の案がどう変わるか、表示の案の印刷、衛生管理の記録を試せます。栄養成分の値も見本です。</div>';
}
function khy_foot(): void
{
    echo '<p class="mut noprint" style="margin-top:16px">表示の案は、入れた原材料・配合と、条文・消費者庁の資料で確かめた決まりから機械的に組み立てた<b>案</b>で、法令に適合することを保証するものではありません。最終判断は表示内容に責任を有する事業者が行います。出どころは <a href="' . h(khy_u('rules')) . '">決まりと出どころ</a> に載せています。</p>';
    echo '</div><footer>' . KHY_NAME . '　<a href="' . h(khy_u('rules')) . '">決まりと出どころ</a>';
    if (!KHY_DEMO && khy_in()) echo '　<a href="' . h(khy_u('settings')) . '">設定</a>　<a href="' . h(khy_u('logout')) . '">ログアウト</a>';
    if (KHY_DEMO) echo '　<a href="' . h(khy_u('settings')) . '">設定</a><p style="margin:6px 0">これはデモです。<a href="./#ref=khyouji-demo-foot">製品の説明を見る</a></p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script>';
    echo '</footer></body></html>';
}
function khy_csrf(): string { if (empty($_SESSION['khy_csrf'])) $_SESSION['khy_csrf'] = bin2hex(random_bytes(16)); return '<input type="hidden" name="csrf" value="' . h($_SESSION['khy_csrf']) . '">'; }
function khy_csrf_ok(): bool { return isset($_SESSION['khy_csrf'], $_POST['csrf']) && hash_equals((string)$_SESSION['khy_csrf'], (string)$_POST['csrf']); }
// ログインの印は、置いたフォルダと合言葉から作る（同じホストに複数置いても混ざらない・合言葉を変えると入り直し）
function khy_fp(): string { return hash('sha256', __DIR__ . "\0" . (string)KHY_PASS); }
function khy_in(): bool { return KHY_DEMO || (isset($_SESSION['khy_in']) && hash_equals(khy_fp(), (string)$_SESSION['khy_in'])); }
function khy_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function khy_go(string $url): void { header('Location: ' . $url); }
function khy_404(string $why = '見つかりません'): void { http_response_code(404); khy_head($why . '｜' . KHY_NAME); khy_top(''); echo '<div class="card"><h1>' . h($why) . '</h1><a class="btn" href="' . h(khy_u()) . '">はじめの画面へ</a></div>'; khy_foot(); }
function khy_msgs(string $msg, string $err): string { return ($msg !== '' ? '<div class="ok-msg">' . h($msg) . '</div>' : '') . ($err !== '' ? '<div class="err">' . h($err) . '</div>' : ''); }
function khy_tag(string $cls, string $text): string { return '<span class="lv ' . h($cls) . '">' . h($text) . '</span>'; }
function khy_status_tag(string $s): string { return khy_tag($s === 'ok' ? 'ok' : ($s === 'wait' ? 'wait' : ($s === 'stop' ? 'stop' : 'gray')), khy_status_list()[$s] ?? '作っている'); }
function khy_check_tag(string $lv): string { return khy_tag($lv, array('todo' => '直す', 'q' => '確かめる', 'info' => '案内')[$lv] ?? $lv); }
function khy_alg_tags(array $keys): string { return $keys ? implode(' ', array_map(fn($k) => khy_tag(khy_is_gimu($k) ? 'gimu' : 'rec', khy_allergen_name($k)), $keys)) : '<span class="mut">なし</span>'; }

/* ----- 欄を描く・読む ----- */
function khy_fields(array $spec, array $v): string
{
    $o = '<div class="fg">';
    foreach ($spec as $f) {
        if (!empty($f['g'])) $o .= '<h3 class="g">' . h($f['g']) . '</h3>';
        $k = $f['k']; $t = $f['t'] ?? 'text'; $val = (string)($v[$k] ?? ''); $w = 'w' . ($f['w'] ?? 2);
        $lab = h($f['l']) . (!empty($f['req']) ? ' <span class="req">*</span>' : '');
        if ($t === 'check') { $o .= '<div class="' . $w . '"><label class="c"><input type="checkbox" id="f_' . h($k) . '" name="' . h($k) . '" value="1"' . ((int)$val ? ' checked' : '') . '> <span>' . $lab . '</span></label>' . (!empty($f['help']) ? '<p class="mut" style="margin:0 0 0 24px">' . h($f['help']) . '</p>' : '') . '</div>'; continue; }
        $o .= '<div class="' . $w . '"><label class="f" for="f_' . h($k) . '">' . $lab . '</label>';
        if (in_array($t, array('select', 'client'), true)) {
            $opts = $f['o'] ?? array();
            if ($t === 'client') { $opts = array('' => '（選ぶ）'); foreach (khy_all('SELECT id, name FROM clients ORDER BY kana, name') as $x) $opts[(string)$x['id']] = $x['name']; }
            $o .= '<select id="f_' . h($k) . '" name="' . h($k) . '">'; foreach ($opts as $ok => $ot) $o .= '<option value="' . h($ok) . '"' . ((string)$ok === $val ? ' selected' : '') . '>' . h($ot) . '</option>'; $o .= '</select>';
        } elseif ($t === 'textarea') $o .= '<textarea id="f_' . h($k) . '" name="' . h($k) . '">' . h($val) . '</textarea>';
        else $o .= '<input type="text" id="f_' . h($k) . '" name="' . h($k) . '" value="' . h($val) . '"' . (!empty($f['ph']) ? ' placeholder="' . h($f['ph']) . '"' : ($t === 'date' ? ' placeholder="2026-04-01"' : '')) . ($t === 'num' ? ' inputmode="decimal"' : '') . ($t === 'date' ? ' autocomplete="off"' : '') . '>';
        if (!empty($f['help'])) $o .= '<p class="mut" style="margin:2px 0 0">' . h($f['help']) . '</p>';
        $o .= '</div>';
    }
    return $o . '</div>';
}
/** 送られた値を欄の決まりで読む。戻り値は [値, エラー]。 */
function khy_read(array $spec, array $src): array
{
    $v = array(); $err = '';
    foreach ($spec as $f) {
        $k = $f['k']; $t = $f['t'] ?? 'text';
        if ($t === 'check') { $v[$k] = !empty($src[$k]) ? 1 : 0; continue; }
        $raw = trim((string)($src[$k] ?? ''));
        if ($t === 'client') { $v[$k] = (int)$raw ?: null; if (!empty($f['req']) && !$v[$k] && !$err) $err = $f['l'] . 'を選んでください。'; continue; }
        if ($t === 'date' && $raw !== '') { $d = khy_date($raw); if ($d === '' && !$err) $err = $f['l'] . 'は 2026-04-01 のように入れてください。'; $raw = $d ?: $raw; }
        if ($t === 'num' && $raw !== '') { $n = khy_num($raw); if (($n === null || $n < 0) && !$err) $err = $f['l'] . 'は 0 以上の数で入れてください。'; $raw = $n === null ? $raw : khy_fmt($n, 3); }
        if ($t === 'select' && !array_key_exists($raw, $f['o'])) { if ($raw !== '' && !$err) $err = $f['l'] . 'の選び方が違います。'; $raw = (string)array_key_first($f['o']); }
        if (!empty($f['req']) && $raw === '' && !$err) $err = $f['l'] . ($t === 'select' ? 'を選んでください。' : 'を入れてください。');
        $v[$k] = mb_substr($raw, 0, $t === 'textarea' ? 4000 : 300);
    }
    return array($v, $err);
}
function khy_alg_boxes(string $name, array $sel): string
{
    $o = '<p class="mut" style="margin:6px 0 2px"><b>特定原材料（表示の義務）</b></p><div class="alg">';
    foreach (khy_allergens() as $k => $a) if ($a['gimu']) $o .= '<label class="c"><input type="checkbox" name="' . h($name) . '[]" value="' . h($k) . '"' . (in_array($k, $sel, true) ? ' checked' : '') . '> ' . h($a['name']) . '</label>';
    $o .= '</div><p class="mut" style="margin:6px 0 2px"><b>特定原材料に準ずるもの（表示の推奨）</b></p><div class="alg">';
    foreach (khy_allergens() as $k => $a) if (!$a['gimu']) $o .= '<label class="c"><input type="checkbox" name="' . h($name) . '[]" value="' . h($k) . '"' . (in_array($k, $sel, true) ? ' checked' : '') . '> ' . h($a['name']) . '</label>';
    return $o . '</div>';
}
function khy_read_algs(string $name): array { return array_values(array_intersect(array_keys(khy_allergens()), (array)($_POST[$name] ?? array()))); }

/* ================= 入口 ================= */
if (PHP_SAPI !== 'cli' || getenv('KHY_WEB_TEST')) {
    session_name('khyouji_' . substr(hash('sha256', __DIR__), 0, 12)); session_set_cookie_params(array('path' => rtrim(str_replace('\\', '/', dirname(khy_self())), '/') . '/', 'secure' => khy_https(), 'httponly' => true, 'samesite' => 'Lax')); session_start();
    $p = (string)($_GET['p'] ?? '');
    if (($_GET['api'] ?? '') === 'mcp') { khy_api_mcp(); exit; }
    if ($p === 'login' || !khy_in()) { khy_page_login(); exit; }
    $id = (int)($_GET['id'] ?? 0);
    switch ($p) {
        case 'settings': khy_page_settings(); break;
        case 'rules': khy_page_rules(); break;
        case 'clients': khy_page_clients(); break;
        case 'client': khy_page_client($id); break;
        case 'client_edit': khy_page_client_edit($id); break;
        case 'ingredients': khy_page_ingredients(); break;
        case 'ing': khy_page_ing($id); break;
        case 'ing_csv': khy_page_ing_csv(); break;
        case 'products': khy_page_products(); break;
        case 'product': khy_page_product($id); break;
        case 'product_edit': khy_page_product_edit($id); break;
        case 'recipe': khy_page_recipe($id); break;
        case 'approve': khy_page_approve($id); break;
        case 'haccp': khy_page_haccp(); break;
        case 'hitem': khy_page_hitem($id); break;
        case 'hday': khy_page_hday(); break;
        case 'due': khy_page_due(); break;
        case 'print': khy_page_print(); break;
        case 'csv': khy_page_csv(); break;
        case 'logout': $_SESSION = array(); khy_go(khy_u()); break;
        default: khy_page_home();
    }
}

/* ================= 画面 ================= */
function khy_page_login(): void
{
    $err = '';
    if (khy_post()) {
        if (KHY_PASS !== '' && hash_equals((string)KHY_PASS, (string)($_POST['pass'] ?? ''))) { session_regenerate_id(true); $_SESSION['khy_in'] = khy_fp(); khy_go(khy_u()); return; }
        $err = KHY_PASS === '' ? '合言葉（KHY_PASS）が設定されていません。khyouji_config.php に書いてください。' : '合言葉が違います。';
        usleep(600000);
    }
    khy_head('ログイン｜' . KHY_NAME); khy_top('login');
    echo '<div class="card" style="max-width:420px;margin:30px auto"><h1>ログイン</h1>' . ($err ? '<div class="err">' . h($err) . '</div>' : '')
       . '<form method="post"><label class="f">合言葉</label><input type="password" name="pass" autocomplete="current-password" autofocus><p style="margin-top:12px"><button class="btn">入る</button></p></form>'
       . '<p class="mut">取引先の商品の配合と表示の案が入っています。合言葉は担当の人だけに伝えてください。</p></div>';
    khy_foot();
}

function khy_page_home(): void
{
    $dp = khy_due_products(); $dw = khy_due_wait(); $dc = khy_due_cashew(); $ds = khy_due_spec(); $dd = khy_ing_drafts(); $dh = khy_due_haccp();
    khy_head('ホーム｜' . KHY_NAME); khy_top('');
    echo '<div class="card"><h1>食品表示の案と衛生管理の記録の台帳</h1><p class="mut">取引先から預かった商品の配合から、原材料名・アレルゲン・栄養成分表示・原産地を並べた表示の案を作り、取引先が確認した版を残します。衛生管理（HACCP の考え方を取り入れた衛生管理）の毎日の記録も取引先ごとに付けられます。</p>';
    if (!khy_one('SELECT id FROM products LIMIT 1')) echo '<div class="note">はじめに「原材料」で使う原材料（規格書のアレルゲン・栄養成分の値）を入れ、「取引先」を足し、その画面から商品を足して配合を入れてください。</div>';
    $st = fn(string $href, int $n, string $label, bool $bad = true) => '<a class="stat" href="' . h($href) . '"><b' . ($n && $bad ? ' class="ng"' : '') . '>' . $n . '</b><span>' . $label . '</span></a>';
    echo '<div class="grid4" style="margin-top:8px">'
       . $st(khy_u('due') . '#prod', count($dp), '直す・確かめることがある商品')
       . $st(khy_u('due') . '#cashew', count($dc), 'カシューナッツの表示の切り替えがまだの商品')
       . $st(khy_u('due') . '#wait', count($dw), '取引先の確認待ちの表示の案', false)
       . $st(khy_u('due') . '#spec', count($ds), '規格書を見直したい原材料（' . khy_conf('spec') . 'か月より前・日付なし）')
       . $st(khy_u('ingredients', array('st' => 'draft')), count($dd), 'AI の下書きの原材料（確かめ待ち）')
       . $st(khy_u('due') . '#haccp', count($dh), '衛生管理の記録に抜け・問題がある取引先（直近' . khy_conf('haccp') . '日）')
       . $st(khy_u('products'), (int)khy_one('SELECT COUNT(*) n FROM products')['n'], '商品（取引先 ' . (int)khy_one('SELECT COUNT(*) n FROM clients')['n'] . '件）', false)
       . $st(khy_u('ingredients'), (int)khy_one("SELECT COUNT(*) n FROM ingredients WHERE status = ''")['n'], '原材料', false)
       . '</div></div>';
    if ($dc) {
        echo '<div class="card"><h2>カシューナッツの表示の切り替え</h2><p class="mut">2026年4月1日にカシューナッツが特定原材料（表示の義務）になりました。' . h(KHY_CASHEW_UNTIL) . ' までに製造したものは前の表示でよい経過措置です（令和8年内閣府令第34号 附則 第2条）。</p><div class="scroll-x"><table><tr><th>商品</th><th>取引先が確認した版</th><th></th></tr>';
        foreach ($dc as $x) echo '<tr><td><a href="' . h(khy_u('product', array('id' => $x['p']['id']))) . '">' . h(khy_pname($x['p'])) . '</a></td><td>' . ($x['v'] ? '第' . (int)$x['v']['ver'] . '版（' . h($x['v']['approved_on']) . '）にカシューナッツが無い' : 'まだ確認を取っていない') . '</td><td class="noprint"><a class="btn gray sm" href="' . h(khy_u('product', array('id' => $x['p']['id']))) . '">表示の案</a></td></tr>';
        echo '</table></div></div>';
    }
    if ($dp) {
        echo '<div class="card"><div class="bar"><h2 style="margin:0">直す・確かめることがある商品</h2><span style="flex:1"></span><a class="btn gray sm" href="' . h(khy_u('due') . '#prod') . '">すべて</a></div><div class="scroll-x" style="margin-top:8px"><table><tr><th>商品</th><th>状態</th><th>確かめること</th></tr>';
        foreach (array_slice($dp, 0, 8) as $x) echo khy_due_prod_row($x);
        echo '</table></div></div>';
    }
    khy_foot();
}
function khy_due_prod_row(array $x): string
{
    return '<tr><td><a href="' . h(khy_u('product', array('id' => $x['p']['id']))) . '"><b>' . h($x['p']['title']) . '</b></a><br><span class="mut">' . h(khy_cname((int)$x['p']['client_id'])) . '</span></td><td>' . khy_status_tag((string)$x['p']['status']) . '</td><td>'
        . implode('<br>', array_map(fn($c) => khy_check_tag($c[0]) . ' ' . h($c[1]), array_slice($x['checks'], 0, 4))) . (count($x['checks']) > 4 ? '<br><span class="mut">ほか ' . (count($x['checks']) - 4) . '件</span>' : '') . '</td></tr>';
}

function khy_page_settings(): void
{
    $msg = '';
    if (khy_post() && khy_csrf_ok()) { foreach (array('spec' => 121, 'haccp' => 32) as $k => $mx) { $n = (int)($_POST['conf_' . $k] ?? 0); if ($n > 0 && $n < $mx) khy_set('conf_' . $k, (string)$n); } $msg = '保存しました。'; }
    khy_head('設定｜' . KHY_NAME); khy_top('');
    echo '<div class="card" style="max-width:720px"><h1>設定</h1>' . khy_msgs($msg, '') . '<form method="post">' . khy_csrf()
       . '<label class="f">規格書を見直す目安（何か月より前の規格書を知らせるか）</label><input type="text" name="conf_spec" value="' . khy_conf('spec') . '" inputmode="numeric"><p class="mut">初めは12か月です。仕入先の規格書の更新の決まりに合わせて決めてください（法令の値ではありません）。</p>'
       . '<label class="f">衛生管理の記録の抜けを見る日数（直近何日）</label><input type="text" name="conf_haccp" value="' . khy_conf('haccp') . '" inputmode="numeric"><p class="mut">初めは7日です。今日を除いた直近の日で、記録が1件も無い日を知らせます。</p>'
       . '<p style="margin-top:12px"><button class="btn">保存</button></p></form>'
       . '<h2 style="margin-top:18px">会社の名前・住所・合言葉・AI の窓口</h2><p class="mut">khyouji_config.php に書きます（KHY_ORG_NAME・KHY_ORG_ADDR・KHY_ORG_TEL・KHY_PASS・KHY_API_TOKEN）。</p></div>';
    khy_foot();
}

function khy_page_rules(): void
{
    khy_head('決まりと出どころ｜' . KHY_NAME); khy_top('');
    echo '<div class="card"><h1>決まりと出どころ</h1><p class="mut">e-Gov 法令API の条文と、消費者庁の公表資料で確かめたことを短くしたものです。台帳が作るのは表示の案で、法令に適合することを保証するものではありません。個別の食品の名称の基準（別表第三〜第五）・遺伝子組換え・添加物の用途名の細目などは、この台帳では扱いません。分からないときは、保健所・消費者庁・都道府県の食品表示の窓口で確かめてください。</p>';
    echo '<h2>アレルゲン（令和8年4月時点）</h2><div class="scroll-x"><table><tr><th>区分</th><th>品目</th><th>根拠</th></tr>'
       . '<tr><td>特定原材料（表示の義務）</td><td>' . h(implode('、', array_map(fn($a) => $a['name'], array_filter(khy_allergens(), fn($a) => $a['gimu'])))) . '（9品目）</td><td>食品表示基準 第3条第2項・別表第十四</td></tr>'
       . '<tr><td>特定原材料に準ずるもの（表示の推奨）</td><td>' . h(implode('、', array_map(fn($a) => $a['name'], array_filter(khy_allergens(), fn($a) => !$a['gimu'])))) . '（20品目）</td><td>「食品表示基準について」（次長通知）・消費者庁 令和8年4月1日事務連絡</td></tr>'
       . '</table></div><ul class="mut"><li>カシューナッツは令和8年4月1日内閣府令第34号で特定原材料に加わりました（公布の日から施行）。' . h(KHY_CASHEW_UNTIL) . '（令和10年3月31日）までに製造・加工・輸入される加工食品（業務用を除く）と、同日までに販売される業務用加工食品は、前の決まりによることができます（附則 第2条）。</li>'
       . '<li>ピスタチオは令和8年4月1日に特定原材料に準ずるもの（推奨）に加わりました。2024年3月28日にマカダミアナッツが加わり、まつたけが外れています。</li>'
       . '<li>原則は個別表示で、原材料名の直後に括弧で「（卵を含む）」、添加物は「（大豆由来）」と書きます。乳は「乳成分を含む」「乳由来」と書きます。同じ特定原材料がほかの原材料・添加物で表示されていれば、2回目からは省けます（第3条第2項の表 アレルゲン 3）。例外として一括表示「（一部に小麦・卵・乳成分を含む）」もできます。</li>'
       . '<li>名前に特定原材料等の名前や代替表記が入っていれば「含む」を省けます（ハンドブックの代替表記・拡大表記）。卵白・卵黄は省けません。ミルク・バター・チーズなどは「乳成分を含む」と書くのが望ましいとされているので、台帳は省きません。</li>'
       . '<li>「入っているかもしれない」といった可能性表示はできません。同じ工場で作っている製品のアレルゲンは「本品製造工場では○○を含む製品を生産しています。」と注意を書くことが推奨されています。</li></ul>';
    echo '<h2 style="margin-top:14px">栄養成分表示</h2><div class="scroll-x"><table><tr><th>項目</th><th>最小表示の位</th><th>100g 当たりこの量に満たなければ「0」</th></tr>';
    foreach (khy_nutrients() as $k => $n) echo '<tr><td>' . h($n['label']) . '（' . h($n['unit']) . '）</td><td>' . ($n['dec'] === 0 ? '1の位' : '小数第1位') . '</td><td>' . ($k === 'salt' ? 'ナトリウム 5mg' : h(khy_fmt($n['zero'], 1) . ' ' . $n['unit'])) . '</td></tr>';
    echo '</table></div><ul class="mut"><li>熱量・たんぱく質・脂質・炭水化物・ナトリウム（食塩相当量で）を、100g・100ml か 1食分・1包装などの単位当たりで書きます。食塩相当量＝ナトリウム×2.54（第3条第1項の表）。</li>'
       . '<li>最小表示の位で四捨五入して 0 になっても、100g 当たり「0と表示できる量」以上あれば 0 とせず、有効数字1桁以上で書きます（栄養成分表示のためのガイドライン 第6版）。台帳はこの決まりで値を出します。</li>'
       . '<li>原材料の値から計算した値は「合理的な推定により得られた値」です。「推定値」か「この表示値は、目安です。」を栄養成分表示の近くに書き、値の根拠資料を保管します（第3条第1項の表 2）。台帳の「計算の根拠」の印刷を根拠資料の一部に使えます。</li>'
       . '<li>消費税の免税事業者か小規模企業者（おおむね従業員20人以下・商業とサービス業は5人以下）が販売する食品は、栄養成分表示を省略できます（第3条第3項・附則 第6条）。ただし小規模でない店が販売するときは、その店の販売に表示が要ります。栄養成分の名前などを表示するときは省略できません。</li></ul>';
    echo '<h2 style="margin-top:14px">原材料名・添加物・原料原産地名</h2><ul class="mut"><li>原材料は、原材料に占める重量の割合の高いものから順に書きます。複合原材料は名前の次に括弧で中身を重量の順に書きます。複合原材料が製品の5％未満なら中身を省けます（第3条第1項の表 原材料名）。</li>'
       . '<li>添加物は原材料と分けて、添加物に占める重量の割合の高いものから順に書きます（同 添加物）。台帳は「添加物」の欄に分けるか、原材料名の欄に「／」で続けるかを選べます。</li>'
       . '<li>原料原産地名は、使った原材料に占める重量の割合がいちばん高い原材料（対象原材料）の原産地を、原材料名に対応させて書きます（第3条第2項の表 原料原産地名）。台帳はいちばん重い原材料の「原産地・製造地」をその括弧に入れます。2か国以上・「又は」表示・大括り表示は、入れた文字をそのまま使います。</li>'
       . '<li>表示できる面積がおおむね30cm²以下のものは、原材料名・添加物・原料原産地名・栄養成分などを省略できます。アレルゲンは省略できる項目にありません（第3条第3項の表）。</li></ul>';
    echo '<h2 style="margin-top:14px">衛生管理（HACCP の考え方を取り入れた衛生管理）</h2><ul class="mut"><li>営業者は、衛生管理計画を作り、手順書を必要に応じて作り、衛生管理の実施の状況を記録して保存し、効果を検証して見直します（食品衛生法 第51条・同施行規則 第66条の2第3項）。</li>'
       . '<li>記録の保存期間は、取り扱う食品が使われ、または消費されるまでの期間を踏まえて合理的に決めます（同 第66条の2第3項第3号）。台帳は記録を消さずに残します。保存期間を何年と決めた条文は見つけていません。</li>'
       . '<li>製造した食品の全部か大部分を併設の店で小売販売する営業者などの「小規模な営業者等」は、取り扱う食品の特性に応じた取組（簡略化した方法）でよいとされています（法 第51条第1項第2号・施行令 第34条の2・施行規則 別表第十八 第8号）。業界団体の手引書（厚生労働省のページで公開）に沿って計画を作ってください。</li>'
       . '<li>台帳の「見本の項目」は、別表第十七・第十八の項目から小さな製造所でよく使う形にしたもので、法令の様式ではありません。</li></ul>';
    echo '<h2 style="margin-top:14px">確かめていないこと（台帳に入れていないこと）</h2><ul class="mut"><li>個別の食品の名称の基準（別表第三〜第五）と、個別的義務表示（別表第十九）。</li><li>添加物の用途名を併記するもの（別表第六）・一括名（別表第七）の一覧。添加物は表示する形の名前を人が入れます。</li><li>遺伝子組換え食品の表示。</li><li>栄養成分の値そのもの（日本食品標準成分表の値は台帳に入れていません。規格書・成分表・分析値で確かめて入れてください）。</li><li>都道府県・市の条例による表示や届出。</li></ul>';
    echo '<h2 style="margin-top:14px">確かめた法令と版</h2><ul class="mut">';
    foreach (khy_laws() as $k => $l) echo '<li><a href="' . h(khy_law_url($k)) . '" target="_blank" rel="noopener">' . h($l['name']) . '</a>（' . h($l['ver']) . '）</li>';
    echo '</ul><h2 style="margin-top:14px">確かめた公表資料</h2><ul class="mut">';
    foreach (khy_sources() as $s) echo '<li><a href="' . h($s['url']) . '" target="_blank" rel="noopener">' . h($s['name']) . '</a>：' . h($s['what']) . '</li>';
    echo '</ul></div>';
    khy_foot();
}

/* ----- 取引先 ----- */
function khy_page_clients(): void
{
    $q = trim((string)($_GET['q'] ?? ''));
    $cs = $q === '' ? khy_all('SELECT * FROM clients ORDER BY kana, name') : khy_all('SELECT * FROM clients WHERE name LIKE ? OR kana LIKE ? OR person LIKE ? OR tel LIKE ? ORDER BY kana, name', array_fill(0, 4, '%' . $q . '%'));
    khy_head('取引先｜' . KHY_NAME); khy_top('clients');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">取引先</h1><span style="flex:1"></span><a class="btn sm" href="' . h(khy_u('client_edit')) . '">＋ 取引先を足す</a><a class="btn gray sm" href="' . h(khy_u('csv', array('t' => 'clients'))) . '">CSV</a></div>'
       . '<form class="bar" style="margin-top:8px"><input type="hidden" name="p" value="clients"><input type="search" name="q" value="' . h($q) . '" placeholder="名前・担当・電話で探す"><button class="btn gray sm">探す</button></form>';
    echo '<div class="scroll-x" style="margin-top:8px"><table><tr><th>取引先</th><th>担当・電話</th><th>商品</th><th>衛生管理の項目</th></tr>';
    foreach ($cs as $c) {
        $ps = khy_all('SELECT * FROM products WHERE client_id = ? ORDER BY id', array((int)$c['id'])); $hi = (int)khy_one('SELECT COUNT(*) n FROM haccp_items WHERE client_id = ?', array((int)$c['id']))['n'];
        echo '<tr><td><a href="' . h(khy_u('client', array('id' => $c['id']))) . '"><b>' . h($c['name']) . '</b></a>' . ($c['kana'] ? '<br><span class="mut">' . h($c['kana']) . '</span>' : '') . ((int)$c['small'] ? '<br>' . khy_tag('info', '小規模の事業者') : '') . '</td><td>' . h($c['person']) . '<br><span class="mut">' . h($c['tel']) . '</span></td><td>' . implode('<br>', array_map(fn($p) => '<a href="' . h(khy_u('product', array('id' => $p['id']))) . '">' . h($p['title']) . '</a> ' . khy_status_tag((string)$p['status']), $ps)) . '</td><td class="n">' . ($hi ? '<a href="' . h(khy_u('haccp', array('client' => $c['id']))) . '">' . $hi . '項目</a>' : '—') . '</td></tr>';
    }
    echo '</table></div>' . (!$cs ? '<p class="mut">' . ($q !== '' ? '見つかりません。' : '取引先がまだありません。自社の商品も、自社を取引先として足すと同じように扱えます。') . '</p>' : '') . '</div>';
    khy_foot();
}
function khy_page_client_edit(int $id): void
{
    $c = khy_get('clients', $id); if ($id && !$c) { khy_404(); return; }
    $err = ''; $v = $c ?: array();
    if (khy_post()) {
        [$v, $err] = khy_read(khy_spec('client'), $_POST);
        if (!khy_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $c) {
            if (khy_one('SELECT id FROM products WHERE client_id = ?', array($id))) $err = '商品が結び付いているので消せません。先に商品を消してください。';
            else { khy_exec('DELETE FROM clients WHERE id = ?', array($id)); khy_go(khy_u('clients')); return; }
        }
        if (!$err) { if ($c) khy_update('clients', $id, $v); else $id = khy_insert('clients', $v); khy_go(khy_u('client', array('id' => $id))); return; }
    }
    khy_head(($c ? '取引先を直す' : '取引先を足す') . '｜' . KHY_NAME); khy_top('clients');
    echo '<div class="card"><h1>' . ($c ? '取引先を直す' : '取引先を足す') . '</h1>' . khy_msgs('', $err) . '<form method="post">' . khy_csrf() . khy_fields(khy_spec('client'), $v)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h($c ? khy_u('client', array('id' => $id)) : khy_u('clients')) . '">戻る</a>'
       . ($c ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この取引先を消します（衛生管理の項目と記録も消えます）。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    khy_foot();
}
function khy_page_client(int $id): void
{
    $c = khy_get('clients', $id); if (!$c) { khy_404(); return; }
    khy_head($c['name'] . '｜' . KHY_NAME); khy_top('clients');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(khy_u('clients')) . '">← 取引先</a></p><div class="card"><div class="bar"><h1 style="margin:0">' . h($c['name']) . '</h1><span style="flex:1"></span><a class="btn gray sm" href="' . h(khy_u('client_edit', array('id' => $id))) . '">直す</a></div>'
       . '<dl class="meta" style="margin-top:8px"><dt>担当</dt><dd>' . h($c['person']) . '</dd><dt>電話・メール</dt><dd>' . h(khy_join(array($c['tel'], $c['email']))) . '</dd><dt>住所</dt><dd>' . h($c['pref'] . ' ' . $c['address']) . '</dd><dt>表示に載せる名前</dt><dd>' . h(trim($c['label_name'] . ' ' . $c['label_addr']) ?: '（製造者だけを載せる）') . '</dd><dt>事業者の規模</dt><dd>' . ((int)$c['small'] ? '消費税の免税事業者か小規模企業者' : '—') . '</dd>' . ($c['note'] ? '<dt>メモ</dt><dd>' . nl2br(h($c['note'])) . '</dd>' : '') . '</dl></div>';
    $ps = khy_all('SELECT * FROM products WHERE client_id = ? ORDER BY id', array($id));
    echo '<div class="card"><div class="bar"><h2 style="margin:0">商品</h2><span style="flex:1"></span><a class="btn gray sm" target="_blank" href="' . h(khy_u('print', array('f' => 'matrix', 'client' => $id))) . '">アレルゲンの一覧表を印刷</a><a class="btn sm" href="' . h(khy_u('product_edit', array('client' => $id))) . '">＋ 商品を足す</a></div>' . khy_products_table($ps, false) . (!$ps ? '<p class="mut">商品はまだありません。</p>' : '') . '</div>';
    $hi = khy_all('SELECT * FROM haccp_items WHERE client_id = ? ORDER BY CAST("sort" AS REAL), id', array($id));
    echo '<div class="card"><div class="bar"><h2 style="margin:0">衛生管理の記録</h2><span style="flex:1"></span><a class="btn sm" href="' . h(khy_u('haccp', array('client' => $id))) . '">記録を開く</a></div><p class="mut" style="margin-top:6px">' . ($hi ? count($hi) . '項目（' . h(implode('・', array_map(fn($x) => $x['name'], array_slice($hi, 0, 4)))) . (count($hi) > 4 ? ' ほか' : '') . '）' : '衛生管理計画の項目はまだありません。「記録を開く」から見本の項目を入れられます。') . '</p></div>';
    khy_foot();
}

/* ----- 原材料 ----- */
function khy_page_ingredients(): void
{
    $q = trim((string)($_GET['q'] ?? '')); $st = (string)($_GET['st'] ?? ''); $al = (string)($_GET['al'] ?? '');
    $sql = 'SELECT i.*, (SELECT COUNT(DISTINCT product_id) FROM recipe r WHERE r.ingredient_id = i.id) n FROM ingredients i WHERE ' . ($st === 'draft' ? "status = 'draft'" : "status = ''"); $a = array();
    if ($q !== '') { $sql .= ' AND (name LIKE ? OR supplier LIKE ? OR sub LIKE ?)'; $a = array_fill(0, 3, '%' . $q . '%'); }
    $is = khy_all($sql . ' ORDER BY kind, name', $a);
    if ($al !== '' && isset(khy_allergens()[$al])) $is = array_values(array_filter($is, fn($i) => in_array($al, khy_ing_allergens($i), true)));
    khy_head('原材料｜' . KHY_NAME); khy_top('ingredients');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">原材料</h1><span style="flex:1"></span><a class="btn sm" href="' . h(khy_u('ing')) . '">＋ 原材料を足す</a><a class="btn gray sm" href="' . h(khy_u('ing_csv')) . '">CSV を取り込む</a><a class="btn gray sm" href="' . h(khy_u('csv', array('t' => 'ingredients'))) . '">CSV</a></div>'
       . '<form class="bar" style="margin-top:8px"><input type="hidden" name="p" value="ingredients"><select name="st" onchange="this.form.submit()"><option value="">登録した原材料</option><option value="draft"' . ($st === 'draft' ? ' selected' : '') . '>AI の下書き（確かめ待ち）</option></select><select name="al" onchange="this.form.submit()"><option value="">アレルゲンで絞る</option>';
    foreach (khy_allergens() as $k => $x) echo '<option value="' . h($k) . '"' . ($k === $al ? ' selected' : '') . '>' . h($x['name']) . '</option>';
    echo '</select><input type="search" name="q" value="' . h($q) . '" placeholder="名前・仕入先で探す"><button class="btn gray sm">探す</button></form>';
    echo '<div class="scroll-x" style="margin-top:8px"><table><tr><th>原材料</th><th>アレルゲン</th><th class="n">熱量</th><th class="n">たんぱく質</th><th class="n">脂質</th><th class="n">炭水化物</th><th class="n">Na（mg）</th><th>規格書</th><th class="n">商品</th></tr>';
    foreach ($is as $i) {
        $old = $i['spec_on'] === '' || $i['spec_on'] < khy_add_months(khy_today(), -khy_conf('spec'));
        echo '<tr><td><a href="' . h(khy_u('ing', array('id' => $i['id']))) . '"><b>' . h($i['name']) . '</b></a>' . ($i['kind'] === 'tenka' ? ' ' . khy_tag('gray', '添加物') : '') . ($i['sub'] !== '' ? '<br><span class="mut">（' . h(mb_strimwidth((string)$i['sub'], 0, 60, '…')) . '）</span>' : '') . ($i['supplier'] !== '' ? '<br><span class="mut">' . h($i['supplier']) . '</span>' : '') . '</td>'
            . '<td>' . ((int)$i['allergen_ok'] ? khy_alg_tags(khy_ing_allergens($i)) : khy_tag('todo', 'まだ確かめていない')) . '</td>';
        foreach (array('kcal', 'prot', 'fat', 'carb', 'na_mg') as $k) echo '<td class="n">' . ($i[$k] !== '' ? h($i[$k]) : '<span class="mut">—</span>') . '</td>';
        echo '<td class="d">' . ($i['spec_on'] !== '' ? h($i['spec_on']) : '—') . ($old && (int)$i['n'] ? '<br>' . khy_tag('q', '見直す') : '') . '</td><td class="n">' . (int)$i['n'] . '</td></tr>';
    }
    echo '</table></div>' . (!$is ? '<p class="mut">ありません。</p>' : '') . '<p class="mut" style="margin-top:6px">栄養成分は100g 当たり。値は規格書・日本食品標準成分表・分析値で確かめて入れてください（この台帳は値を持っていません）。</p></div>';
    khy_foot();
}
function khy_page_ing(int $id): void
{
    $i = khy_get('ingredients', $id); if ($id && !$i) { khy_404(); return; }
    $err = ''; $v = $i ?: array('kind' => 'gen'); $algs = $i ? khy_ing_allergens($i) : array();
    if (khy_post()) {
        [$v, $err] = khy_read(khy_spec('ing'), $_POST); $algs = khy_read_algs('alg');
        if (!khy_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $i) {
            if (khy_one('SELECT id FROM recipe WHERE ingredient_id = ?', array($id))) $err = 'この原材料を使っている商品があるので消せません。先に配合から外してください。';
            else { khy_exec('DELETE FROM ingredients WHERE id = ?', array($id)); khy_go(khy_u('ingredients')); return; }
        }
        if (!$err) {
            $v['allergens'] = json_encode($algs);
            if (!empty($_POST['confirm_draft'])) $v['status'] = '';
            if ($i) khy_update('ingredients', $id, $v); else $id = khy_insert('ingredients', $v);
            foreach (khy_all('SELECT DISTINCT product_id FROM recipe WHERE ingredient_id = ?', array($id)) as $r) khy_update('products', (int)$r['product_id'], array('recipe_at' => khy_now()));
            khy_go(khy_u('ingredients') . ($i && $i['status'] === 'draft' && empty($_POST['confirm_draft']) ? '&st=draft' : '')); return;
        }
    }
    $uses = $i ? khy_all('SELECT DISTINCT p.* FROM recipe r JOIN products p ON p.id = r.product_id WHERE r.ingredient_id = ? ORDER BY p.client_id, p.id', array($id)) : array();
    khy_head(($i ? '原材料を直す' : '原材料を足す') . '｜' . KHY_NAME); khy_top('ingredients');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(khy_u('ingredients')) . '">← 原材料</a></p><div class="card"><h1>' . ($i ? h($i['name']) : '原材料を足す') . '</h1>' . khy_msgs('', $err);
    if ($i && $i['status'] === 'draft') echo '<div class="note"><b>AI の下書きです</b>（' . h($i['draft_by'] ?: 'AI の窓口') . '・' . h($i['created_at']) . '）。規格書と見比べて直してから「確かめて登録する」を押すと、配合に使えるようになります。</div>';
    if ($uses) echo '<div class="info">この原材料を使っている商品：' . implode('・', array_map(fn($p) => '<a href="' . h(khy_u('product', array('id' => $p['id']))) . '">' . h(khy_pname($p)) . '</a>', $uses)) . '。直すと、取引先が確認した表示の案と食い違うことがあります（商品の画面に出ます）。</div>';
    echo '<form method="post"' . ($i ? ' action="' . h(khy_u('ing', array('id' => $id))) . '"' : '') . '>' . khy_csrf() . khy_fields(khy_spec('ing'), $v)
       . '<h3>含むアレルゲン（規格書で確かめたもの）</h3>' . khy_alg_boxes('alg', $algs)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap">' . ($i && $i['status'] === 'draft' ? '<button class="btn" name="confirm_draft" value="1">確かめて登録する</button><button class="btn gray">下書きのまま保存</button>' : '<button class="btn">保存</button>') . '<a class="btn gray" href="' . h(khy_u('ingredients')) . '">戻る</a>'
       . ($i ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この原材料を消しますか？\')">消す</button>' : '') . '</p></form></div>';
    khy_foot();
}
function khy_csv_rows(string $text): array
{
    if (!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'SJIS-win');
    $text = (string)preg_replace('/^\xEF\xBB\xBF/', '', $text);
    $first = strtok($text, "\n") ?: ''; $sep = substr_count($first, "\t") > substr_count($first, ',') ? "\t" : ',';
    $f = fopen('php://memory', 'r+'); fwrite($f, $text); rewind($f); $rows = array();
    while (($r = fgetcsv($f, null, $sep, '"', '\\')) !== false) { if ($r === array(null) || implode('', array_map('trim', array_map('strval', $r))) === '') continue; $rows[] = array_map(fn($x) => trim((string)$x), $r); }
    fclose($f); return $rows;
}
function khy_norm(string $s): string { return str_replace(array(' ', '　', "\t", '（', '）', '(', ')', '[', ']', '/', '／'), '', mb_convert_kana($s, 'as', 'UTF-8')); }
/** アレルゲンの文字（「小麦・卵・乳成分」「くるみ、アーモンド」）を key にする。読めない言葉は返す。 */
function khy_parse_algs(string $s): array
{
    $keys = array(); $bad = array(); $by = array(); foreach (khy_allergens() as $k => $a) { $by[khy_norm($a['name'])] = $k; } $by['乳成分'] = 'nyu'; $by['ピーナッツ'] = 'rakkasei'; $by['キウイ'] = 'kiwi'; $by['マカデミアナッツ'] = 'macadamia';
    foreach (preg_split('/[・、,，\s\/／]+/u', $s) as $w) { $w = khy_norm($w); if ($w === '' || $w === 'なし') continue; if (isset($by[$w])) $keys[] = $by[$w]; else $bad[] = $w; }
    return array(array_values(array_unique($keys)), $bad);
}
/**
 * 原材料の CSV を取り込む。見出しで列を合わせる：名前・種類（原材料／添加物）・中身・アレルゲン（「小麦・卵」。含まないなら「なし」。空の欄は確かめていないとして扱う）・熱量・たんぱく質・脂質・炭水化物・ナトリウム（mg）か食塩相当量（g）・原産地・仕入先・規格書の日付・出どころ。
 * 同じ名前（と仕入先）があれば上書き。アレルゲンの欄が読めた行（「なし」を含む）だけ「確かめた」の印を付ける。空の欄は印を付けず知らせる。
 */
function khy_import_ings(string $text, bool $dry = false): array
{
    $rows = khy_csv_rows($text); if (count($rows) < 2) return array('error' => '2行以上の CSV（1行目は見出し）を入れてください。');
    $head = array_map('khy_norm', array_shift($rows)); $ix = array();
    $want = array('name' => array('名前', '原材料', '原材料名', '品名'), 'kind' => array('種類'), 'sub' => array('中身', '複合原材料の中身', '原材料の中身'), 'alg' => array('アレルゲン', 'アレルギー', '特定原材料'),
        'kcal' => array('熱量', 'エネルギー', '熱量kcal'), 'prot' => array('たんぱく質', 'タンパク質', 'たんぱく質g'), 'fat' => array('脂質', '脂質g'), 'carb' => array('炭水化物', '炭水化物g'), 'na_mg' => array('ナトリウム', 'ナトリウムmg', 'Na'), 'salt' => array('食塩相当量', '食塩相当量g'),
        'origin' => array('原産地', '製造地', '原産国'), 'supplier' => array('仕入先', 'メーカー'), 'spec_on' => array('規格書の日付', '規格書', '日付'), 'nut_src' => array('出どころ', '値の出どころ'));
    foreach ($want as $k => $names) foreach ($head as $i => $hn) if (!isset($ix[$k]) && in_array($hn, array_map('khy_norm', $names), true)) $ix[$k] = $i;
    if (!isset($ix['name'])) return array('error' => '「名前」の列が見つかりません。1行目に見出し（名前・アレルゲン・熱量…）を入れてください。');
    $n = 0; $up = 0; $notes = array();
    foreach ($rows as $ln => $r) {
        $line = $ln + 2; $g = fn(string $k) => isset($ix[$k]) ? (string)($r[$ix[$k]] ?? '') : '';
        $name = mb_substr($g('name'), 0, 120); if ($name === '') { $notes[] = $line . '行目：名前が空'; continue; }
        $v = array('name' => $name, 'kind' => preg_match('/添加/u', $g('kind')) ? 'tenka' : 'gen', 'sub' => mb_substr($g('sub'), 0, 300), 'supplier' => mb_substr($g('supplier'), 0, 120), 'nut_src' => mb_substr($g('nut_src'), 0, 120));
        foreach (array('kcal', 'prot', 'fat', 'carb', 'na_mg') as $k) { $x = $g($k) !== '' ? khy_num($g($k)) : null; if ($g($k) !== '' && $x === null) $notes[] = $line . '行目：' . $k . ' が数として読めません'; $v[$k] = $x === null ? '' : khy_fmt($x, 3); }
        if ($v['na_mg'] === '' && $g('salt') !== '' && ($s = khy_num($g('salt'))) !== null) $v['na_mg'] = khy_fmt($s * 1000 / KHY_SALT_FACTOR, 1);
        if ($g('origin') !== '') { $v['origin'] = mb_substr($g('origin'), 0, 120); $v['origin_kind'] = preg_match('/製造/u', $g('origin')) ? 'seizo' : 'sansan'; }
        if ($g('spec_on') !== '') { $d = khy_date($g('spec_on')); if ($d === '') $notes[] = $line . '行目：規格書の日付が読めません'; else $v['spec_on'] = $d; }
        if (isset($ix['alg']) && trim($g('alg')) === '') $notes[] = $line . '行目：アレルゲンの欄が空（含まないなら「なし」と書いてください。その行は「確かめた」の印を付けません）';
        elseif (isset($ix['alg'])) { [$ks, $bad] = khy_parse_algs($g('alg')); if ($bad) $notes[] = $line . '行目：アレルゲンとして読めない言葉「' . implode('・', $bad) . '」（その行は「確かめた」の印を付けません）'; $v['allergens'] = json_encode($ks); $v['allergen_ok'] = $bad ? 0 : 1; }
        $old = khy_one("SELECT id FROM ingredients WHERE name = ? AND supplier = ? AND status = ''", array($v['name'], $v['supplier']));
        if (!$dry) { if ($old) { khy_update('ingredients', (int)$old['id'], $v); $up++; } else { khy_insert('ingredients', $v + array('allergens' => '[]')); $n++; } } else { $old ? $up++ : $n++; }
    }
    return array('added' => $n, 'updated' => $up, 'notes' => $notes);
}
function khy_page_ing_csv(): void
{
    $msg = ''; $err = ''; $res = null; $text = '';
    if (khy_post()) {
        $text = (string)($_POST['csv_text'] ?? ''); $f = $_FILES['csv'] ?? null;
        if ($f && ($f['error'] ?? 1) === UPLOAD_ERR_OK) $text = (string)file_get_contents($f['tmp_name']);
        if (!khy_csrf_ok()) $err = '画面を開き直してから、もう一度やってください。';
        elseif (trim($text) === '') $err = 'CSV を選ぶか、貼ってください。';
        else { $res = khy_import_ings($text); if (isset($res['error'])) $err = $res['error']; else $msg = '足した原材料 ' . $res['added'] . '件・上書きした原材料 ' . $res['updated'] . '件。'; }
    }
    khy_head('原材料の CSV を取り込む｜' . KHY_NAME); khy_top('ingredients');
    echo '<div class="card"><h1>原材料の CSV を取り込む</h1>' . khy_msgs($msg, $err);
    if ($res && !empty($res['notes'])) echo '<div class="note">' . implode('<br>', array_map('h', array_slice($res['notes'], 0, 40))) . '</div>';
    echo '<p>Excel などで持っている原材料の一覧を、CSV で取り込みます。列は1行目の見出しの名前で合わせます：<b>名前</b>・種類（原材料／添加物）・中身（複合原材料）・<b>アレルゲン</b>（「小麦・卵・乳成分」。含まないものは「なし」）・熱量・たんぱく質・脂質・炭水化物（100g 当たり）・ナトリウム（mg）か食塩相当量（g）・原産地・仕入先・規格書の日付・出どころ。同じ名前と仕入先の原材料は上書きします。アレルゲンの欄が読めた行は「規格書で確かめた」の印を付けます（空の欄は印を付けず、知らせます）。Shift_JIS でも UTF-8 でも読めます。</p>'
       . '<form method="post" enctype="multipart/form-data">' . khy_csrf() . '<div class="grid2"><div><label class="f">CSV ファイル</label><input type="file" name="csv" accept=".csv,.txt,text/csv"></div><div><label class="f">または貼る</label><textarea name="csv_text" placeholder="名前,アレルゲン,熱量,たんぱく質,脂質,炭水化物,ナトリウム&#10;薄力粉,小麦,349,8.3,1.5,75.8,0">' . h($res && isset($res['error']) ? $text : '') . '</textarea></div></div>'
       . '<p style="margin-top:10px"><button class="btn">取り込む</button></p></form>'
       . '<details class="box"><summary>見本の CSV</summary><pre style="white-space:pre-wrap;font-size:13px">名前,種類,アレルゲン,熱量,たんぱく質,脂質,炭水化物,ナトリウム,原産地,仕入先,規格書の日付' . "\n" . '薄力粉,原材料,小麦,349,8.3,1.5,75.8,0,国内製造,〇〇製粉,2026-04-01' . "\n" . '乳化剤,添加物,大豆,,,,,,,〇〇化学,2026-03-15</pre><p class="mut">栄養成分の値は見本です。実際の値は規格書などで確かめてください。</p></details></div>';
    khy_foot();
}

/* ----- 商品 ----- */
function khy_products_table(array $ps, bool $withClient = true): string
{
    if (!$ps) return '';
    $o = '<div class="scroll-x" style="margin-top:8px"><table><tr><th>商品</th><th>状態</th><th>アレルゲン</th><th>確かめること</th><th>取引先の確認</th></tr>';
    foreach ($ps as $p) {
        $L = khy_label($p); $c = array_filter($L['checks'], fn($x) => $x[0] !== 'info'); $v = khy_last_version((int)$p['id']);
        $o .= '<tr><td><a href="' . h(khy_u('product', array('id' => $p['id']))) . '"><b>' . h($p['title']) . '</b></a><br><span class="mut">' . ($withClient ? h(khy_cname((int)$p['client_id'])) . '・' : '') . h($p['name']) . '</span></td><td>' . khy_status_tag((string)$p['status']) . '</td><td>' . khy_alg_tags($L['allergens']) . '</td>'
            . '<td>' . ($c ? khy_tag(array_filter($c, fn($x) => $x[0] === 'todo') ? 'todo' : 'q', count($c) . '件') : khy_tag('ok', 'なし')) . '</td><td class="d">' . ($v ? '第' . (int)$v['ver'] . '版 ' . h($v['approved_on']) : '<span class="mut">—</span>') . '</td></tr>';
    }
    return $o . '</table></div>';
}
function khy_page_products(): void
{
    $cid = (int)($_GET['client'] ?? 0); $st = (string)($_GET['st'] ?? ''); $al = (string)($_GET['al'] ?? '');
    $sql = 'SELECT * FROM products WHERE 1=1'; $a = array();
    if ($cid) { $sql .= ' AND client_id = ?'; $a[] = $cid; }
    if ($st !== '' && isset(khy_status_list()[$st])) { $sql .= ' AND status = ?'; $a[] = $st; }
    $ps = khy_all($sql . ' ORDER BY client_id, id', $a);
    if ($al !== '' && isset(khy_allergens()[$al])) $ps = array_values(array_filter($ps, fn($p) => in_array($al, khy_label($p)['allergens'], true)));
    khy_head('商品｜' . KHY_NAME); khy_top('products');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">商品</h1><span style="flex:1"></span><a class="btn sm" href="' . h(khy_u('product_edit')) . '">＋ 商品を足す</a><a class="btn gray sm" target="_blank" href="' . h(khy_u('print', array('f' => 'matrix', 'client' => $cid))) . '">アレルゲンの一覧表</a><a class="btn gray sm" href="' . h(khy_u('csv', array('t' => 'products'))) . '">CSV</a></div>'
       . '<form class="bar" style="margin-top:8px"><input type="hidden" name="p" value="products"><select name="client" onchange="this.form.submit()"><option value="">すべての取引先</option>';
    foreach (khy_all('SELECT id, name FROM clients ORDER BY kana, name') as $c) echo '<option value="' . (int)$c['id'] . '"' . ((int)$c['id'] === $cid ? ' selected' : '') . '>' . h($c['name']) . '</option>';
    echo '</select><select name="st" onchange="this.form.submit()"><option value="">すべての状態</option>'; foreach (khy_status_list() as $k => $l) echo '<option value="' . h($k) . '"' . ($k === $st ? ' selected' : '') . '>' . h($l) . '</option>';
    echo '</select><select name="al" onchange="this.form.submit()"><option value="">アレルゲンで絞る</option>'; foreach (khy_allergens() as $k => $x) echo '<option value="' . h($k) . '"' . ($k === $al ? ' selected' : '') . '>' . h($x['name']) . 'を含む</option>';
    echo '</select><span class="mut">' . count($ps) . '件</span></form>' . khy_products_table($ps) . (!$ps ? '<p class="mut">ありません。</p>' : '') . '</div>';
    khy_foot();
}
function khy_page_product_edit(int $id): void
{
    $p = khy_get('products', $id); if ($id && !$p) { khy_404(); return; }
    $err = ''; $v = $p ?: array('client_id' => (int)($_GET['client'] ?? 0), 'status' => 'draft', 'allergen_mode' => 'kobetsu', 'tenka_mode' => 'col', 'kigen_kind' => 'shomi', 'kigen_place' => '欄外に記載');
    $contam = $p ? (json_decode((string)$p['contam'], true) ?: array()) : array();
    if (khy_post()) {
        [$v, $err] = khy_read(khy_spec('product'), $_POST); $contam = khy_read_algs('contam');
        if (!khy_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $p) { khy_exec('DELETE FROM products WHERE id = ?', array($id)); khy_go(khy_u('client', array('id' => $p['client_id']))); return; }
        if (!$err && $v['client_id'] && !khy_get('clients', (int)$v['client_id'])) $err = '取引先を選んでください。';
        if (!$err) {
            $v['contam'] = json_encode($contam);
            if ($p) khy_update('products', $id, $v); else $id = khy_insert('products', $v + array('recipe_at' => khy_now()));
            khy_go($p ? khy_u('product', array('id' => $id)) : khy_u('recipe', array('id' => $id))); return;
        }
    }
    khy_head(($p ? '商品を直す' : '商品を足す') . '｜' . KHY_NAME); khy_top('products');
    echo '<div class="card"><h1>' . ($p ? '商品を直す' : '商品を足す') . '</h1>' . khy_msgs('', $err) . '<div class="info">取引先から聞いた商品の内容を入れます。原材料と g は、保存したあとの「配合」の画面で入れます。</div>'
       . '<form method="post"' . ($p ? ' action="' . h(khy_u('product_edit', array('id' => $id))) . '"' : '') . '>' . khy_csrf() . khy_fields(khy_spec('product'), $v)
       . '<h3>同じ工場で作っている製品のアレルゲン（注意喚起の文に使う）</h3><p class="mut">洗浄などをしても混入の可能性を消せないときに、「本品製造工場では○○を含む製品を生産しています。」と書きます。この商品に入っているものは文に出しません。</p>' . khy_alg_boxes('contam', $contam)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h($p ? khy_u('product', array('id' => $id)) : khy_u('products')) . '">戻る</a>'
       . ($p ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この商品と配合・確認の記録を消します。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    khy_foot();
}
/** 表示の案（画面と印刷で同じ形）。 */
function khy_label_html(array $L, bool $print = false): string
{
    $o = '<div class="' . ($print ? '' : 'scroll-x') . '"><table class="lab">';
    foreach ($L['rows'] as [$k, $t]) $o .= '<tr><th>' . h($k) . '</th><td>' . ($t !== '' ? h($t) : '<span style="color:#a11d1d">（空）</span>') . '</td></tr>';
    $o .= '</table></div>';
    if ($L['contam'] !== '') $o .= '<p style="margin:6px 0;font-size:13.5px">' . h($L['contam']) . '</p>';
    $o .= '<table class="nut" style="margin-top:10px"><caption>栄養成分表示（' . h($L['nut_head']) . '）</caption>';
    foreach ($L['nut'] as [$l, $t, $u]) $o .= '<tr><td>' . h($l) . '</td><td class="n">' . h($t) . h($u) . '</td></tr>';
    $o .= '<tr><td colspan="2" style="font-size:12.5px">' . h($L['nut_note']) . '</td></tr></table>';
    if (!$L['nut_ok']) $o .= '<p style="color:#a11d1d;font-size:13px">栄養成分の値が無い原材料があるため、この栄養成分表示はまだ使えません。</p>';
    return $o;
}
function khy_page_product(int $id): void
{
    $p = khy_get('products', $id); if (!$p) { khy_404(); return; }
    $L = khy_label($p); $vs = khy_all('SELECT * FROM versions WHERE product_id = ? ORDER BY ver DESC', array($id));
    khy_head($p['title'] . '｜' . KHY_NAME); khy_top('products');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(khy_u('client', array('id' => $p['client_id']))) . '">← ' . h(khy_cname((int)$p['client_id'])) . '</a></p><div class="card"><div class="bar"><h1 style="margin:0">' . h($p['title']) . '</h1> ' . khy_status_tag((string)$p['status']) . '<span style="flex:1"></span>'
       . '<a class="btn gray sm" href="' . h(khy_u('product_edit', array('id' => $id))) . '">直す</a><a class="btn sm" href="' . h(khy_u('recipe', array('id' => $id))) . '">配合</a><a class="btn gray sm" target="_blank" href="' . h(khy_u('print', array('f' => 'label', 'id' => $id))) . '">表示の案を印刷</a><a class="btn gray sm" target="_blank" href="' . h(khy_u('print', array('f' => 'basis', 'id' => $id))) . '">計算の根拠を印刷</a></div>'
       . '<p class="mut" style="margin-top:6px">アレルゲン：' . khy_alg_tags($L['allergens']) . '</p></div>';
    $cs = $L['checks'];
    echo '<div class="card"><h2>確かめること</h2>' . ($cs ? '<div class="scroll-x"><table><tr><th></th><th>こと</th><th>根拠</th></tr>' . implode('', array_map(fn($c) => '<tr><td>' . khy_check_tag($c[0]) . '</td><td>' . h($c[1]) . '</td><td class="mut">' . h($c[2]) . '</td></tr>', $cs)) . '</table></div>' : '<p class="mut">ありません。</p>') . '</div>';
    echo '<div class="grid2"><div class="card"><h2>表示の案</h2>' . khy_label_html($L) . '<p class="mut" style="margin-top:8px">入れた原材料・配合から組み立てた案です。取引先に見せて確かめてもらい、確認を記録してください。</p></div>';
    echo '<div class="card"><h2>配合（重量の順）</h2>';
    if ($L['lines']) {
        echo '<div class="scroll-x"><table><tr><th>原材料</th><th class="n">g</th><th class="n">割合</th><th>アレルゲン</th></tr>';
        foreach ($L['lines'] as $l) echo '<tr><td><a href="' . h(khy_u('ing', array('id' => $l['id']))) . '">' . h($l['name']) . '</a>' . ($l['kind'] === 'tenka' ? ' ' . khy_tag('gray', '添加物') : '') . '</td><td class="n">' . h(khy_fmt((float)$l['grams'], 2)) . '</td><td class="n">' . h($L['total'] > 0 ? khy_fmt($l['grams'] / $L['total'] * 100, 1) . '％' : '') . '</td><td>' . ((int)$l['allergen_ok'] ? khy_alg_tags(khy_ing_allergens($l)) : khy_tag('todo', '未確認')) . '</td></tr>';
        echo '<tr><th>合計</th><td class="n"><b>' . h(khy_fmt($L['total'], 2)) . '</b></td><td></td><td class="mut">仕上がり ' . h(khy_fmt($L['yield'], 2)) . ' g</td></tr></table></div>';
    } else echo '<p class="mut">まだありません。</p>';
    echo '<p style="margin-top:8px"><a class="btn gray sm" href="' . h(khy_u('recipe', array('id' => $id))) . '">配合を入れる・直す</a></p></div></div>';
    echo '<div class="card"><div class="bar"><h2 style="margin:0">取引先の確認の記録</h2><span style="flex:1"></span><a class="btn sm" href="' . h(khy_u('approve', array('id' => $id))) . '">確認を記録する</a></div>';
    if ($vs) { echo '<div class="scroll-x" style="margin-top:8px"><table><tr><th>版</th><th>確認した日</th><th>確認した人</th><th>アレルゲン</th><th>メモ</th></tr>'; foreach ($vs as $v) { $lab = json_decode((string)$v['label'], true) ?: array(); echo '<tr><td>第' . (int)$v['ver'] . '版' . ($v['hash'] !== khy_recipe_hash($id) && $v === $vs[0] ? '<br>' . khy_tag('q', '今の配合と違う') : '') . '</td><td class="d">' . h($v['approved_on']) . '</td><td>' . h($v['approved_by']) . '</td><td>' . khy_alg_tags((array)($lab['allergens'] ?? array())) . '</td><td>' . h($v['note']) . '</td></tr>'; } echo '</table></div>'; }
    else echo '<p class="mut" style="margin-top:8px">まだありません。表示の案を印刷して取引先に見せ、確かめてもらったら記録します。記録した版の表示は、あとで配合を変えても残ります。</p>';
    echo '</div>';
    if ($p['note'] !== '') echo '<div class="card"><h2>メモ</h2><p>' . nl2br(h($p['note'])) . '</p></div>';
    khy_foot();
}
function khy_page_recipe(int $id): void
{
    $p = khy_get('products', $id); if (!$p) { khy_404(); return; }
    $msg = ''; $err = '';
    if (khy_post()) {
        if (!khy_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        else {
            $rows = array(); $bad = array();
            foreach ((array)($_POST['ing'] ?? array()) as $n => $iid) {
                $iid = (int)$iid; $raw = trim((string)($_POST['g'][$n] ?? '')); if (!$iid && $raw === '') continue;
                $g = khy_num($raw); $ing = khy_get('ingredients', $iid);
                if (!$ing || $ing['status'] === 'draft') { $bad[] = ($n + 1) . '行目：原材料を選んでください（AI の下書きは確かめてから使えます）'; continue; }
                if ($g === null || $g <= 0) { $bad[] = ($n + 1) . '行目：g は 0 より大きい数で入れてください'; continue; }
                $rows[] = array($iid, $g, $n);
            }
            if ($bad) $err = implode(' ', $bad);
            else {
                khy_db()->beginTransaction();
                khy_exec('DELETE FROM recipe WHERE product_id = ?', array($id));
                foreach ($rows as [$iid, $g, $n]) khy_exec('INSERT INTO recipe (product_id, ingredient_id, grams, sort) VALUES (?, ?, ?, ?)', array($id, $iid, round($g, 3), $n));
                khy_update('products', $id, array('recipe_at' => khy_now()));
                khy_db()->commit();
                if (empty($_POST['stay'])) { khy_go(khy_u('product', array('id' => $id))); return; }
                $msg = '保存しました（' . count($rows) . '行）。';
            }
        }
    }
    $lines = khy_all('SELECT r.*, i.name FROM recipe r JOIN ingredients i ON i.id = r.ingredient_id WHERE r.product_id = ? ORDER BY r.sort, r.id', array($id));
    $ings = khy_all("SELECT id, name, kind FROM ingredients WHERE status = '' ORDER BY kind, name");
    khy_head('配合｜' . $p['title'] . '｜' . KHY_NAME); khy_top('products');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(khy_u('product', array('id' => $id))) . '">← ' . h(khy_pname($p)) . '</a></p><div class="card"><h1>配合</h1>' . khy_msgs($msg, $err)
       . '<p class="mut">1回に作る量の、原材料ごとの重さ（g）を入れます。並べる順は自由です（表示の案では重量の順に並べ直します）。原材料が一覧に無いときは、先に「原材料」で足してください。</p>'
       . '<form method="post" action="' . h(khy_u('recipe', array('id' => $id))) . '">' . khy_csrf() . '<div class="scroll-x"><table><tr><th>#</th><th>原材料</th><th class="n">g</th></tr>';
    $n = max(count($lines) + 5, 10);
    for ($i = 0; $i < $n; $i++) {
        $l = $lines[$i] ?? null;
        echo '<tr><td class="n">' . ($i + 1) . '</td><td><select name="ing[' . $i . ']"><option value="">（選ぶ）</option>';
        foreach ($ings as $x) echo '<option value="' . (int)$x['id'] . '"' . ($l && (int)$l['ingredient_id'] === (int)$x['id'] ? ' selected' : '') . '>' . h($x['name'] . ($x['kind'] === 'tenka' ? '（添加物）' : '')) . '</option>';
        echo '</select></td><td class="n"><input type="text" name="g[' . $i . ']" value="' . h($l ? khy_fmt((float)$l['grams'], 3) : '') . '" inputmode="decimal" style="max-width:120px;text-align:right"></td></tr>';
    }
    echo '</table></div><p style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存して表示の案を見る</button><button class="btn gray" name="stay" value="1">保存して続ける</button><a class="btn gray" href="' . h(khy_u('product', array('id' => $id))) . '">戻る</a></p><p class="mut">行を空にして保存すると、その原材料を外します。行が足りなければ「保存して続ける」で増えます。</p></form></div>';
    khy_foot();
}
function khy_page_approve(int $id): void
{
    $p = khy_get('products', $id); if (!$p) { khy_404(); return; }
    $L = khy_label($p); $err = ''; $todo = array_values(array_filter($L['checks'], fn($c) => $c[0] === 'todo'));
    $v = array('approved_on' => khy_today(), 'approved_by' => '', 'note' => '');
    if (khy_post()) {
        $v = array('approved_on' => khy_date((string)($_POST['approved_on'] ?? '')), 'approved_by' => mb_substr(trim((string)($_POST['approved_by'] ?? '')), 0, 100), 'note' => mb_substr(trim((string)($_POST['note'] ?? '')), 0, 1000));
        if (!khy_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif ($v['approved_on'] === '') $err = '確認した日を 2026-04-01 のように入れてください。';
        elseif ($v['approved_on'] > khy_today()) $err = '確認した日が今日より後になっています。';
        elseif ($v['approved_by'] === '') $err = '確認した人（取引先の担当）を入れてください。';
        elseif ($todo && empty($_POST['force'])) $err = '「直す」ことが残っています。直してから記録するか、残したまま記録するなら印を付けてください。';
        else {
            $ver = (int)(khy_one('SELECT MAX(ver) m FROM versions WHERE product_id = ?', array($id))['m'] ?? 0) + 1;
            $snap = array('rows' => $L['rows'], 'allergens' => $L['allergens'], 'nut' => $L['nut'], 'nut_head' => $L['nut_head'], 'nut_note' => $L['nut_note'], 'contam' => $L['contam'], 'per100' => $L['per100'], 'recipe' => array_map(fn($l) => array($l['name'], (float)$l['grams']), $L['lines']));
            khy_insert('versions', array('product_id' => $id, 'ver' => $ver, 'label' => json_encode($snap, JSON_UNESCAPED_UNICODE), 'hash' => khy_recipe_hash($id), 'approved_on' => $v['approved_on'], 'approved_by' => $v['approved_by'], 'note' => $v['note']));
            khy_update('products', $id, array('status' => 'ok'));
            khy_go(khy_u('product', array('id' => $id))); return;
        }
    }
    khy_head('確認を記録する｜' . KHY_NAME); khy_top('products');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(khy_u('product', array('id' => $id))) . '">← ' . h(khy_pname($p)) . '</a></p><div class="card"><h1>取引先の確認を記録する</h1>' . khy_msgs('', $err)
       . '<p class="mut">取引先が今の表示の案を確かめたことを、版として残します。残した版の表示・配合・栄養成分の値は、あとで配合を変えても変わりません。</p>';
    if ($todo) echo '<div class="note">「直す」ことが ' . count($todo) . '件 残っています：' . h(implode('／', array_map(fn($c) => $c[1], $todo))) . '</div>';
    echo khy_label_html($L) . '<form method="post" action="' . h(khy_u('approve', array('id' => $id))) . '" style="margin-top:10px">' . khy_csrf() . '<div class="fg"><div class="w3"><label class="f">確認した日</label><input type="text" name="approved_on" value="' . h($v['approved_on']) . '"></div><div class="w3"><label class="f">確認した人（取引先の担当）</label><input type="text" name="approved_by" value="' . h($v['approved_by']) . '"></div><div class="w3"><label class="f">メモ</label><input type="text" name="note" value="' . h($v['note']) . '" placeholder="例：メールで了承"></div></div>'
       . ($todo ? '<label class="c"><input type="checkbox" name="force" value="1"> 「直す」が残ったまま記録する</label>' : '') . '<p style="margin-top:12px"><button class="btn">確認を記録する</button></p></form></div>';
    khy_foot();
}

/* ----- 衛生管理の記録 ----- */
function khy_hitems(int $cid): array { return khy_all('SELECT * FROM haccp_items WHERE client_id = ? ORDER BY CAST("sort" AS REAL), id', array($cid)); }
/** 月の記録（item_id => day => 記録）。 */
function khy_hmonth(int $cid, string $ym): array
{
    $o = array();
    foreach (khy_all('SELECT r.* FROM haccp_records r JOIN haccp_items i ON i.id = r.item_id WHERE i.client_id = ? AND r.day LIKE ?', array($cid, $ym . '-%')) as $r) $o[(int)$r['item_id']][$r['day']] = $r;
    return $o;
}
function khy_client_select(int $sel, string $p): string
{
    $o = '<form class="bar"><input type="hidden" name="p" value="' . h($p) . '"><select name="client" onchange="this.form.submit()"><option value="">（取引先を選ぶ）</option>';
    foreach (khy_all('SELECT id, name FROM clients ORDER BY kana, name') as $c) $o .= '<option value="' . (int)$c['id'] . '"' . ((int)$c['id'] === $sel ? ' selected' : '') . '>' . h($c['name']) . '</option>';
    return $o . '</select></form>';
}
function khy_page_haccp(): void
{
    $cid = (int)($_GET['client'] ?? 0); $c = khy_get('clients', $cid); $msg = '';
    $ym = khy_ym((string)($_GET['ym'] ?? '')) ?: substr(khy_today(), 0, 7);
    if ($c && khy_post() && khy_csrf_ok() && !empty($_POST['sample']) && !khy_hitems($cid)) { foreach (khy_haccp_sample() as $n => $s) khy_insert('haccp_items', $s + array('client_id' => $cid, 'sort' => (string)($n + 1))); $msg = '見本の項目を入れました。取引先の工程に合わせて直してください。'; }
    khy_head('衛生管理の記録｜' . KHY_NAME); khy_top('haccp');
    echo '<div class="card"><div class="bar"><h1 style="margin:0">衛生管理の記録</h1><span style="flex:1"></span>' . khy_client_select($cid, 'haccp') . '</div>' . khy_msgs($msg, '');
    if (!$c) {
        echo '<p class="mut" style="margin-top:8px">取引先を選ぶと、衛生管理計画の項目と、月ごとの記録の表が出ます。HACCP の考え方を取り入れた衛生管理で、計画を作り、実施の状況を記録して保存します（食品衛生法施行規則 第66条の2）。</p>';
        $rows = khy_all('SELECT c.*, (SELECT COUNT(*) FROM haccp_items i WHERE i.client_id = c.id) n, (SELECT MAX(r.day) FROM haccp_records r JOIN haccp_items i ON i.id = r.item_id WHERE i.client_id = c.id) last FROM clients c ORDER BY c.kana, c.name');
        if ($rows) { echo '<div class="scroll-x"><table><tr><th>取引先</th><th class="n">項目</th><th>最後の記録</th></tr>'; foreach ($rows as $r) echo '<tr><td><a href="' . h(khy_u('haccp', array('client' => $r['id']))) . '">' . h($r['name']) . '</a></td><td class="n">' . (int)$r['n'] . '</td><td class="d">' . h($r['last'] ?? '—') . '</td></tr>'; echo '</table></div>'; }
        echo '</div>'; khy_foot(); return;
    }
    $items = khy_hitems($cid);
    if (!$items) {
        echo '<p style="margin-top:8px">' . h($c['name']) . ' の衛生管理計画の項目はまだありません。</p><form method="post">' . khy_csrf() . '<button class="btn" name="sample" value="1">見本の項目（' . count(khy_haccp_sample()) . '項目）を入れる</button> <a class="btn gray" href="' . h(khy_u('hitem', array('client' => $cid))) . '">自分で項目を足す</a></form><p class="mut" style="margin-top:8px">見本は施行規則 別表第十七・第十八の項目から小さな製造所でよく使う形にしたもので、法令の様式ではありません。業界団体の手引書に沿って直してください。</p></div>';
        khy_foot(); return;
    }
    $rec = khy_hmonth($cid, $ym); $days = (int)date('t', strtotime($ym . '-01'));
    echo '<div class="bar" style="margin-top:8px"><a class="btn gray sm" href="' . h(khy_u('haccp', array('client' => $cid, 'ym' => substr(khy_add_months($ym . '-01', -1), 0, 7)))) . '">← 前の月</a><b>' . h(substr($ym, 0, 4) . '年' . (int)substr($ym, 5) . '月') . '</b><a class="btn gray sm" href="' . h(khy_u('haccp', array('client' => $cid, 'ym' => substr(khy_add_months($ym . '-01', 1), 0, 7)))) . '">次の月 →</a><span style="flex:1"></span>'
       . '<a class="btn sm" href="' . h(khy_u('hday', array('client' => $cid, 'd' => khy_today()))) . '">今日の記録を付ける</a><a class="btn gray sm" target="_blank" href="' . h(khy_u('print', array('f' => 'haccp', 'client' => $cid, 'ym' => $ym))) . '">月の記録表を印刷</a><a class="btn gray sm" href="' . h(khy_u('csv', array('t' => 'haccp', 'client' => $cid, 'ym' => $ym))) . '">CSV</a></div>';
    echo '<div class="scroll-x" style="margin-top:8px"><table class="mx"><tr><th>項目</th>';
    for ($d = 1; $d <= $days; $d++) { $day = sprintf('%s-%02d', $ym, $d); echo '<th><a href="' . h(khy_u('hday', array('client' => $cid, 'd' => $day))) . '">' . $d . '</a></th>'; }
    echo '</tr>';
    foreach ($items as $it) {
        echo '<tr><td><a href="' . h(khy_u('hitem', array('id' => $it['id']))) . '">' . h($it['name']) . '</a><br><span class="mut">' . h(khy_haccp_kinds()[$it['kind']] ?? '') . '</span></td>';
        for ($d = 1; $d <= $days; $d++) { $day = sprintf('%s-%02d', $ym, $d); $r = $rec[(int)$it['id']][$day] ?? null; echo '<td title="' . h($r ? trim($r['value'] . ' ' . $r['action']) : '') . '">' . ($r ? ($r['result'] === 'ok' ? '○' : ($r['result'] === 'ng' ? '<b style="color:#a11d1d">×</b>' : '－')) : ($day < khy_today() ? '<span class="mut">·</span>' : '')) . '</td>'; }
        echo '</tr>';
    }
    echo '</table></div><p class="mut" style="margin-top:6px">○ 良い　× 問題あり（措置を記録）　－ やっていない日　· 記録なし。日付を押すとその日の記録を付けます。</p>';
    $ngs = khy_all("SELECT r.*, i.name FROM haccp_records r JOIN haccp_items i ON i.id = r.item_id WHERE i.client_id = ? AND r.day LIKE ? AND r.result = 'ng' ORDER BY r.day", array($cid, $ym . '-%'));
    if ($ngs) { echo '<h2 style="margin-top:12px">この月の問題と措置</h2><div class="scroll-x"><table><tr><th>日</th><th>項目</th><th>測った値・見たこと</th><th>措置</th><th>確認者</th></tr>'; foreach ($ngs as $r) echo '<tr><td class="d">' . h($r['day']) . '</td><td>' . h($r['name']) . '</td><td>' . h($r['value']) . '</td><td>' . h($r['action'] ?: '（未記入）') . '</td><td>' . h($r['checker']) . '</td></tr>'; echo '</table></div>'; }
    echo '<h2 style="margin-top:12px">衛生管理計画の項目</h2><div class="scroll-x"><table><tr><th>種類</th><th>項目</th><th>いつ</th><th>どのように</th><th>問題があったとき</th></tr>';
    foreach ($items as $it) echo '<tr><td>' . h(khy_haccp_kinds()[$it['kind']] ?? '') . '</td><td><a href="' . h(khy_u('hitem', array('id' => $it['id']))) . '">' . h($it['name']) . '</a></td><td>' . h($it['when']) . '</td><td>' . h($it['how']) . '</td><td>' . h($it['ng']) . '</td></tr>';
    echo '</table></div><p style="margin-top:8px"><a class="btn gray sm" href="' . h(khy_u('hitem', array('client' => $cid))) . '">＋ 項目を足す</a> <a class="btn gray sm" target="_blank" href="' . h(khy_u('print', array('f' => 'hplan', 'client' => $cid))) . '">衛生管理計画を印刷</a></p></div>';
    khy_foot();
}
function khy_page_hitem(int $id): void
{
    $it = khy_get('haccp_items', $id); if ($id && !$it) { khy_404(); return; }
    $cid = $it ? (int)$it['client_id'] : (int)($_GET['client'] ?? 0); $c = khy_get('clients', $cid); if (!$c) { khy_404('取引先を選んでから項目を足してください'); return; }
    $err = ''; $v = $it ?: array('kind' => 'ippan', 'sort' => (string)(count(khy_hitems($cid)) + 1));
    if (khy_post()) {
        [$v, $err] = khy_read(khy_spec('hitem'), $_POST);
        if (!khy_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        elseif (!empty($_POST['delete']) && $it) { khy_exec('DELETE FROM haccp_items WHERE id = ?', array($id)); khy_go(khy_u('haccp', array('client' => $cid))); return; }
        if (!$err) { if ($it) khy_update('haccp_items', $id, $v); else khy_insert('haccp_items', $v + array('client_id' => $cid)); khy_go(khy_u('haccp', array('client' => $cid))); return; }
    }
    khy_head(($it ? '項目を直す' : '項目を足す') . '｜' . KHY_NAME); khy_top('haccp');
    echo '<div class="card"><h1>' . ($it ? '衛生管理計画の項目を直す' : '衛生管理計画の項目を足す') . '</h1><p class="mut">' . h($c['name']) . '</p>' . khy_msgs('', $err) . '<form method="post"' . ($it ? ' action="' . h(khy_u('hitem', array('id' => $id))) . '"' : ' action="' . h(khy_u('hitem', array('client' => $cid))) . '"') . '>' . khy_csrf() . khy_fields(khy_spec('hitem'), $v)
       . '<p style="margin-top:14px;display:flex;gap:8px;flex-wrap:wrap"><button class="btn">保存</button><a class="btn gray" href="' . h(khy_u('haccp', array('client' => $cid))) . '">戻る</a>' . ($it ? '<span style="flex:1"></span><button class="btn gray sm" name="delete" value="1" onclick="return confirm(\'この項目と、その記録をすべて消します。消しますか？\')">消す</button>' : '') . '</p></form></div>';
    khy_foot();
}
function khy_page_hday(): void
{
    $cid = (int)($_GET['client'] ?? 0); $c = khy_get('clients', $cid); $day = khy_date((string)($_GET['d'] ?? '')) ?: khy_today();
    if (!$c || !khy_hitems($cid)) { khy_404('取引先と衛生管理計画の項目を先に入れてください'); return; }
    $err = ''; $msg = '';
    if ($day > khy_today()) $err = '今日より後の日には記録を付けられません。';
    elseif (khy_post()) {
        if (!khy_csrf_ok()) $err = '画面を開き直してから、もう一度保存してください。';
        else {
            $n = 0; $checker = mb_substr(trim((string)($_POST['checker'] ?? '')), 0, 60); $miss = array();
            foreach (khy_hitems($cid) as $it) {
                $k = (int)$it['id']; $res = (string)($_POST['res'][$k] ?? ''); $val = mb_substr(trim((string)($_POST['val'][$k] ?? '')), 0, 300); $act = mb_substr(trim((string)($_POST['act'][$k] ?? '')), 0, 1000);
                if (!isset(khy_haccp_results()[$res])) { if ($val !== '' || $act !== '') $miss[] = $it['name']; khy_exec('DELETE FROM haccp_records WHERE item_id = ? AND day = ?', array($k, $day)); continue; }
                if ($res === 'ng' && $act === '') $miss[] = $it['name'] . '（措置）';
                khy_exec('INSERT INTO haccp_records (item_id, day, result, value, action, checker, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT(item_id, day) DO UPDATE SET result = excluded.result, value = excluded.value, action = excluded.action, checker = excluded.checker, updated_at = excluded.updated_at', array($k, $day, $res, $val, $act, $checker, khy_now(), khy_now()));
                $n++;
            }
            $msg = $day . ' の記録を ' . $n . '項目 保存しました。';
            if ($miss) $err = '結果か措置が抜けている項目：' . implode('・', $miss);
        }
    }
    $rec = khy_hmonth($cid, substr($day, 0, 7)); $checker = '';
    foreach ($rec as $r) if (isset($r[$day]) && $r[$day]['checker'] !== '') $checker = $r[$day]['checker'];
    khy_head('衛生管理の記録 ' . $day . '｜' . KHY_NAME); khy_top('haccp');
    echo '<p class="mut" style="margin:4px 0"><a href="' . h(khy_u('haccp', array('client' => $cid, 'ym' => substr($day, 0, 7)))) . '">← ' . h($c['name']) . ' の記録</a></p><div class="card"><div class="bar"><h1 style="margin:0">' . h(khy_wareki($day)) . ' の記録</h1><span style="flex:1"></span><a class="btn gray sm" href="' . h(khy_u('hday', array('client' => $cid, 'd' => khy_add_days($day, -1)))) . '">前の日</a>' . ($day < khy_today() ? '<a class="btn gray sm" href="' . h(khy_u('hday', array('client' => $cid, 'd' => khy_add_days($day, 1)))) . '">次の日</a>' : '') . '</div>' . khy_msgs($msg, $err);
    echo '<form method="post" action="' . h(khy_u('hday', array('client' => $cid, 'd' => $day))) . '">' . khy_csrf() . '<div class="scroll-x" style="margin-top:8px"><table><tr><th>項目</th><th>結果</th><th>測った値・見たこと</th><th>問題があったときの措置</th></tr>';
    foreach (khy_hitems($cid) as $it) {
        $k = (int)$it['id']; $r = $rec[$k][$day] ?? array('result' => '', 'value' => '', 'action' => '');
        echo '<tr><td><b>' . h($it['name']) . '</b><br><span class="mut">' . h(khy_join(array($it['when'], $it['how']), '・')) . '</span></td><td style="white-space:nowrap">';
        foreach (khy_haccp_results() as $rk => $rl) echo '<label class="c" style="margin:2px 8px 2px 0"><input type="radio" name="res[' . $k . ']" value="' . h($rk) . '"' . ($r['result'] === $rk ? ' checked' : '') . '> ' . h(array('ok' => '良い', 'ng' => '問題あり', 'na' => 'やっていない')[$rk]) . '</label>';
        echo '</td><td><input type="text" name="val[' . $k . ']" value="' . h($r['value']) . '" placeholder="例：4℃"></td><td><input type="text" name="act[' . $k . ']" value="' . h($r['action']) . '" placeholder="' . h($it['ng']) . '"></td></tr>';
    }
    echo '</table></div><div class="fg"><div class="w3"><label class="f">確認した人</label><input type="text" name="checker" value="' . h($checker) . '"></div></div><p style="margin-top:12px"><button class="btn">保存</button></p><p class="mut">結果を選ばない項目は、その日の記録を付けません（付けてあれば消します）。</p></form></div>';
    khy_foot();
}

/* ----- 確かめることの一覧 ----- */
function khy_page_due(): void
{
    $dp = khy_due_products(); $dc = khy_due_cashew(); $dw = khy_due_wait(); $ds = khy_due_spec(); $dh = khy_due_haccp(); $dd = khy_ing_drafts();
    khy_head('確かめること｜' . KHY_NAME); khy_top('due');
    $csv = fn(string $t) => '<a class="btn gray sm noprint" href="' . h(khy_u('csv', array('t' => $t))) . '">CSV</a>';
    $hd = fn(string $id, string $t, int $n, string $c) => '<div class="card" id="' . $id . '"><div class="bar"><h2 style="margin:0">' . h($t) . '（' . $n . '）</h2><span style="flex:1"></span>' . $c . '</div>';
    echo '<div class="card"><div class="bar"><h1 style="margin:0">確かめることの一覧</h1><span style="flex:1"></span><button class="btn gray sm noprint" onclick="print()">印刷</button><a class="btn gray sm noprint" href="' . h(khy_u('csv', array('t' => 'due'))) . '">まとめて CSV</a></div><p class="mut" style="margin-top:6px">' . h(KHY_ORG_NAME) . '・' . h(khy_today()) . ' 現在。</p></div>';
    echo $hd('cashew', 'カシューナッツの表示の切り替えがまだの商品', count($dc), '');
    if ($dc) { echo '<div class="scroll-x"><table><tr><th>商品</th><th>取引先が確認した版</th></tr>'; foreach ($dc as $x) echo '<tr><td><a href="' . h(khy_u('product', array('id' => $x['p']['id']))) . '">' . h(khy_pname($x['p'])) . '</a></td><td>' . ($x['v'] ? '第' . (int)$x['v']['ver'] . '版（' . h($x['v']['approved_on']) . '）にカシューナッツが無い' : 'まだ確認を取っていない') . '</td></tr>'; echo '</table></div><p class="mut" style="margin-top:6px">' . h(KHY_CASHEW_UNTIL) . ' までに製造したものまでは、前の表示でよい経過措置です（令和8年内閣府令第34号 附則 第2条）。包材の作り直しの時期を取引先と決めてください。</p>'; } else echo '<p class="mut">ありません。</p>';
    echo '</div>' . $hd('prod', '直す・確かめることがある商品', count($dp), $csv('due_prod'));
    echo $dp ? '<div class="scroll-x"><table><tr><th>商品</th><th>状態</th><th>確かめること</th></tr>' . implode('', array_map('khy_due_prod_row', $dp)) . '</table></div>' : '<p class="mut">ありません。</p>';
    echo '</div>' . $hd('wait', '取引先の確認待ちの表示の案', count($dw), '');
    if ($dw) { echo '<div class="scroll-x"><table><tr><th>商品</th><th>最後に直した日</th></tr>'; foreach ($dw as $p) echo '<tr><td><a href="' . h(khy_u('product', array('id' => $p['id']))) . '">' . h(khy_pname($p)) . '</a></td><td class="d">' . h(substr((string)$p['updated_at'], 0, 10)) . '</td></tr>'; echo '</table></div>'; } else echo '<p class="mut">ありません。</p>';
    echo '</div>' . $hd('spec', '規格書を見直したい原材料（' . khy_conf('spec') . 'か月より前・日付なし）', count($ds), $csv('due_spec'));
    if ($ds) { echo '<div class="scroll-x"><table><tr><th>原材料</th><th>仕入先</th><th>規格書の日付</th><th class="n">使っている商品</th></tr>'; foreach ($ds as $i) echo '<tr><td><a href="' . h(khy_u('ing', array('id' => $i['id']))) . '">' . h($i['name']) . '</a></td><td>' . h($i['supplier']) . '</td><td class="d">' . h($i['spec_on'] ?: '（日付なし）') . '</td><td class="n">' . (int)$i['n'] . '</td></tr>'; echo '</table></div>'; } else echo '<p class="mut">ありません。</p>';
    echo '</div>' . $hd('draft', 'AI の下書きの原材料（確かめ待ち）', count($dd), '');
    if ($dd) { echo '<div class="scroll-x"><table><tr><th>原材料</th><th>下書きを作った者</th><th>作った日</th></tr>'; foreach ($dd as $i) echo '<tr><td><a href="' . h(khy_u('ing', array('id' => $i['id']))) . '">' . h($i['name']) . '</a></td><td>' . h($i['draft_by']) . '</td><td class="d">' . h(substr((string)$i['created_at'], 0, 10)) . '</td></tr>'; echo '</table></div>'; } else echo '<p class="mut">ありません。</p>';
    echo '</div>' . $hd('haccp', '衛生管理の記録に抜け・問題がある取引先（直近' . khy_conf('haccp') . '日・今日を除く）', count($dh), $csv('due_haccp'));
    if ($dh) { echo '<div class="scroll-x"><table><tr><th>取引先</th><th>記録が無い日</th><th class="n">問題あり</th></tr>'; foreach ($dh as $x) echo '<tr><td><a href="' . h(khy_u('haccp', array('client' => $x['c']['id']))) . '">' . h($x['c']['name']) . '</a></td><td>' . h($x['miss'] ? implode('・', array_map(fn($d) => (int)substr($d, 5, 2) . '/' . (int)substr($d, 8), $x['miss'])) : 'なし') . '</td><td class="n">' . (int)$x['ng'] . '</td></tr>'; echo '</table></div>'; } else echo '<p class="mut">ありません。</p>';
    echo '</div>';
    khy_foot();
}

/* ----- CSV ----- */
function khy_csv_out(string $name)
{
    header('Content-Type: text/csv; charset=utf-8'); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name . '_' . date('Ymd') . '.csv'));
    $o = fopen('php://output', 'w'); fwrite($o, "\xEF\xBB\xBF"); return $o;
}
function khy_put($o, array $row): void { fputcsv($o, array_map('strval', $row), ',', '"', '\\'); }
function khy_page_csv(): void
{
    $t = (string)($_GET['t'] ?? '');
    $map = array('clients' => '取引先', 'ingredients' => '原材料', 'products' => '商品と表示の案', 'haccp' => '衛生管理の記録', 'due' => '確かめること', 'due_prod' => '商品の確かめること', 'due_spec' => '規格書の見直し', 'due_haccp' => '衛生管理の記録の抜け');
    if (!isset($map[$t])) { khy_404(); return; }
    if ($t === 'haccp') { $c = khy_get('clients', (int)($_GET['client'] ?? 0)); if (!$c) { khy_404(); return; } }
    $o = khy_csv_out($map[$t]);
    if ($t === 'clients') {
        khy_put($o, array('取引先ID', '名前', 'ふりがな', '担当', '電話', 'メール', '都道府県', '住所', '表示に載せる名前', 'その住所', '小規模の事業者', '商品の数', 'メモ'));
        foreach (khy_all('SELECT * FROM clients ORDER BY kana, name') as $c) khy_put($o, array($c['id'], $c['name'], $c['kana'], $c['person'], $c['tel'], $c['email'], $c['pref'], $c['address'], $c['label_name'], $c['label_addr'], (int)$c['small'] ? 'はい' : '', khy_one('SELECT COUNT(*) n FROM products WHERE client_id = ?', array((int)$c['id']))['n'], $c['note']));
    } elseif ($t === 'ingredients') {
        khy_put($o, array('原材料ID', '名前', '種類', '中身', 'アレルゲン', 'アレルゲンを確かめた', '熱量', 'たんぱく質', '脂質', '炭水化物', 'ナトリウム', '原産地', '仕入先', '規格書の日付', '出どころ', '状態'));
        foreach (khy_all('SELECT * FROM ingredients ORDER BY kind, name') as $i) khy_put($o, array($i['id'], $i['name'], khy_ing_kinds()[$i['kind']] ?? '', $i['sub'], implode('・', array_map('khy_allergen_name', khy_ing_allergens($i))) ?: 'なし', (int)$i['allergen_ok'] ? 'はい' : '', $i['kcal'], $i['prot'], $i['fat'], $i['carb'], $i['na_mg'], $i['origin'], $i['supplier'], $i['spec_on'], $i['nut_src'], $i['status'] === 'draft' ? 'AI の下書き' : ''));
    } elseif ($t === 'products') {
        khy_put($o, array('商品ID', '取引先', '商品名', '状態', '名称', '原材料名', '添加物', '内容量', '期限', '保存方法', '製造者', 'アレルゲン（義務）', 'アレルゲン（推奨）', '栄養成分の単位', '熱量', 'たんぱく質', '脂質', '炭水化物', '食塩相当量', '確かめること', '確認した版', '確認した日'));
        foreach (khy_products() as $p) { $L = khy_label($p); $r = array(); foreach ($L['rows'] as [$k, $x]) $r[$k] = $x; $v = khy_last_version((int)$p['id']);
            khy_put($o, array($p['id'], khy_cname((int)$p['client_id']), $p['title'], khy_status_list()[$p['status']] ?? '', $r['名称'] ?? '', $r['原材料名'] ?? '', $r['添加物'] ?? '', $r['内容量'] ?? '', ($p['kigen_kind'] !== '' ? khy_kigen_kinds()[$p['kigen_kind']] . ' 製造日から' . $p['kigen_days'] . '日' : ''), $r['保存方法'] ?? '', $r['製造者'] ?? '', implode('・', $L['gimu']), implode('・', $L['rec']), $L['nut_head'], $L['nut'][0][1], $L['nut'][1][1], $L['nut'][2][1], $L['nut'][3][1], $L['nut'][4][1], implode('／', array_map(fn($c) => $c[1], array_filter($L['checks'], fn($c) => $c[0] !== 'info'))), $v ? $v['ver'] : '', $v ? $v['approved_on'] : '')); }
    } elseif ($t === 'haccp') {
        $cid = (int)$_GET['client']; $ym = khy_ym((string)($_GET['ym'] ?? '')) ?: substr(khy_today(), 0, 7);
        khy_put($o, array('日', '項目', '種類', '結果', '測った値・見たこと', '措置', '確認した人'));
        foreach (khy_all('SELECT r.*, i.name, i.kind FROM haccp_records r JOIN haccp_items i ON i.id = r.item_id WHERE i.client_id = ? AND r.day LIKE ? ORDER BY r.day, CAST(i."sort" AS REAL), i.id', array($cid, $ym . '-%')) as $r) khy_put($o, array($r['day'], $r['name'], khy_haccp_kinds()[$r['kind']] ?? '', khy_haccp_results()[$r['result']] ?? '', $r['value'], $r['action'], $r['checker']));
    } else {
        khy_put($o, array('区分', '対象', '中身'));
        $all = $t === 'due';
        if ($all) foreach (khy_due_cashew() as $x) khy_put($o, array('カシューナッツの切り替え', khy_pname($x['p']), $x['v'] ? '第' . $x['v']['ver'] . '版に無い' : '確認を取っていない'));
        if ($all || $t === 'due_prod') foreach (khy_due_products() as $x) foreach ($x['checks'] as $c) khy_put($o, array($c[0] === 'todo' ? '直す' : '確かめる', khy_pname($x['p']), $c[1]));
        if ($all) foreach (khy_due_wait() as $p) khy_put($o, array('取引先の確認待ち', khy_pname($p), ''));
        if ($all || $t === 'due_spec') foreach (khy_due_spec() as $i) khy_put($o, array('規格書の見直し', $i['name'], $i['spec_on'] ?: '日付なし'));
        if ($all || $t === 'due_haccp') foreach (khy_due_haccp() as $x) khy_put($o, array('衛生管理の記録', $x['c']['name'], '記録が無い日 ' . implode('・', $x['miss']) . '／問題あり ' . $x['ng'] . '件'));
    }
    fclose($o);
}

/* ================= AI（MCP）の窓口 ================= */
function khy_api_mcp(): void
{
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $out = function (int $c, array $a): void { http_response_code($c); echo json_encode($a, JSON_UNESCAPED_UNICODE); };
    $tok = (string)KHY_API_TOKEN;
    if ($tok === '' || KHY_DEMO) { $out(404, array('ok' => false, 'error' => 'AI の窓口は閉じています（KHY_API_TOKEN が空）')); return; }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { $out(405, array('ok' => false, 'error' => 'POST で呼んでください')); return; }
    $ff = khy_dir() . '/mcp_fail.json'; $now = time(); $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
    $fails = is_file($ff) ? (json_decode((string)file_get_contents($ff), true) ?: array()) : array();
    $mine = array_values(array_filter($fails[$ip] ?? array(), fn($t) => $t > $now - 600));
    if (count($mine) >= 10) { $out(429, array('ok' => false, 'error' => '合言葉の間違いが続いたため、しばらく止めています')); return; }
    $sent = (string)($_SERVER['HTTP_X_KHYOUJI_TOKEN'] ?? '');
    if ($sent === '' || !hash_equals($tok, $sent)) { $mine[] = $now; $fails[$ip] = $mine; @file_put_contents($ff, json_encode($fails), LOCK_EX); usleep(300000); $out(401, array('ok' => false, 'error' => '合言葉（トークン）が違います')); return; }
    $in = json_decode((string)file_get_contents('php://input'), true);
    if (!is_array($in)) { $out(400, array('ok' => false, 'error' => '本文は JSON で送ってください')); return; }
    $res = khy_mcp_cmd((string)($in['cmd'] ?? ''), is_array($in['args'] ?? null) ? $in['args'] : array());
    if (isset($res['_error'])) { $out($res['_code'], array('ok' => false, 'error' => $res['_error'])); return; }
    $out(200, array('ok' => true, 'result' => $res));
}
function khy_mcp_ing(array $i): array
{
    return array('id' => (int)$i['id'], 'name' => $i['name'], 'kind' => khy_ing_kinds()[$i['kind']] ?? '', 'sub' => $i['sub'], 'allergens' => array_map('khy_allergen_name', khy_ing_allergens($i)), 'allergens_checked' => (bool)(int)$i['allergen_ok'],
        'per100g' => array('kcal' => khy_num((string)$i['kcal']), 'protein_g' => khy_num((string)$i['prot']), 'fat_g' => khy_num((string)$i['fat']), 'carb_g' => khy_num((string)$i['carb']), 'sodium_mg' => khy_num((string)$i['na_mg'])), 'origin' => $i['origin'], 'supplier' => $i['supplier'], 'spec_on' => $i['spec_on'] ?: null, 'is_ai_draft' => $i['status'] === 'draft');
}
/** MCP の命令（試験から直接呼べるように分けてある）。読むだけ＋原材料の下書き（人が画面で確かめるまで配合に使えない）。 */
function khy_mcp_cmd(string $cmd, array $a): array
{
    $note = '表示の案は、入れた原材料・配合と、条文・消費者庁の資料で確かめた決まりから組み立てた案で、法令に適合することを保証しない。最終判断は表示内容に責任を有する事業者。栄養成分は原材料の値から計算した推定値。';
    if ($cmd === 'summary') return array('today' => khy_today(), 'org' => KHY_ORG_NAME, 'clients' => (int)khy_one('SELECT COUNT(*) n FROM clients')['n'], 'products' => (int)khy_one('SELECT COUNT(*) n FROM products')['n'], 'ingredients' => (int)khy_one("SELECT COUNT(*) n FROM ingredients WHERE status = ''")['n'],
        'products_with_checks' => count(khy_due_products()), 'cashew_not_switched' => count(khy_due_cashew()), 'waiting_client_approval' => count(khy_due_wait()), 'specs_to_review' => count(khy_due_spec()), 'ai_drafts_waiting' => count(khy_ing_drafts()), 'haccp_gaps' => count(khy_due_haccp()),
        'settings' => array('spec_review_months' => khy_conf('spec'), 'haccp_gap_days' => khy_conf('haccp')), 'note' => $note);
    if ($cmd === 'due') return array('today' => khy_today(),
        'cashew_not_switched' => array_map(fn($x) => array('product_id' => (int)$x['p']['id'], 'product' => khy_pname($x['p']), 'approved_version' => $x['v'] ? (int)$x['v']['ver'] : null, 'transition_until' => KHY_CASHEW_UNTIL), khy_due_cashew()),
        'products' => array_map(fn($x) => array('product_id' => (int)$x['p']['id'], 'product' => khy_pname($x['p']), 'checks' => array_map(fn($c) => array('level' => $c[0], 'what' => $c[1], 'basis' => $c[2]), $x['checks'])), khy_due_products()),
        'waiting_client_approval' => array_map(fn($p) => array('product_id' => (int)$p['id'], 'product' => khy_pname($p)), khy_due_wait()),
        'specs_to_review' => array_map(fn($i) => array('ingredient_id' => (int)$i['id'], 'name' => $i['name'], 'spec_on' => $i['spec_on'] ?: null, 'used_in' => (int)$i['n']), khy_due_spec()),
        'haccp_gaps' => array_map(fn($x) => array('client_id' => (int)$x['c']['id'], 'client' => $x['c']['name'], 'days_without_record' => $x['miss'], 'problems' => $x['ng']), khy_due_haccp()), 'note' => $note);
    if ($cmd === 'clients') return array('clients' => array_map(fn($c) => array('id' => (int)$c['id'], 'name' => $c['name'], 'person' => $c['person'], 'small_business' => (bool)(int)$c['small'], 'products' => array_map(fn($p) => array('id' => (int)$p['id'], 'title' => $p['title'], 'status' => khy_status_list()[$p['status']] ?? ''), khy_all('SELECT * FROM products WHERE client_id = ?', array((int)$c['id'])))), khy_all('SELECT * FROM clients ORDER BY kana, name')), 'note' => $note);
    if ($cmd === 'products') {
        if (!empty($a['product_id'])) {
            $p = khy_get('products', (int)$a['product_id']); if (!$p) return array('_error' => '商品が見つかりません: ' . (int)$a['product_id'], '_code' => 404);
            $L = khy_label($p); $v = khy_last_version((int)$p['id']);
            return array('product' => array('id' => (int)$p['id'], 'client' => khy_cname((int)$p['client_id']), 'title' => $p['title'], 'status' => khy_status_list()[$p['status']] ?? '', 'label_rows' => array_map(fn($r) => array('item' => $r[0], 'text' => $r[1]), $L['rows']),
                'allergens_required' => $L['gimu'], 'allergens_recommended' => $L['rec'], 'nutrition' => array('per' => $L['nut_head'], 'values' => array_map(fn($n) => array('item' => $n[0], 'value' => $n[1], 'unit' => $n[2]), $L['nut']), 'note' => $L['nut_note'], 'complete' => (bool)$L['nut_ok']), 'contamination_notice' => $L['contam'],
                'recipe' => array_map(fn($l) => array('ingredient_id' => (int)$l['id'], 'name' => $l['name'], 'grams' => (float)$l['grams']), $L['lines']), 'checks' => array_map(fn($c) => array('level' => $c[0], 'what' => $c[1], 'basis' => $c[2]), $L['checks']),
                'approved' => $v ? array('version' => (int)$v['ver'], 'on' => $v['approved_on'], 'by' => $v['approved_by'], 'matches_current' => $v['hash'] === khy_recipe_hash((int)$p['id'])) : null), 'note' => $note);
        }
        return array('products' => array_map(fn($p) => array('id' => (int)$p['id'], 'client' => khy_cname((int)$p['client_id']), 'title' => $p['title'], 'status' => khy_status_list()[$p['status']] ?? '', 'allergens' => array_map('khy_allergen_name', khy_label($p)['allergens'])), khy_products()), 'note' => $note);
    }
    if ($cmd === 'ingredients') {
        $sql = 'SELECT * FROM ingredients WHERE 1=1'; $p = array();
        if (($a['state'] ?? '') === 'draft') $sql .= " AND status = 'draft'"; elseif (($a['state'] ?? '') !== 'all') $sql .= " AND status = ''";
        if (!empty($a['q'])) { $sql .= ' AND name LIKE ?'; $p[] = '%' . (string)$a['q'] . '%'; }
        return array('ingredients' => array_map('khy_mcp_ing', khy_all($sql . ' ORDER BY kind, name LIMIT 500', $p)), 'note' => $note);
    }
    if ($cmd === 'haccp') {
        $c = khy_get('clients', (int)($a['client_id'] ?? 0)); if (!$c) return array('_error' => 'client_id の取引先が見つかりません', '_code' => 400);
        $ym = khy_ym((string)($a['month'] ?? '')) ?: substr(khy_today(), 0, 7);
        return array('client' => $c['name'], 'month' => $ym, 'items' => array_map(fn($i) => array('id' => (int)$i['id'], 'kind' => khy_haccp_kinds()[$i['kind']] ?? '', 'name' => $i['name'], 'when' => $i['when'], 'how' => $i['how'], 'if_problem' => $i['ng']), khy_hitems((int)$c['id'])),
            'records' => array_map(fn($r) => array('day' => $r['day'], 'item' => $r['name'], 'result' => khy_haccp_results()[$r['result']] ?? '', 'value' => $r['value'], 'action' => $r['action'], 'checker' => $r['checker']), khy_all('SELECT r.*, i.name FROM haccp_records r JOIN haccp_items i ON i.id = r.item_id WHERE i.client_id = ? AND r.day LIKE ? ORDER BY r.day', array((int)$c['id'], $ym . '-%'))), 'note' => '記録は人が画面で付ける。AI は読むだけ。');
    }
    if ($cmd === 'draft_ingredient') {
        $name = mb_substr(trim((string)($a['name'] ?? '')), 0, 120); if ($name === '') return array('_error' => 'name（表示に使う名前）を入れてください', '_code' => 400);
        $algs = array(); $bad = array();
        foreach ((array)($a['allergens'] ?? array()) as $w) { [$k, $b] = khy_parse_algs((string)$w); $algs = array_merge($algs, $k); $bad = array_merge($bad, $b); }
        $v = array('name' => $name, 'kind' => ($a['kind'] ?? '') === 'tenka' ? 'tenka' : 'gen', 'sub' => mb_substr((string)($a['sub'] ?? ''), 0, 300), 'supplier' => mb_substr((string)($a['supplier'] ?? ''), 0, 120), 'origin' => mb_substr((string)($a['origin'] ?? ''), 0, 120),
            'spec_on' => khy_date((string)($a['spec_on'] ?? '')), 'nut_src' => mb_substr((string)($a['source'] ?? ''), 0, 120), 'allergens' => json_encode(array_values(array_unique($algs))), 'allergen_ok' => 0, 'status' => 'draft', 'draft_by' => mb_substr(trim((string)($a['by'] ?? 'AI の窓口')), 0, 60),
            'note' => mb_substr((string)($a['note'] ?? ''), 0, 2000));
        if ($v['origin'] !== '') $v['origin_kind'] = preg_match('/製造/u', $v['origin']) ? 'seizo' : 'sansan';
        foreach (array('kcal' => 'kcal', 'prot' => 'protein_g', 'fat' => 'fat_g', 'carb' => 'carb_g', 'na_mg' => 'sodium_mg') as $k => $ak) { $x = isset($a[$ak]) ? khy_num((string)$a[$ak]) : null; $v[$k] = $x === null ? '' : khy_fmt($x, 3); }
        $id = khy_insert('ingredients', $v);
        return array('draft_id' => $id, 'name' => $name, 'unread_allergen_words' => array_values(array_unique($bad)), 'review' => '台帳の「原材料」の「AI の下書き」で、人が規格書と見比べて「確かめて登録する」を押すまで、配合に使えず、表示の案にも入りません。アレルゲンを確かめた印は人が付けます。', 'path' => '?p=ing&id=' . $id);
    }
    if ($cmd === 'rules') return array('allergens_required' => array_values(array_map(fn($x) => $x['name'], array_filter(khy_allergens(), fn($x) => $x['gimu']))), 'allergens_recommended' => array_values(array_map(fn($x) => $x['name'], array_filter(khy_allergens(), fn($x) => !$x['gimu']))),
        'cashew' => array('from' => KHY_CASHEW_FROM, 'transition_until' => KHY_CASHEW_UNTIL, 'basis' => '令和8年内閣府令第34号 附則 第2条'), 'salt_factor' => KHY_SALT_FACTOR,
        'nutrition_digits' => array_map(fn($n) => array('item' => $n['label'], 'min_digit' => $n['dec'] === 0 ? '1の位' : '小数第1位', 'zero_under_per100g' => $n['zero']), array_values(khy_nutrients())), 'estimate_wording' => array('推定値', 'この表示値は、目安です。'),
        'order' => '原材料・添加物はそれぞれ重量の割合の高い順（食品表示基準 第3条第1項の表）', 'origin' => '重量の割合がいちばん高い原材料の原産地（第3条第2項の表 原料原産地名）', 'haccp' => '衛生管理計画の作成・記録と保存・検証（食品衛生法施行規則 第66条の2第3項）',
        'laws' => array_values(array_map(fn($l) => $l['name'] . '（' . $l['ver'] . '）', khy_laws())), 'sources' => khy_sources(), 'not_held' => '栄養成分の値（成分表）・個別の食品の名称の基準・添加物の用途名の一覧・遺伝子組換えは持っていない。', 'note' => $note);
    return array('_error' => '知らない cmd です: ' . $cmd, '_code' => 400);
}

/* ================= デモの見本 ================= */
function khy_demo_seed(PDO $db): void
{
    $f = KHY_HOME . '/demo_seed/seed.php';
    if (is_file($f)) { require $f; khy_demo_seed_run($db); }
}
