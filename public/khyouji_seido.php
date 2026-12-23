<?php
/**
 * Kurage 食品表示台帳 — 制度の決まり（食品表示基準のアレルゲン・栄養成分表示・原材料名・原料原産地、食品衛生法の衛生管理計画と記録）と、確かめた条文の版。
 * どの値も e-Gov 法令API の条文（下の khy_laws() の版）と、消費者庁の公表資料で確かめたものだけを持つ（出典は data/NOTICE.md）。
 * 確かめていないもの（記録の保存年数の決まった数・個別の食品の名称の基準・添加物の用途名の一覧など）は持たない。
 * この台帳が作るのは表示の「案」と記録で、法令に適合することを保証するものではない。最終判断は表示内容に責任を有する事業者が行う。
 * MIT License / (c) 株式会社エクスブリッジ
 */

/** 食塩相当量＝ナトリウムの量×2.54（食品表示基準 第3条第1項の表 栄養成分の量及び熱量の項 1の一）。ナトリウムは mg なので g にするとき 1000 で割る。 */
const KHY_SALT_FACTOR = 2.54;
/** カシューナッツを特定原材料に加えた改正（令和8年4月1日内閣府令第34号・公布の日から施行）の経過措置の終わり（附則 第2条「令和十年三月三十一日までに製造され…」）。 */
const KHY_CASHEW_FROM = '2026-04-01';
const KHY_CASHEW_UNTIL = '2028-03-31';
/** ピスタチオを特定原材料に準ずるものに加えた日（消費者庁 令和8年4月1日事務連絡「アレルゲンを含む食品に関する表示について」）。 */
const KHY_PISTACHIO_FROM = '2026-04-01';

/**
 * 特定原材料（食品表示基準 別表第十四・表示の義務）と、特定原材料に準ずるもの（「食品表示基準について」次長通知・表示の推奨）。
 * 令和8年4月時点（消費者庁「アレルギー表示について」令和8年4月1日）。key は保存に使う印、name は表示の名前。
 */
function khy_allergens(): array
{
    $g = array('ebi' => 'えび', 'cashew' => 'カシューナッツ', 'kani' => 'かに', 'kurumi' => 'くるみ', 'komugi' => '小麦', 'soba' => 'そば', 'tamago' => '卵', 'nyu' => '乳', 'rakkasei' => '落花生');
    $r = array('almond' => 'アーモンド', 'awabi' => 'あわび', 'ika' => 'いか', 'ikura' => 'いくら', 'orange' => 'オレンジ', 'kiwi' => 'キウイフルーツ', 'gyuniku' => '牛肉', 'goma' => 'ごま', 'sake' => 'さけ', 'saba' => 'さば',
        'daizu' => '大豆', 'toriniku' => '鶏肉', 'banana' => 'バナナ', 'pistachio' => 'ピスタチオ', 'butaniku' => '豚肉', 'macadamia' => 'マカダミアナッツ', 'momo' => 'もも', 'yamaimo' => 'やまいも', 'ringo' => 'りんご', 'gelatin' => 'ゼラチン');
    $o = array();
    foreach ($g as $k => $n) $o[$k] = array('name' => $n, 'gimu' => true);
    foreach ($r as $k => $n) $o[$k] = array('name' => $n, 'gimu' => false);
    return $o;
}
function khy_allergen_name(string $k): string { return khy_allergens()[$k]['name'] ?? $k; }
function khy_is_gimu(string $k): bool { return !empty(khy_allergens()[$k]['gimu']); }

/**
 * 栄養成分表示の5項目（食品表示基準 第3条第1項の表・別記様式二）。
 * dec=最小表示の位（栄養成分表示のためのガイドライン 第6版 第3の(3)ア：熱量・たんぱく質・脂質・炭水化物は1の位、食塩相当量は小数第1位）
 * zero=100g（飲料は100ml）当たりこの量に満たなければ「0」と表示できる（別表第九 第5欄。食塩相当量はナトリウム 5mg 未満）
 */
function khy_nutrients(): array
{
    return array(
        'kcal'  => array('label' => '熱量', 'unit' => 'kcal', 'dec' => 0, 'zero' => 5.0),
        'prot'  => array('label' => 'たんぱく質', 'unit' => 'g', 'dec' => 0, 'zero' => 0.5),
        'fat'   => array('label' => '脂質', 'unit' => 'g', 'dec' => 0, 'zero' => 0.5),
        'carb'  => array('label' => '炭水化物', 'unit' => 'g', 'dec' => 0, 'zero' => 0.5),
        'salt'  => array('label' => '食塩相当量', 'unit' => 'g', 'dec' => 1, 'zero' => 5.0 * KHY_SALT_FACTOR / 1000),
    );
}
/**
 * 表示する値の文字（ガイドライン 第3の(3)）。$v は食品単位当たりの値、$per100 は 100g 当たりの値（0 と表示できるかを見る）。
 * 最小表示の位で四捨五入して 0 になっても、100g 当たり「0と表示できる量」以上あれば 0 とせず、有効数字1桁以上で出す。
 * $digits は会社の設定で位を下げるとき（0 なら最小表示の位）。
 */
