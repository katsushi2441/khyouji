<?php
/**
 * 論理の試験（画面を開かずに関数を呼ぶ）。  php tests/logic_cli.php
 * データは outputs/test_logic/（毎回作り直す）。今日を 2026-12-23 に固定して、栄養成分の数の書き方（位・0と書ける量・有効数字）、食塩相当量、
 * 原材料名の順とアレルゲンの書き方（個別・2回目の省略・代替表記・卵白・乳成分／乳由来・一括表示・／の書き方）、原料原産地、注意喚起、
 * カシューナッツの経過措置、確認のあとの変更（指紋）、原材料の CSV（見出し違い・食塩相当量から・読めないアレルゲン・Shift_JIS）、衛生管理の記録の抜け、MCP（読むだけ＋下書き）を確かめる。
 * 「php tests/logic_cli.php demo」は、デモの見本が思ったとおりに出るかを、本当の今日で確かめる。
 */
declare(strict_types=1);
error_reporting(E_ALL);
set_error_handler(function (int $no, string $msg, string $file, int $line) { if (str_starts_with($msg, 'Cannot modify header') || str_contains($msg, 'headers already sent')) return true; throw new ErrorException($msg . ' (' . basename($file) . ':' . $line . ')', 0, $no, $file, $line); });
$root = dirname(__DIR__);
$demo = ($argv[1] ?? '') === 'demo';
$dir = $root . '/outputs/test_logic' . ($demo ? '_demo' : '');
if (is_dir($dir)) exec('rm -rf ' . escapeshellarg($dir));
mkdir($dir, 0700, true);
define('KHY_DATA_DIR', $dir);
define('KHY_PASS', 'x');
define('KHY_ORG_NAME', '試験食品株式会社');
define('KHY_ORG_ADDR', '愛知県試験市1-1');
if (!$demo) define('KHY_TODAY', '2026-12-23');
require $root . '/public/khyouji.php';

$n = 0; $bad = array();
function ok(string $what, $got, $want): void
{
    global $n, $bad; $n++;
    $g = $got === $want;
    echo ($g ? '  OK  ' : '  NG  ') . $what . ': ' . json_encode($got, JSON_UNESCAPED_UNICODE) . ($g ? '' : '（答え ' . json_encode($want, JSON_UNESCAPED_UNICODE) . '）') . "\n";
    if (!$g) $bad[] = $what;
}
function fin(): void { global $n, $bad; echo "\n確かめた数: {$n}  違い: " . ($bad ? implode('・', $bad) : 'なし') . "\n"; exit($bad ? 1 : 0); }
$row = fn(array $L, string $h) => (array_values(array_filter($L['rows'], fn($r) => $r[0] === $h))[0][1] ?? null);
$has = fn(array $L, string $part) => (bool)array_filter($L['checks'], fn($c) => mb_strpos($c[1], $part) !== false);

if ($demo) {
    echo "■ デモの見本（今日 " . khy_today() . "）\n";
    require $root . '/demo/demo_seed/seed.php';
    khy_demo_seed_run(khy_db());
    ok('取引先', count(khy_all('SELECT id FROM clients')), 4);
    ok('商品', count(khy_products()), 6);
    $by = array(); foreach (khy_products() as $p) $by[$p['title']] = $p;
    $L = khy_label($by['くるみクッキー']);
    ok('くるみクッキーの原材料名', $row($L, '原材料名'), '薄力粉（国内製造、小麦を含む）、バター（乳成分を含む）、砂糖、くるみ、鶏卵、食塩');
    ok('くるみクッキーの注意喚起', $L['contam'], '本品製造工場では落花生・カシューナッツを含む製品を生産しています。');
    ok('カシューナッツの切り替えの漏れはグラノーラ1件', array_map(fn($x) => $x['p']['title'], khy_due_cashew()), array('カシューナッツのグラノーラ'));
    ok('確認待ちはフィナンシェ', array_map(fn($p) => $p['title'], khy_due_wait()), array('ピスタチオのフィナンシェ'));
    ok('いちごジャムは確認のあとに変わった', $has(khy_label($by['いちごジャム']), '確認を取り直して'), true);
    ok('マフィンは一括表示', str_ends_with((string)$row(khy_label($by['チョコレートマフィン']), '原材料名'), '（一部に小麦・卵・乳成分・大豆を含む）'), true);
    ok('マフィンはミックスナッツのアレルゲンが未確認', $has(khy_label($by['チョコレートマフィン']), 'ミックスナッツ'), true);
    ok('はちみつオーツクッキーは原産地が空', $has(khy_label($by['はちみつオーツクッキー']), '原産地'), true);
    ok('古い規格書は植物油脂とミックスナッツ', array_map(fn($i) => $i['name'], khy_due_spec()), array('ミックスナッツ', '植物油脂'));
    ok('AI の下書きは1件', count(khy_ing_drafts()), 1);
    $h = array(); foreach (khy_due_haccp() as $x) $h[$x['c']['name']] = count($x['miss']);
    ok('衛生管理の記録の抜けは2社', count($h), 2);
    ok('問題の記録（12日前）は直近7日に入らない', array_sum(array_map(fn($x) => $x['ng'], khy_due_haccp())), 0);
    fin();
}

