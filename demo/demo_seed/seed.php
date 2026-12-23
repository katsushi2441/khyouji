<?php
/**
 * デモの見本（架空の食品製造会社「くらげ食品」と取引先3件・自社）。会社・人・住所・商品・栄養成分の値は、どれも架空の見本。
 * 日付は開いた日から数えるので、いつ開いても、規格書の古い原材料・衛生管理の記録の抜け・確認のあとの配合の変更・カシューナッツの切り替えの漏れが出る。
 */
function khy_demo_seed_run(PDO $db): void
{
    $t = khy_today(); $d = fn(int $n) => khy_add_days($t, $n);
    $cl = function (array $v): int { return khy_insert('clients', $v + array('kana' => '', 'person' => '', 'tel' => '', 'email' => '', 'pref' => '', 'address' => '', 'label_name' => '', 'label_addr' => '', 'small' => 0, 'note' => '')); };
    $bake = $cl(array('name' => '見本ベーカリー（架空）', 'kana' => 'みほんべーかりー', 'person' => '見本 花子', 'tel' => '000-0000-0001', 'pref' => '愛知県', 'address' => '見本市見本町1-2（架空）', 'label_name' => '販売者 見本ベーカリー（架空）', 'label_addr' => '愛知県見本市見本町1-2', 'small' => 1, 'note' => '焼き菓子を店頭とネットで販売。包材は年2回まとめて作る。'));
    $cafe = $cl(array('name' => 'くらげ珈琲店（架空）', 'kana' => 'くらげこーひーてん', 'person' => '海月 一郎', 'tel' => '000-0000-0002', 'pref' => '愛知県', 'address' => '見本市海月町3-4（架空）', 'small' => 1, 'note' => 'マフィンを近くのスーパーにも納めたい。'));
    $farm = $cl(array('name' => '海月農園（架空）', 'kana' => 'くらげのうえん', 'person' => '日向 次郎', 'tel' => '000-0000-0003', 'pref' => '岐阜県', 'address' => '見本郡見本村5（架空）', 'label_name' => '販売者 海月農園（架空）', 'label_addr' => '岐阜県見本郡見本村5', 'note' => '自分の畑のいちごでジャムを作って道の駅で売る。'));
    $self = $cl(array('name' => 'くらげ食品（自社・デモ）', 'kana' => 'くらげしょくひん', 'person' => '品質担当', 'note' => '自社の製造所の衛生管理の記録もここに付ける。'));

    $src = '見本の値（架空）';
    $ing = function (string $name, array $alg, array $n, array $more = array()) use ($src, $d): int {
        return khy_insert('ingredients', array_merge(array('name' => $name, 'kind' => 'gen', 'sub' => '', 'origin_kind' => '', 'origin' => '', 'spec_on' => $d(-60), 'allergen_ok' => 1, 'allergens' => json_encode($alg),
            'kcal' => $n[0] ?? '', 'prot' => $n[1] ?? '', 'fat' => $n[2] ?? '', 'carb' => $n[3] ?? '', 'na_mg' => $n[4] ?? '', 'nut_src' => $src, 'supplier' => '見本商事（架空）', 'note' => '', 'status' => '', 'draft_by' => ''), $more));
    };
    $I = array();
    $I['komugi'] = $ing('薄力粉', array('komugi'), array('349', '8.3', '1.5', '75.8', '0'), array('origin_kind' => 'seizo', 'origin' => '国内製造', 'supplier' => '見本製粉（架空）'));
    $I['butter'] = $ing('バター', array('nyu'), array('700', '0.6', '81', '0.2', '750'));
    $I['sato'] = $ing('砂糖', array(), array('391', '0', '0', '99.3', '1'));
    $I['tamago'] = $ing('鶏卵', array('tamago'), array('142', '12.2', '10.2', '0.4', '140'), array('origin_kind' => 'sansan', 'origin' => '国産'));
    $I['kurumi'] = $ing('くるみ', array('kurumi'), array('713', '14.6', '68.8', '11.7', '4'), array('origin_kind' => 'sansan', 'origin' => 'アメリカ'));
    $I['almond'] = $ing('アーモンド', array('almond'), array('609', '19.6', '51.8', '20.9', '1'));
    $I['cashew'] = $ing('カシューナッツ', array('cashew'), array('591', '19.8', '47.6', '26.7', '220'));
    $I['oats'] = $ing('オーツ麦', array(), array('350', '13.7', '5.7', '69.1', '3'), array('origin_kind' => 'sansan', 'origin' => 'オーストラリア'));
    $I['honey'] = $ing('はちみつ', array(), array('329', '0.3', '0', '81.9', '2'));
    $I['oil'] = $ing('植物油脂', array(), array('900', '0', '100', '0', '0'), array('sub' => 'パーム油、なたね油', 'spec_on' => $d(-610)));
    $I['salt'] = $ing('食塩', array(), array('0', '0', '0', '0', '39000'));
    $I['pista'] = $ing('ピスタチオ', array('pistachio'), array('617', '17.4', '56.1', '20.9', '270'));
    $I['milk'] = $ing('牛乳', array('nyu'), array('61', '3.3', '3.8', '4.8', '41'), array('origin_kind' => 'sansan', 'origin' => '国産'));
    $I['choco'] = $ing('チョコレート', array('nyu', 'daizu'), array('550', '6.9', '34.1', '55.8', '64'), array('sub' => '砂糖、カカオマス、全粉乳、ココアバター'));
    $I['nuts'] = $ing('ミックスナッツ', array(), array('600', '18', '52', '20', '150'), array('allergen_ok' => 0, 'spec_on' => '', 'note' => '仕入先から規格書を取り寄せ中'));
    $I['ichigo'] = $ing('いちご', array(), array('31', '0.9', '0.1', '8.5', '0'), array('origin_kind' => 'sansan', 'origin' => '岐阜県産', 'supplier' => '海月農園（架空）'));
    $I['gran'] = $ing('グラニュー糖', array(), array('393', '0', '0', '100', '0'));
    $I['lemon'] = $ing('レモン果汁', array(), array('24', '0.4', '0.2', '8.6', '2'));
    $I['pectin'] = $ing('ゲル化剤（ペクチン）', array(), array('0', '0', '0', '0', '0'), array('kind' => 'tenka'));
    $I['bp'] = $ing('膨張剤', array(), array('0', '0', '0', '0', '0'), array('kind' => 'tenka'));
    $I['emul'] = $ing('乳化剤', array('daizu'), array('0', '0', '0', '0', '0'), array('kind' => 'tenka'));
    $I['kouryo'] = $ing('香料', array(), array(), array('kind' => 'tenka'));
    khy_insert('ingredients', array('name' => 'コーヒー粉末', 'kind' => 'gen', 'allergens' => '[]', 'allergen_ok' => 0, 'kcal' => '', 'origin' => 'ブラジル', 'origin_kind' => 'sansan', 'supplier' => '見本珈琲（架空）', 'spec_on' => $d(-10), 'status' => 'draft', 'draft_by' => 'Claude（デモの見本）', 'note' => '規格書の PDF から AI が下書きした原材料（デモ）。'));

    $prod = function (int $cid, array $v, array $recipe, array $contam = array()) {
        $id = khy_insert('products', $v + array('client_id' => $cid, 'status' => 'draft', 'name' => '', 'content' => '', 'hozon' => '直射日光・高温多湿を避けて保存してください', 'kigen_kind' => 'shomi', 'kigen_days' => '', 'kigen_place' => '欄外に記載', 'maker_name' => '', 'maker_addr' => '', 'allergen_mode' => 'kobetsu', 'tenka_mode' => 'col', 'small_area' => 0,
            'unit_g' => '', 'unit_label' => '', 'yield_g' => '', 'nut_note' => '', 'seller' => 'self', 'note' => '', 'contam' => json_encode($contam), 'recipe_at' => khy_now()));
        $n = 0; foreach ($recipe as $iid => $g) khy_exec('INSERT INTO recipe (product_id, ingredient_id, grams, sort) VALUES (?, ?, ?, ?)', array($id, $iid, $g, $n++));
        return $id;
    };
    $approve = function (int $pid, string $on, string $by, ?array $algs = null, ?string $hash = null) {
        $p = khy_get('products', $pid); $L = khy_label($p);
        $snap = array('rows' => $L['rows'], 'allergens' => $algs ?? $L['allergens'], 'nut' => $L['nut'], 'nut_head' => $L['nut_head'], 'nut_note' => $L['nut_note'], 'contam' => $L['contam'], 'per100' => $L['per100'], 'recipe' => array_map(fn($l) => array($l['name'], (float)$l['grams']), $L['lines']));
        khy_insert('versions', array('product_id' => $pid, 'ver' => 1, 'label' => json_encode($snap, JSON_UNESCAPED_UNICODE), 'hash' => $hash ?? khy_recipe_hash($pid), 'approved_on' => $on, 'approved_by' => $by, 'note' => 'デモの見本'));
        khy_update('products', $pid, array('status' => 'ok'));
    };
    // 見本ベーカリー：くるみクッキー（確認済み・そのまま）
    $p1 = $prod($bake, array('title' => 'くるみクッキー', 'name' => '焼菓子', 'content' => '6枚', 'kigen_days' => '60', 'unit_g' => '12', 'unit_label' => '1枚', 'yield_g' => '230'),
        array($I['komugi'] => 100, $I['butter'] => 60, $I['sato'] => 45, $I['kurumi'] => 30, $I['tamago'] => 20, $I['salt'] => 0.5, $I['bp'] => 1), array('rakkasei', 'cashew'));
    $approve($p1, $d(-40), '見本 花子');
    // 見本ベーカリー：カシューナッツのグラノーラ（2026年2月に確認・その版にカシューナッツが無い）
    $p2 = $prod($bake, array('title' => 'カシューナッツのグラノーラ', 'name' => 'シリアル食品', 'content' => '200g', 'kigen_days' => '120', 'yield_g' => '170'),
        array($I['oats'] => 100, $I['cashew'] => 30, $I['honey'] => 25, $I['almond'] => 15, $I['oil'] => 15, $I['salt'] => 0.5));
    $approve($p2, '2026-02-10', '見本 花子', array('almond'));
    // 見本ベーカリー：ピスタチオのフィナンシェ（確認待ち・香料の値が無い）
    $p3 = $prod($bake, array('title' => 'ピスタチオのフィナンシェ', 'name' => '焼菓子', 'content' => '1個', 'kigen_days' => '30', 'unit_g' => '35', 'unit_label' => '1個', 'status' => 'wait'),
        array($I['butter'] => 50, $I['sato'] => 45, $I['tamago'] => 40, $I['almond'] => 25, $I['komugi'] => 20, $I['pista'] => 15, $I['kouryo'] => 0.2));
    // くらげ珈琲店：チョコレートマフィン（作っている・ミックスナッツの規格書が未確認・スーパーに納める）
    $prod($cafe, array('title' => 'チョコレートマフィン', 'name' => '洋菓子', 'content' => '1個', 'kigen_kind' => 'shohi', 'kigen_days' => '4', 'hozon' => '要冷蔵（10℃以下）', 'unit_g' => '80', 'unit_label' => '1個', 'yield_g' => '520', 'seller' => 'retail', 'allergen_mode' => 'ikkatsu'),
        array($I['komugi'] => 150, $I['milk'] => 120, $I['choco'] => 90, $I['tamago'] => 80, $I['sato'] => 70, $I['oil'] => 40, $I['nuts'] => 20, $I['bp'] => 5, $I['emul'] => 1));
    // 海月農園：いちごジャム（確認のあとに配合を変えた）
    $p5 = $prod($farm, array('title' => 'いちごジャム', 'name' => 'いちごジャム', 'content' => '150g', 'kigen_days' => '365', 'hozon' => '直射日光を避けて保存してください。開封後は要冷蔵', 'yield_g' => '820', 'tenka_mode' => 'slash'),
        array($I['ichigo'] => 600, $I['gran'] => 380, $I['lemon'] => 20, $I['pectin'] => 3));
    $approve($p5, $d(-120), '日向 次郎', null, 'changed-in-demo');
    // 自社：はちみつオーツクッキー（作っている・原産地が空になる例として配合の1位をはちみつにする）
    $prod($self, array('title' => 'はちみつオーツクッキー', 'name' => '焼菓子', 'content' => '8枚', 'kigen_days' => '90', 'unit_g' => '10', 'unit_label' => '1枚'),
        array($I['honey'] => 80, $I['oats'] => 70, $I['komugi'] => 50, $I['butter'] => 40, $I['salt'] => 0.3));

    // 衛生管理：自社と見本ベーカリーに見本の項目と記録（直近の2日と、5日前が抜け・12日前に問題1件）
    foreach (array($self, $bake) as $cid) {
        $ids = array(); foreach (khy_haccp_sample() as $n => $s) $ids[] = khy_insert('haccp_items', $s + array('client_id' => $cid, 'sort' => (string)($n + 1)));
        for ($i = 40; $i >= 1; $i--) {
            if (in_array($i, array(1, 2, 5), true) && $cid === $self) continue;
            if (in_array($i, array(3), true) && $cid === $bake) continue;
            $day = $d(-$i); $dow = (int)date('w', strtotime($day));
            foreach ($ids as $k => $iid) {
                $res = 'ok'; $val = ''; $act = '';
                if ($k === 1) $val = (3 + ($i % 4)) . '℃';
                if ($k === 6) $val = '中心 ' . (78 + ($i % 6)) . '℃・1分以上';
                if ($i === 12 && $k === 1) { $res = 'ng'; $val = '12℃'; $act = '扉の閉め忘れ。庫内の食品の温度を測り、10℃以下に戻ったのを確かめて使用'; }
                if ($k === 7 && $dow === 6) $res = 'na';
                if ($dow === 0) { $res = 'na'; $val = ''; $act = '休業日'; }
                khy_exec('INSERT INTO haccp_records (item_id, day, result, value, action, checker, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', array($iid, $day, $res, $val, $act, $cid === $self ? '品質 見本' : '見本 花子', khy_now(), khy_now()));
            }
        }
    }
}