function khy_nut_text(string $k, float $v, float $per100, int $digits = 0): string
{
    $n = khy_nutrients()[$k]; $dec = max($n['dec'], $digits);
    if ($per100 < $n['zero']) return '0';
    $s = number_format(round($v, $dec), $dec, '.', '');
    if ((float)$s == 0.0) {   // 位を下げて有効数字1桁
        $e = (int)floor(log10(max(abs($v), 1e-9))); $d = max($dec, -$e);
        $s = number_format(round($v, $d), $d, '.', '');
    }
    return $s;
}

/** 表示の案で出す項目の名前（食品表示基準 第3条第1項の表・別記様式一の並び）。 */
function khy_label_items(): array
{
    return array('name' => '名称', 'genzai' => '原材料名', 'tenka' => '添加物', 'gensan' => '原料原産地名', 'naiyo' => '内容量', 'kigen' => '', 'hozon' => '保存方法', 'seizou' => '製造者');
}
/** 期限の種類（第3条第1項の表 消費期限又は賞味期限）。 */
function khy_kigen_kinds(): array { return array('shohi' => '消費期限', 'shomi' => '賞味期限'); }
/** 原材料の種類。 */
function khy_ing_kinds(): array { return array('gen' => '原材料', 'tenka' => '添加物'); }
/** 原産地の書き方（対象原材料が生鮮なら原産地、加工品なら製造地）。 */
function khy_origin_kinds(): array { return array('' => '（なし）', 'sansan' => '生鮮（原産地を書く）', 'seizo' => '加工品（製造地を書く）'); }
/** 表示の案の状態。 */
function khy_status_list(): array { return array('draft' => '作っている', 'wait' => '取引先の確認待ち', 'ok' => '取引先が確認した', 'stop' => '販売をやめた'); }
/** 販売する者（栄養成分表示の省略の目安に使う）。 */
function khy_sellers(): array { return array('' => '（選ぶ）', 'self' => '取引先が自分で販売する', 'retail' => '小売店・卸に納めて、その店が販売する'); }
/** 衛生管理の項目の種類（食品衛生法施行規則 別表第十七＝一般的な衛生管理・別表第十八＝重要な工程の管理）。 */
function khy_haccp_kinds(): array { return array('ippan' => '一般的な衛生管理', 'juyo' => '重要な工程の管理'); }
/** 衛生管理の記録の結果。 */
function khy_haccp_results(): array { return array('ok' => '良い', 'ng' => '問題あり（措置を書く）', 'na' => 'やっていない日'); }
/** 衛生管理計画の見本（施行規則 別表第十七・第十八の項目から、小さな菓子・惣菜の製造所でよく使う形にしたもの。法令の様式ではない）。 */
function khy_haccp_sample(): array
{
    return array(
        array('kind' => 'ippan', 'name' => '原材料の受け入れの確認', 'when' => '受け入れのとき', 'how' => '外観・におい・包装・表示・温度を見る', 'ng' => '返品し、使わない。内容を記録する'),
        array('kind' => 'ippan', 'name' => '冷蔵庫・冷凍庫の温度の確認', 'when' => '始業前・作業中', 'how' => '温度計で庫内の温度を見る', 'ng' => '原因を確かめ、食品の状態で使用の可否を決める'),
        array('kind' => 'ippan', 'name' => '交差汚染・二次汚染の防止', 'when' => '作業中', 'how' => '器具の使い分け・アレルゲンを含む製品の後の洗浄', 'ng' => '汚染のおそれのある食品は使わない'),
        array('kind' => 'ippan', 'name' => '器具等の洗浄・消毒・殺菌', 'when' => '使用の後', 'how' => '決めた手順で洗浄し消毒する', 'ng' => '使用前に再度洗浄・消毒する'),
        array('kind' => 'ippan', 'name' => 'トイレの洗浄・消毒', 'when' => '作業の前', 'how' => '決めた手順で清掃する', 'ng' => '再度清掃する'),
        array('kind' => 'ippan', 'name' => '従業員の健康管理・手洗い', 'when' => '始業前・作業中', 'how' => '体調・手の傷を確かめ、手洗いを決めた時に行う', 'ng' => '食品を扱う作業に就かせない'),
        array('kind' => 'juyo', 'name' => '加熱の確認（中心温度）', 'when' => '加熱のたび', 'how' => '中心温度計で測る・加熱の時間と温度を見る', 'ng' => '加熱を続ける・決めた温度に達しないものは出荷しない'),
        array('kind' => 'juyo', 'name' => '冷却の確認', 'when' => '冷却のたび', 'how' => '決めた時間で決めた温度まで下がったかを見る', 'ng' => '原因を確かめ、出荷の可否を決める'),
    );
}
function khy_prefs(): array
{
    return array('北海道', '青森県', '岩手県', '宮城県', '秋田県', '山形県', '福島県', '茨城県', '栃木県', '群馬県', '埼玉県', '千葉県', '東京都', '神奈川県', '新潟県', '富山県', '石川県', '福井県', '山梨県', '長野県', '岐阜県', '静岡県', '愛知県', '三重県',
        '滋賀県', '京都府', '大阪府', '兵庫県', '奈良県', '和歌山県', '鳥取県', '島根県', '岡山県', '広島県', '山口県', '徳島県', '香川県', '愛媛県', '高知県', '福岡県', '佐賀県', '長崎県', '熊本県', '大分県', '宮崎県', '鹿児島県', '沖縄県');
}