echo "■ 栄養成分の数の書き方（ガイドライン 第6版・別表第九）\n";
ok('熱量は1の位で四捨五入', khy_nut_text('kcal', 61.5, 200), '62');
ok('熱量は100g当たり5kcal未満なら0', khy_nut_text('kcal', 4.9, 4.9), '0');
ok('たんぱく質0.5g未満（100g当たり）は0', khy_nut_text('prot', 0.04, 0.4), '0');
ok('たんぱく質 100g当たり0.5g以上で1個当たり0.3g は有効数字1桁', khy_nut_text('prot', 0.3, 3.0), '0.3');
ok('食塩相当量は小数第1位', khy_nut_text('salt', 0.46, 1.0), '0.5');
ok('食塩相当量 0.04g（100g当たり0.4g）は0.04', khy_nut_text('salt', 0.04, 0.4), '0.04');
ok('食塩相当量の0の境はナトリウム5mg（0.0127g）', khy_nut_text('salt', 0.01, 0.0126), '0');
ok('係数は2.54', KHY_SALT_FACTOR, 2.54);

echo "■ 表示の案\n";
$cid = khy_insert('clients', array('name' => '試験パン店', 'kana' => '', 'person' => '', 'tel' => '', 'email' => '', 'pref' => '', 'address' => '', 'label_name' => '', 'label_addr' => '', 'small' => 0, 'note' => ''));
$I = function (string $name, array $alg, array $nut, array $more = array()): int {
    return khy_insert('ingredients', array_merge(array('name' => $name, 'kind' => 'gen', 'sub' => '', 'origin_kind' => '', 'origin' => '', 'spec_on' => '2026-10-01', 'allergen_ok' => 1, 'allergens' => json_encode($alg),
        'kcal' => $nut[0] ?? '', 'prot' => $nut[1] ?? '', 'fat' => $nut[2] ?? '', 'carb' => $nut[3] ?? '', 'na_mg' => $nut[4] ?? '', 'nut_src' => '試験', 'supplier' => '', 'note' => '', 'status' => '', 'draft_by' => ''), $more));
};
$P = function (array $v, array $recipe) use ($cid): int {
    $id = khy_insert('products', $v + array('client_id' => $cid, 'title' => '試験', 'status' => 'draft', 'name' => '菓子', 'content' => '1個', 'hozon' => '常温', 'kigen_kind' => 'shomi', 'kigen_days' => '', 'kigen_place' => '', 'maker_name' => '', 'maker_addr' => '', 'allergen_mode' => 'kobetsu', 'tenka_mode' => 'col', 'small_area' => 0,
        'unit_g' => '', 'unit_label' => '', 'yield_g' => '', 'nut_note' => '', 'seller' => 'self', 'note' => '', 'contam' => '[]', 'recipe_at' => khy_now()));
    $k = 0; foreach ($recipe as $iid => $g) khy_exec('INSERT INTO recipe (product_id, ingredient_id, grams, sort) VALUES (?, ?, ?, ?)', array($id, $iid, $g, $k++));
    return $id;
};
$flour = $I('小麦粉', array('komugi'), array('350', '8', '1.5', '75', '0'), array('origin_kind' => 'seizo', 'origin' => '国内製造'));
$egw = $I('卵白', array('tamago'), array('44', '10', '0', '0.5', '180'));
$milk = $I('牛乳', array('nyu'), array('61', '3.3', '3.8', '4.8', '41'));
$marg = $I('マーガリン', array('nyu', 'daizu'), array('700', '0.4', '80', '0.5', '500'), array('sub' => '食用植物油脂、食塩、粉乳'));
$sugar = $I('砂糖', array(), array('390', '0', '0', '99', '1'));
$lec = $I('乳化剤', array('daizu'), array('0', '0', '0', '0', '0'), array('kind' => 'tenka'));
$cas = $I('カシューナッツ', array('cashew'), array('590', '20', '48', '27', '220'));
$whey = $I('カゼインNa', array('nyu'), array('0', '0', '0', '0', '0'), array('kind' => 'tenka'));

