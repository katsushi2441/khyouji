<?php
// デモのトップ：Kurage 食品表示台帳 の説明。台帳の画面は khyouji.php
$base = is_file(__DIR__ . '/khyouji_seido.php') ? __DIR__ : dirname((string)$_SERVER['SCRIPT_FILENAME']);   // 手元の試験ではリンクで置くので、開いた場所の表を読む
require $base . '/khyouji_seido.php';
$url = 'https://proto.exbridge.jp/khyouji/';
$kapp = 'f7e259529a3df083';
$title = '食品表示の作成システム｜アレルゲン表示・栄養成分表示の計算と HACCP の記録（Kurage 食品表示台帳）';
$desc = '食品製造会社が取引先の食品表示の案を作るための管理システムのデモです。原材料の規格書（アレルゲン・栄養成分・原産地）と配合から、重量の順の原材料名、アレルゲンの個別表示・一括表示、栄養成分表示の計算（食塩相当量・0と書ける量・推定値の文）、注意喚起を組み立て、取引先の確認を版で残します。カシューナッツの特定原材料への追加の切り替えの漏れ、古い規格書、HACCP に沿った衛生管理の記録の抜けも一覧にします。';
$share = '【Kurage 食品表示台帳】原材料の規格書と配合から、アレルゲン表示・栄養成分表示・原材料名の案を作り、取引先の確認と HACCP の記録まで残す食品製造会社向けのシステムのデモ。';
$faq = array(
    array('アレルゲン表示が義務の品目（特定原材料）は？', '食品表示基準 別表第十四の、えび・カシューナッツ・かに・くるみ・小麦・そば・卵・乳・落花生の9品目です。カシューナッツは令和8年4月1日の内閣府令第34号で加わり、令和10年3月31日までに製造・加工・輸入される加工食品（業務用を除く）と、同日までに販売される業務用加工食品は、前の表示でもよい経過措置があります（同府令 附則第2条）。台帳は、カシューナッツを含むのに取引先が確認した版の表示に入っていない商品を一覧にします。'),
    array('表示が推奨される品目（特定原材料に準ずるもの）は？', '消費者庁の通知で、アーモンド・あわび・いか・いくら・オレンジ・キウイフルーツ・牛肉・ごま・さけ・さば・大豆・鶏肉・バナナ・ピスタチオ・豚肉・マカダミアナッツ・もも・やまいも・りんご・ゼラチンの20品目です。ピスタチオは令和8年4月1日に加わりました。台帳は義務の9品目と推奨の20品目を分けて扱います。'),
    array('アレルゲンはどう書きますか？', '原則は、原材料名の直後に括弧で「（小麦を含む）」のように書く個別表示です。同じアレルゲンは2回目から省けます。代替表記（例：「卵」は「玉子」「エッグ」）が名前に入っていれば「含む」を省けますが、卵白・卵黄は省けません。乳は「乳成分を含む」、添加物では「乳由来」と書きます。個別表示がなじまないときは、原材料欄と添加物欄の最後に「（一部に…を含む）」とまとめる一括表示にできます（消費者庁「加工食品の食物アレルギー表示ハンドブック」令和8年4月）。台帳はこの決まりで案を組み立てます。'),
    array('栄養成分表示は配合から計算できますか？', '原材料ごとの100g当たりの値（規格書・成分表から）と配合の g、仕上がりの重さから、熱量・たんぱく質・脂質・炭水化物・食塩相当量（ナトリウム×2.54）を計算します。熱量・たんぱく質・脂質・炭水化物は1の位、食塩相当量は小数第1位で、100g当たりで0と表示できる量（たんぱく質・脂質・炭水化物0.5g、ナトリウム5mg、熱量5kcal）に満たなければ0とします（食品表示基準 別表第九、栄養成分表示のためのガイドライン 第6版）。計算の値は推定値なので「この表示値は、目安です。」などの文を付け、根拠の資料を残します。'),
    array('小さなお店の商品にも栄養成分表示が要りますか？', '消費税の免税事業者と、当分の間は小規模企業者も、栄養成分表示を省略できます（食品表示基準 第3条第3項の表・附則第6条）。ただし、小規模でない小売店などがその商品を販売するときは、その店の販売には表示が要ります。台帳は取引先ごとに小規模の事業者か、どこで売るかを入れ、商品ごとに知らせます。'),
    array('取引先の確認はどう残しますか？', '表示の案を取引先に見てもらい、確認を受けた日と人を入れると、そのときの表示の案と配合を版として写して残します。そのあとで配合や原材料の中身（アレルゲン・栄養成分・原産地）が変わると、確認を取り直すように知らせます。'),
    array('HACCP の記録も付けられますか？', '食品衛生法施行規則 第66条の2で、営業者は衛生管理計画を作り、衛生管理の実施の状況を記録して保存し、効果を検証して見直すことになっています。台帳は取引先ごと（自社も）に衛生管理の項目を決め、日ごとの記録（良い・問題あり・措置）を付け、記録の無い日を一覧にし、月の記録表を印刷します。見本の項目は計画の作り方の例で、法令の様式ではありません。'),
    array('AI から使えますか？', 'Claude などから台帳を読む MCP の窓口があります。確かめることの一覧・商品の表示の案・原材料・衛生管理の記録を読めるほか、仕入先の規格書を読んで原材料の下書きを作れます。下書きは、人が画面で規格書と見比べて「確かめて登録する」を押すまで、配合にも表示の案にも入りません。'),
);
$ld = array('@context' => 'https://schema.org', '@graph' => array(
    array('@type' => 'WebPage', 'name' => $title, 'url' => $url, 'description' => $desc, 'inLanguage' => 'ja'),
    array('@type' => 'SoftwareApplication', 'name' => 'Kurage 食品表示台帳', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web（PHP）',
          'url' => $url, 'image' => $url . 'khyouji-ogp.png', 'description' => $desc, 'publisher' => array('@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/')),
    array('@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => array('@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $q[1])), $faq)),
    array('@type' => 'BreadcrumbList', 'itemListElement' => array(
        array('@type' => 'ListItem', 'position' => 1, 'name' => 'デモ一覧', 'item' => 'https://proto.exbridge.jp/'),
        array('@type' => 'ListItem', 'position' => 2, 'name' => 'Kurage 食品表示台帳', 'item' => $url))),
));
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
$gimu = array_values(array_map(fn($a) => $a['name'], array_filter(khy_allergens(), fn($a) => $a['gimu'])));
$rec = array_values(array_map(fn($a) => $a['name'], array_filter(khy_allergens(), fn($a) => !$a['gimu'])));
?><!doctype html>
<html lang="ja"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="canonical" href="<?= e($url) ?>">
<meta name="robots" content="index,follow,max-image-preview:large">
<meta name="color-scheme" content="light only">
<meta property="og:type" content="website"><meta property="og:site_name" content="株式会社エクスブリッジ">
<meta property="og:title" content="<?= e($title) ?>"><meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= e($url) ?>"><meta property="og:image" content="<?= e($url) ?>khyouji-ogp.png"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="<?= e($url) ?>khyouji-ogp.png">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<style>
:root{--b:#1f7a4d;--bd:#155c39;--ink:#16231c;--mut:#566259;--line:#d9e7dd;--paper:#f6faf7}
*{box-sizing:border-box}html,body{overflow-x:hidden;max-width:100%}
body{margin:0;background:var(--paper);color:var(--ink);font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","Hiragino Sans","Noto Sans JP",sans-serif;line-height:1.8}
img{max-width:100%;height:auto}a{color:var(--bd)}
.wrap{width:min(1060px,calc(100% - 32px));margin:0 auto}
header{background:#fff;border-bottom:1px solid var(--line)}
header .wrap{display:flex;align-items:center;gap:10px;padding:12px 0}
header a.brand{display:flex;align-items:center;gap:9px;color:var(--ink);text-decoration:none;font-weight:900}
.brand-mark{width:32px;height:32px;object-fit:contain}
.hero{display:grid;grid-template-columns:minmax(0,1.4fr) minmax(0,.8fr);gap:28px;align-items:center;padding:36px 0 18px}
.hero>*{min-width:0}
.eyebrow{display:inline-block;background:#e3f2e8;color:var(--bd);border-radius:99px;padding:4px 12px;font-size:12.5px;font-weight:900}
h1{font-size:clamp(25px,5.4vw,40px);line-height:1.35;margin:12px 0}
.lead{color:var(--mut);font-size:16.5px;margin:0 0 14px}
.mascot{width:240px;height:auto;object-fit:contain;justify-self:center}
.btns{display:flex;gap:10px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;gap:6px;background:var(--b);color:#fff;font-weight:900;text-decoration:none;padding:13px 24px;border-radius:999px;border:0;font-size:16px;font-family:inherit;cursor:pointer}
.btn.ghost{background:#fff;color:var(--bd);border:1.5px solid var(--b)}
.pshare{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 18px}
.pshare .btn{padding:7px 15px;font-size:13.5px;background:#fff;color:var(--ink);border:1.5px solid #c9d9ce}
.pshare .btn.xb{background:#16231c;color:#fff;border-color:#16231c}.pshare .ok{font-size:13px;color:var(--bd);font-weight:800}
.hint{font-size:13px;color:var(--mut);margin-top:8px}
section{padding:22px 0}
h2{font-size:23px;margin:0 0 12px}
h3{font-size:17px;margin:0 0 6px}
.grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px 20px;box-shadow:0 1px 2px rgba(22,35,28,.04);min-width:0}
.card p{margin:0;font-size:15px;color:#2c3a31}
.tag{display:inline-block;font-size:12px;font-weight:900;color:var(--bd);background:#e3f2e8;border-radius:99px;padding:2px 10px;margin-bottom:8px}
.rule{border-left:6px solid var(--b)}
.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch}
table{border-collapse:collapse;width:100%;font-size:14.5px;background:#fff}th,td{border:1px solid var(--line);padding:8px 10px;text-align:left;vertical-align:top}th{background:#edf6f0;white-space:nowrap}
.steps{counter-reset:s;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.steps .card::before{counter-increment:s;content:counter(s);display:inline-flex;width:30px;height:30px;border-radius:50%;background:var(--b);color:#fff;font-weight:900;align-items:center;justify-content:center;margin-bottom:8px}
.label{border:1.5px solid #16231c;background:#fff;font-size:14px}.label th{background:#fff;width:7em}
details{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 16px;margin:0 0 10px}
summary{font-weight:800;cursor:pointer}details p{margin:8px 0 0;color:#2c3a31}
footer{padding:26px 0 36px;text-align:center;font-size:13px;color:var(--mut)}footer a{color:var(--mut)}
@media(max-width:760px){.hero,.grid3,.grid2,.steps{grid-template-columns:minmax(0,1fr)}.mascot{width:160px}}
</style><script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script></head><body>
<header><div class="wrap"><a class="brand" href="./"><img class="brand-mark" src="https://exbridge.jp/images/logo-mark-128.png" width="32" height="32" alt="株式会社エクスブリッジ">Kurage 食品表示台帳</a></div></header>
<main class="wrap">
<div class="hero">
  <div>
    <span class="eyebrow">取引先の食品表示を作る食品製造会社の方へ</span>
    <h1>原材料の規格書と配合から、アレルゲン・栄養成分・原材料名の表示の案を作り、取引先の確認と HACCP の記録まで残す。</h1>
    <p class="lead">原材料ごとにアレルゲン・100g当たりの栄養成分・原産地・規格書の日付を入れ、商品の配合を g で入れると、重量の順の原材料名、アレルゲンの書き方、栄養成分表示の計算、注意喚起の文を組み立てます。取引先の確認は版で残し、そのあとの配合の変更、カシューナッツの切り替えの漏れ、古い規格書、衛生管理の記録の抜けを一覧にします。</p>
    <div class="pshare">
      <a class="btn xb" target="_blank" rel="noopener" href="https://x.com/intent/post?<?= e(http_build_query(array('text' => $share, 'url' => $url . '#ref=x-share-khyouji'))) ?>">𝕏 Xで共有</a>
      <button class="btn cp" type="button" data-copy="<?= e($share . "\n" . $url . '#ref=copy-khyouji') ?>">紹介文とURLをコピー</button>
      <span class="ok" hidden>コピーしました</span>
    </div>
    <div class="btns"><a class="btn" href="khyouji.php">デモを開く</a></div>
    <p class="hint">デモには、架空の食品製造会社の取引先4件（パン店・喫茶店・農園・自社）、原材料22件、商品6件（クッキー・グラノーラ・フィナンシェ・マフィン・ジャム）、40日分の衛生管理の記録が入っています。栄養成分の値も見本です。あなた専用で、2日で消えます。</p>
  </div>
  <img class="mascot" src="https://kurage.exbridge.jp/images/kurage-mascot-cutout.png" width="240" height="240" alt="Kurage のマスコット">
</div>

<section><h2>できること</h2><div class="grid3">
  <div class="card"><span class="tag">原材料</span><h3>規格書の中身を台帳に</h3><p>原材料ごとに、複合原材料の中身・アレルゲン（規格書で確かめた印）・100g当たりの栄養成分・原産地・仕入先・規格書の日付を入れます。CSV でまとめて取り込めます。</p></div>
  <div class="card"><span class="tag">表示の案</span><h3>原材料名とアレルゲン</h3><p>配合の g から重量の順に並べ、アレルゲンを個別表示（2回目の省略・代替表記・乳成分／乳由来）か一括表示で書き、1位の原材料の原産地を括弧に入れます。添加物は別の欄か「／」で分けます。</p></div>
  <div class="card"><span class="tag">栄養成分表示</span><h3>配合からの計算</h3><p>仕上がりの重さで割って100g当たりか1個当たりの値を出し、位の決まり・0と書ける量・食塩相当量（ナトリウム×2.54）で表示の数にします。計算の根拠の表も印刷できます。</p></div>
  <div class="card"><span class="tag">取引先の確認</span><h3>版で残し、変更を知らせる</h3><p>確認を受けた日と人を入れると、そのときの表示の案を版として残します。そのあとに配合や原材料が変わると、確認の取り直しを知らせます。</p></div>
  <div class="card"><span class="tag">確かめることの一覧</span><h3>漏れを先に見つける</h3><p>カシューナッツを含むのに確認した版に無い商品、アレルゲン未確認の原材料、古い規格書、値の無い原材料、原産地が空の商品、小規模事業者の省略の目安を一覧にします。</p></div>
  <div class="card"><span class="tag">HACCP・AI</span><h3>衛生管理の記録と AI の窓口</h3><p>取引先ごとの衛生管理の項目と日ごとの記録、記録の無い日の一覧、月の記録表の印刷。Claude などから読む MCP の窓口は、読むことと原材料の下書きだけです。</p></div>
</div></section>

<section><h2>表示の案の例（デモの見本）</h2>
<div class="scroll-x"><table class="label">
<tr><th>名称</th><td>焼菓子</td></tr>
<tr><th>原材料名</th><td>薄力粉（国内製造、小麦を含む）、バター（乳成分を含む）、砂糖、くるみ、鶏卵、食塩</td></tr>
<tr><th>添加物</th><td>膨張剤</td></tr>
<tr><th>内容量</th><td>6枚</td></tr>
</table></div>
<p class="hint">くるみ・鶏卵は名前にアレルゲンが入っているので「含む」を省いています。架空の見本で、値と文は台帳が組み立てた案です。</p>
</section>

<section><h2>アレルゲン表示の対象（条文と消費者庁の資料で確かめたもの）</h2>
<div class="scroll-x"><table><tr><th>区分</th><th>品目</th></tr>
<tr><td>特定原材料（表示の義務・<?= count($gimu) ?>品目）<br><small>食品表示基準 別表第十四</small></td><td><?= e(implode('・', $gimu)) ?></td></tr>
<tr><td>特定原材料に準ずるもの（表示の推奨・<?= count($rec) ?>品目）<br><small>消費者庁の通知</small></td><td><?= e(implode('・', $rec)) ?></td></tr>
</table></div>
<p class="hint">カシューナッツは <?= e(KHY_CASHEW_FROM) ?> に特定原材料に加わり、<?= e(KHY_CASHEW_UNTIL) ?> までに製造などをする加工食品は前の表示でもよい経過措置があります（令和8年内閣府令第34号 附則第2条）。条文は e-Gov 法令API で食品表示法・食品表示基準・食品衛生法・同施行令・同施行規則の現行の版を取り、試験で突き合わせています。</p>
</section>

<section><h2>使い方</h2><div class="steps">
  <div class="card"><h3>原材料を入れる</h3><p>仕入先の規格書を見て原材料を入れます（CSV でまとめて、または AI に規格書を読ませて下書き）。</p></div>
  <div class="card"><h3>商品の配合を入れる</h3><p>取引先ごとに商品を作り、配合の g と仕上がりの重さ、名称・内容量・期限・保存方法を入れると、表示の案ができます。</p></div>
  <div class="card"><h3>確認を受けて版を残す</h3><p>表示の案と計算の根拠を印刷して取引先に見てもらい、確認を版で残します。衛生管理の記録も日ごとに付けます。</p></div>
</div></section>

<section><h2>できないこと</h2><div class="grid2">
  <div class="card rule"><h3>法令への適合は保証しません</h3><p>表示の案は、入れた原材料と配合、条文と消費者庁の資料で確かめた決まりから組み立てた案です。最終判断は表示内容に責任を持つ事業者が行います。個別の食品の名称の基準、添加物の用途名、遺伝子組換えの表示は持っていません。</p></div>
  <div class="card rule"><h3>栄養成分の値は持っていません</h3><p>原材料の値は、規格書・成分表・分析の結果から入れてください。配合からの計算は推定値なので、目安である旨の文と根拠の資料が要ります。</p></div>
</div></section>

<section><h2>よくあるご質問</h2>
<?php foreach ($faq as $q): ?><details><summary><?= e($q[0]) ?></summary><p><?= e($q[1]) ?></p></details>
<?php endforeach; ?>
</section>

<section><div class="card" style="text-align:center"><h2 style="margin-bottom:6px">取引先の表示づくりに使いたい方へ</h2>
<p>PHP が動く社内のサーバーやレンタルサーバーに置くだけで動くシステムです。ソースコードごとお渡しするので、月額はかかりません。今お使いの原材料の一覧（Excel など）の取り込みや、表示ラベルの印刷の形に合わせた直し、設置までご相談いただけます。</p>
<p class="btns" style="justify-content:center;margin-top:12px"><?php if ($kapp !== ''): ?><a class="btn" href="https://kappstore.exbridge.jp/app.php?id=<?= e($kapp) ?>#ref=khyouji-demo">導入版を見る</a><?php endif; ?><a class="btn ghost" href="https://exbridge.jp/contact.php?ref=khyouji-demo&amp;subject=<?= rawurlencode('「Kurage 食品表示台帳」の導入について') ?>#form">導入について相談する</a></p></div></section>
</main>
<footer><a href="https://proto.exbridge.jp/">デモ一覧</a>　｜　<a href="https://exbridge.jp/">株式会社エクスブリッジ</a>
<p style="margin:6px 0">これはデモです。デモの会社・取引先・商品・原材料・栄養成分の値は架空の見本です。</p><script src="https://kurage.exbridge.jp/partner-bar.js" defer></script></footer>
<script>document.querySelectorAll("[data-copy]").forEach(function(b){b.onclick=function(){var t=b.dataset.copy,ok=b.parentNode.querySelector(".ok");function done(){if(ok){ok.hidden=false;setTimeout(function(){ok.hidden=true},2500)}}
if(navigator.clipboard&&navigator.clipboard.writeText){navigator.clipboard.writeText(t).then(done)}else{var a=document.createElement("textarea");a.value=t;document.body.appendChild(a);a.select();document.execCommand("copy");a.remove();done()}}});</script>
</body></html>