/** 確かめた法令と版（e-Gov 法令API v2 の law_revision_id）。tests/verify_egov.py が現行の版と突き合わせる。 */
function khy_laws(): array
{
    return array(
        'ho'      => array('id' => '425AC0000000070', 'name' => '食品表示法', 'ver' => '425AC0000000070_20250601_504AC0000000068'),
        'kijun'   => array('id' => '427M60000002010', 'name' => '食品表示基準', 'ver' => '427M60000002010_20261001_508M60000002089'),
        'eisei'   => array('id' => '322AC0000000233', 'name' => '食品衛生法', 'ver' => '322AC0000000233_20250601_504AC0000000068'),
        'eisei_r' => array('id' => '323M40000100023', 'name' => '食品衛生法施行規則', 'ver' => '323M40000100023_20260401_507M60000100072'),
        'eisei_c' => array('id' => '328CO0000000229', 'name' => '食品衛生法施行令', 'ver' => '328CO0000000229_20250401_506CO0000000343'),
        'kihon'   => array('id' => '338AC0000000154', 'name' => '中小企業基本法', 'ver' => '338AC0000000154_20260101_507AC0000000041'),
    );
}
function khy_law_url(string $k): string { return 'https://laws.e-gov.go.jp/law/' . khy_laws()[$k]['id']; }
/** 公表資料（法令以外で確かめたもの）。 */
function khy_sources(): array
{
    return array(
        array('name' => '消費者庁「食物アレルギー表示に関する情報」', 'url' => 'https://www.caa.go.jp/policies/policy/food_labeling/food_sanitation/allergy/', 'what' => '2026年4月1日にカシューナッツを特定原材料に追加・2024年3月28日にマカダミアナッツを準ずるものに追加しまつたけを削除'),
        array('name' => '消費者庁「アレルギー表示について」（令和8年4月時点）', 'url' => 'https://www.caa.go.jp/policies/policy/food_labeling/food_sanitation/allergy/assets/food_labeling_cms204_260401_01.pdf', 'what' => '特定原材料9品目（義務）と特定原材料に準ずるもの20品目（推奨）・個別表示が原則で一括表示も可・コンタミネーションの注意喚起・可能性表示の禁止'),
        array('name' => '消費者庁「加工食品の食物アレルギー表示ハンドブック」（事業者用・令和8年4月）', 'url' => 'https://www.caa.go.jp/policies/policy/food_labeling/food_sanitation/allergy/assets/food_labeling_cms204_260401_02.pdf', 'what' => '原材料名の直後に括弧で書く個別表示・2回目からの省略・代替表記と拡大表記（卵白・卵黄は省けない）・乳は「乳成分を含む」・添加物は「〇〇由来」・一括表示は原材料欄と添加物欄それぞれの最後・注意喚起は一括表示の枠の外'),
        array('name' => '消費者庁 事務連絡「アレルゲンを含む食品に関する表示について」（令和8年4月1日）', 'url' => 'https://www.caa.go.jp/policies/policy/food_labeling/food_sanitation/allergy/assets/food_labeling_cms204_260401_03.pdf', 'what' => 'カシューナッツの追加に2年間の経過措置・ピスタチオを特定原材料に準ずるものに追加'),
        array('name' => '消費者庁「食品表示法に基づく栄養成分表示のためのガイドライン 第6版」（令和8年10月）', 'url' => 'https://www.caa.go.jp/policies/policy/food_labeling/nutrient_declearation/business/assets/food_labeling_cms206_261001_01.pdf', 'what' => '最小表示の位（熱量・たんぱく質・脂質・炭水化物は1の位、食塩相当量は小数第1位）・0と表示できない場合は有効数字1桁以上・合理的な推定値は「推定値」か「この表示値は、目安です。」と根拠資料の保管'),
        array('name' => '消費者庁「正しく理解していますか？小規模の事業者における栄養成分表示の省略」', 'url' => 'https://www.caa.go.jp/policies/policy/food_labeling/health_promotion/business/pdf/food_labeling_cms206_20200401_05.pdf', 'what' => '小規模の事業者が製造した食品でも、小規模でない事業者が販売するときは栄養成分表示が要る'),
    );
}