$p = $P(array('yield_g' => '400'), array($flour => 200, $egw => 60, $milk => 80, $marg => 50, $sugar => 40, $lec => 1));
$L = khy_label(khy_get('products', $p));
ok('重量の順・原産地・代替表記で「含む」を省く・卵白は省けない・2回目は省く', $row($L, '原材料名'), '小麦粉（国内製造）、牛乳、卵白（卵を含む）、マーガリン（食用植物油脂、食塩、粉乳、一部に大豆を含む）、砂糖');
ok('添加物は別の欄・すでに出た大豆は省く', $row($L, '添加物'), '乳化剤');
ok('アレルゲンは別表の順', $L['allergens'], array('komugi', 'tamago', 'nyu', 'daizu'));
ok('義務と推奨の分け', array($L['gimu'], $L['rec']), array(array('小麦', '卵', '乳'), array('大豆')));
ok('栄養成分は100g当たり（仕上がり400g）', $L['nut_head'], '100g当たり');
$kc = (200 * 350 + 60 * 44 + 80 * 61 + 50 * 700 + 40 * 390) / 100 / 400 * 100;
ok('熱量の計算（配合から・仕上がりの重さで割る）', $L['nut'][0][1], (string)round($kc));
ok('推定の文', $L['nut_note'], 'この表示値は、目安です。');
ok('製造者は設定の会社', $row($L, '製造者'), '試験食品株式会社 愛知県試験市1-1');

$p2 = $P(array('tenka_mode' => 'slash', 'allergen_mode' => 'ikkatsu'), array($flour => 100, $sugar => 50, $whey => 2, $lec => 1));
$L2 = khy_label(khy_get('products', $p2));
ok('／の書き方で一括表示は最後に1つ', $row($L2, '原材料名'), '小麦粉（国内製造）、砂糖／カゼインNa、乳化剤、（一部に小麦・乳成分・大豆を含む）');
$p2b = $P(array('tenka_mode' => 'slash', 'allergen_mode' => 'ikkatsu'), array($flour => 100, $sugar => 50));
ok('／の書き方で添加物が無ければ「／」を付けず原材料の後に一括表示', $row(khy_label(khy_get('products', $p2b)), '原材料名'), '小麦粉（国内製造）、砂糖、（一部に小麦を含む）');
$p3 = $P(array(), array($flour => 100, $sugar => 50, $whey => 2));
ok('添加物の乳は「乳由来」', $row(khy_label(khy_get('products', $p3)), '添加物'), 'カゼインNa（乳由来）');
$p4 = $P(array('unit_g' => '20', 'unit_label' => '1枚', 'contam' => json_encode(array('rakkasei', 'komugi'))), array($flour => 100, $sugar => 30));
$L4 = khy_label(khy_get('products', $p4));
ok('食品単位当たりの見出し', $L4['nut_head'], '1枚（20g）当たり');
ok('注意喚起は入っているアレルゲンを除く', $L4['contam'], '本品製造工場では落花生を含む製品を生産しています。');
$p5 = $P(array(), array($sugar => 100, $flour => 20));
ok('1位の原材料に原産地が無いと知らせる', $has(khy_label(khy_get('products', $p5)), '原産地・製造地が空'), true);
$noval = $I('香料', array(), array(), array('kind' => 'tenka'));
$p6 = $P(array(), array($flour => 100, $noval => 0.1));
ok('値の無い原材料を知らせる', khy_label(khy_get('products', $p6))['nut_miss'], array('香料'));

echo "■ カシューナッツと確認の版\n";
$pc = $P(array('title' => 'カシューのクッキー'), array($flour => 100, $cas => 30));
ok('確認した版が無ければ切り替えの漏れにしない', count(khy_due_cashew()), 0);
$snap = json_encode(array('allergens' => array('komugi')), JSON_UNESCAPED_UNICODE);
khy_insert('versions', array('product_id' => $pc, 'ver' => 1, 'label' => $snap, 'hash' => khy_recipe_hash($pc), 'approved_on' => '2026-03-01', 'approved_by' => '試験'));
ok('確認した版にカシューナッツが無ければ漏れ', array_map(fn($x) => (int)$x['p']['id'], khy_due_cashew()), array($pc));
$Lc = khy_label(khy_get('products', $pc));
ok('経過措置の日付つきで知らせる', $has($Lc, '2028-03-31 までに製造したもの'), true);
ok('確認のあと変わっていなければ取り直しは出ない', $has($Lc, '確認を取り直して'), false);
khy_exec('UPDATE recipe SET grams = 40 WHERE product_id = ? AND ingredient_id = ?', array($pc, $cas));
ok('配合を変えると取り直しを知らせる', $has(khy_label(khy_get('products', $pc)), '確認を取り直して'), true);
khy_exec('UPDATE recipe SET grams = 30 WHERE product_id = ? AND ingredient_id = ?', array($pc, $cas));
khy_update('ingredients', $cas, array('origin' => 'ベトナム'));
ok('原材料の中身を変えても取り直しを知らせる', $has(khy_label(khy_get('products', $pc)), '確認を取り直して'), true);

echo "■ 原材料の CSV\n";
$csv = "品名,種類,アレルゲン,エネルギー,たんぱく質,脂質,炭水化物,食塩相当量,原産国,仕入先,規格書の日付\n"
     . "全粒粉,原材料,小麦,320,13,2.7,68,0,国内製造,試験製粉,2026/9/1\n"
     . "ピーナッツバター,原材料,ピーナッツ・大豆,620,25,50,20,0.8,アメリカ,試験商事,R8.4.1\n"
     . "謎の粉,原材料,ふすま,300,10,2,60,0,,,\n";
$r = khy_import_ings($csv);
ok('3件増えて1件は読めない言葉', array($r['added'], count($r['notes'])), array(3, 1));
$pb = khy_one("SELECT * FROM ingredients WHERE name = 'ピーナッツバター'");
ok('ピーナッツは落花生', khy_ing_allergens($pb), array('rakkasei', 'daizu'));
ok('食塩相当量からナトリウム mg', $pb['na_mg'], khy_fmt(0.8 * 1000 / 2.54, 1));
ok('和暦の日付', $pb['spec_on'], '2026-04-01');
ok('読めない言葉の行は確かめた印を付けない', (int)khy_one("SELECT allergen_ok FROM ingredients WHERE name = '謎の粉'")['allergen_ok'], 0);
$r3 = khy_import_ings("名前,アレルゲン\n空欄の粉,\nなしの粉,なし\n");
ok('アレルゲンの欄が空の行は印を付けず知らせる・「なし」は印を付ける', array((int)khy_one("SELECT allergen_ok FROM ingredients WHERE name = '空欄の粉'")['allergen_ok'], (int)khy_one("SELECT allergen_ok FROM ingredients WHERE name = 'なしの粉'")['allergen_ok'], count($r3['notes'])), array(0, 1, 1));
$r2 = khy_import_ings(mb_convert_encoding("名前,アレルゲン\n全粒粉,小麦\n", 'SJIS-win', 'UTF-8'));
ok('Shift_JIS・同じ名前は上書き（仕入先が違えば別）', array($r2['added'], $r2['updated']), array(1, 0));

echo "■ 衛生管理の記録\n";
$hid = khy_insert('haccp_items', array('client_id' => $cid, 'kind' => 'general', 'name' => '冷蔵庫の温度', 'when' => '毎日', 'how' => '', 'ng' => '', 'sort' => '1'));
foreach (array(1, 2, 4, 5, 6, 7) as $i) khy_exec('INSERT INTO haccp_records (item_id, day, result) VALUES (?, ?, ?)', array($hid, khy_add_days(khy_today(), -$i), $i === 2 ? 'ng' : 'ok'));
$hx = array_values(array_filter(khy_due_haccp(), fn($x) => (int)$x['c']['id'] === $cid))[0] ?? null;
ok('3日前が抜け・問題1件', array($hx['miss'] ?? null, $hx['ng'] ?? null), array(array(khy_add_days(khy_today(), -3)), 1));

echo "■ MCP\n";
$s = khy_mcp_cmd('summary', array());
ok('概要に保証しない旨', str_contains($s['note'], '保証しない'), true);
$d = khy_mcp_cmd('draft_ingredient', array('name' => 'AI の粉', 'allergens' => array('小麦', 'なにか'), 'kcal' => 300, 'by' => 'Claude'));
ok('下書きは draft・確かめた印なし', array(khy_get('ingredients', $d['draft_id'])['status'], (int)khy_get('ingredients', $d['draft_id'])['allergen_ok']), array('draft', 0));
ok('読めない言葉を返す', $d['unread_allergen_words'], array('なにか'));
ok('下書きは原材料の一覧（登録済み）に出ない', in_array('AI の粉', array_map(fn($i) => $i['name'], khy_mcp_cmd('ingredients', array())['ingredients']), true), false);
ok('名前なしは 400', khy_mcp_cmd('draft_ingredient', array())['_code'] ?? null, 400);
ok('知らない cmd は 400', khy_mcp_cmd('delete', array())['_code'] ?? null, 400);
$pr = khy_mcp_cmd('products', array('product_id' => $pc));
ok('商品の表示の案と確認の版', array($pr['product']['approved']['version'], $pr['product']['approved']['matches_current']), array(1, false));
ok('決まり：義務9品目', count(khy_mcp_cmd('rules', array())['allergens_required']), 9);
fin();
