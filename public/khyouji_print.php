<?php
/**
 * Kurage 食品表示台帳 — 印刷（独自の書式）。表示の案（取引先の確認欄つき）・計算の根拠・アレルゲンの一覧表・衛生管理計画・衛生管理の月の記録表。
 * どれも法令の様式ではない。表示の案は入れた記録から組み立てた案で、法令に適合することを保証するものではない。
 * MIT License / (c) 株式会社エクスブリッジ
 */
function khy_print_head(string $title, string $size): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff');
    if (!KHY_DEMO) header('X-Robots-Tag: noindex');
    $land = str_contains($size, 'landscape');
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . (!KHY_DEMO ? '<meta name="robots" content="noindex">' : '') . '<title>' . h($title) . '</title><style>'
       . '@page{size:' . $size . ';margin:10mm}*{box-sizing:border-box}body{margin:0;font-family:"Hiragino Sans","Noto Sans JP","Yu Gothic",sans-serif;color:#000;font-size:9.5pt;line-height:1.5;background:#e8eee9}'
       . '.sheet{background:#fff;max-width:' . ($land ? '277mm' : '190mm') . ';margin:12px auto;padding:9mm;box-shadow:0 1px 4px rgba(0,0,0,.15)}h1{font-size:15pt;text-align:center;margin:0 0 3mm;letter-spacing:.08em}h2{font-size:11pt;margin:4mm 0 2mm;border-left:4px solid #1f7a4d;padding-left:2mm}'
       . 'table{border-collapse:collapse;width:100%;margin:0 0 3mm}th,td{border:1px solid #000;padding:1.2mm 1.6mm;vertical-align:top;text-align:left;word-break:break-word}th{background:#eef4f0;font-weight:700;font-size:8.5pt}td.n,th.n{text-align:right;white-space:nowrap}td.d{white-space:nowrap}td.c,th.c{text-align:center;padding:1mm .6mm}'
       . 'table.lab{border:2px solid #000;font-size:10pt}table.lab th{width:24mm}table.nut{border:2px solid #000;width:70mm;font-size:10pt}table.nut td{border-left:0;border-right:0}'
       . '.meta{display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;font-size:9pt;margin:0 0 2mm}.foot{font-size:8pt;color:#333;margin-top:3mm}.bar{max-width:' . ($land ? '277mm' : '190mm') . ';margin:10px auto 0;display:flex;gap:8px;font-family:sans-serif}.bar button,.bar a{font-size:14px;padding:7px 14px;border-radius:8px;border:1px solid #1f7a4d;background:#fff;color:#14583a;text-decoration:none;cursor:pointer}'
       . '.sign{display:flex;gap:4mm;justify-content:flex-end;margin-top:3mm}.sign div{border:1px solid #000;min-width:30mm;height:20mm;font-size:8pt;text-align:center;padding-top:1mm}.to{font-size:12pt;border-bottom:1px solid #000;display:inline-block;padding:0 8mm 1mm 0;margin-bottom:2mm}.from{text-align:right;font-size:9.5pt}'
       . '.draft{border:2px solid #a11d1d;color:#a11d1d;padding:1.5mm 3mm;font-weight:700;margin:0 0 3mm}'
       . '@media print{body{background:#fff}.sheet{box-shadow:none;margin:0;padding:0;max-width:none}.bar{display:none}.pb{page-break-before:always}th{-webkit-print-color-adjust:exact;print-color-adjust:exact}}'
       . '@media(max-width:760px){.sheet{padding:4mm;margin:6px}.scroll{overflow-x:auto}.scroll table{min-width:640px}table.nut{width:100%}}'
       . '</style></head><body><div class="bar"><button onclick="print()">印刷する</button><a href="' . h(khy_u()) . '">台帳に戻る</a></div>';
}
function khy_page_print(): void
{
    $f = (string)($_GET['f'] ?? ''); $id = (int)($_GET['id'] ?? 0);
    if ($f === 'label' || $f === 'basis') { $p = khy_get('products', $id); if (!$p) { khy_404('商品が見つかりません'); return; } $f === 'label' ? khy_print_label($p) : khy_print_basis($p); return; }
    if ($f === 'matrix') { khy_print_matrix((int)($_GET['client'] ?? 0)); return; }
    if ($f === 'haccp' || $f === 'hplan') { $c = khy_get('clients', (int)($_GET['client'] ?? 0)); if (!$c || !khy_hitems((int)$c['id'])) { khy_404('取引先と衛生管理計画の項目を先に入れてください'); return; } $f === 'haccp' ? khy_print_haccp($c, khy_ym((string)($_GET['ym'] ?? '')) ?: substr(khy_today(), 0, 7)) : khy_print_hplan($c); return; }
    khy_404();
}
/** 表示の案（A4 縦）。取引先に見せて確かめてもらうためのもの。確かめることが残っていれば上に出す。 */
function khy_print_label(array $p): void
{
    $L = khy_label($p); $c = khy_get('clients', (int)$p['client_id']) ?: array('name' => ''); $todo = array_filter($L['checks'], fn($x) => $x[0] === 'todo');
    khy_print_head('表示の案｜' . $p['title'] . '｜' . KHY_NAME, 'A4');
    echo '<div class="sheet"><h1>食品表示の案</h1><div class="meta"><span class="to">' . h($c['name']) . ' 御中</span><span>作った日 ' . h(khy_wareki(khy_today())) . '</span></div>'
       . '<p class="from">' . h(KHY_ORG_NAME) . (KHY_ORG_TEL !== '' ? '<br>電話 ' . h(KHY_ORG_TEL) : '') . '</p>';
    if ($todo) echo '<p class="draft">まだ直すことがあります：' . h(implode('／', array_map(fn($x) => $x[1], $todo))) . '</p>';
    echo '<table><tr><th style="width:22%">商品名</th><td>' . h($p['title']) . '</td><th style="width:16%">期限の決め方</th><td>' . h($p['kigen_kind'] !== '' ? khy_kigen_kinds()[$p['kigen_kind']] . ($p['kigen_days'] !== '' ? '（製造日から' . $p['kigen_days'] . '日）' : '（日数は未入力）') : '') . '</td></tr></table>';
    echo '<h2>一括表示</h2><table class="lab">';
    foreach ($L['rows'] as [$k, $t]) echo '<tr><th>' . h($k) . '</th><td>' . h($t) . '</td></tr>';
    echo '</table>' . ($L['contam'] !== '' ? '<p>' . h($L['contam']) . '</p>' : '');
    echo '<h2>栄養成分表示</h2><table class="nut"><tr><th colspan="2">栄養成分表示（' . h($L['nut_head']) . '）</th></tr>';
    foreach ($L['nut'] as [$l, $t, $u]) echo '<tr><td>' . h($l) . '</td><td class="n">' . h($t . $u) . '</td></tr>';
    echo '<tr><td colspan="2" style="font-size:8.5pt">' . h($L['nut_note']) . '</td></tr></table>' . (!$L['nut_ok'] ? '<p class="draft">栄養成分の値が無い原材料があるため、栄養成分表示はまだ使えません。</p>' : '');
    echo '<h2>アレルゲン（この商品に含むもの）</h2><table><tr><th style="width:30%">特定原材料（表示の義務）</th><td>' . h($L['gimu'] ? implode('・', $L['gimu']) : 'なし') . '</td></tr><tr><th>特定原材料に準ずるもの（表示の推奨）</th><td>' . h($L['rec'] ? implode('・', $L['rec']) : 'なし') . '</td></tr></table>';
    $info = array_filter($L['checks'], fn($x) => $x[0] !== 'todo');
    if ($info) { echo '<h2>確かめていただきたいこと</h2><ul style="margin:0 0 2mm 5mm;padding:0">'; foreach ($info as $x) echo '<li>' . h($x[1]) . '</li>'; echo '</ul>'; }
    echo '<p class="foot">この表示の案は、ご提示いただいた配合と原材料の規格書の内容から作ったものです。法令に適合することを保証するものではありません。内容をお確かめのうえ、ご確認の欄にご記入ください。栄養成分の値は原材料の値から計算した推定値です。</p>'
       . '<div class="sign"><div>ご確認日</div><div>ご確認者</div><div>作成者</div></div></div></body></html>';
}
/** 計算の根拠（A4 縦）。原材料ごとの値と g、合計と100g当たり・食品単位当たり。根拠資料の保管の一部に使う。 */
function khy_print_basis(array $p): void
{
    $L = khy_label($p);
    khy_print_head('計算の根拠｜' . $p['title'] . '｜' . KHY_NAME, 'A4');
    echo '<div class="sheet"><h1>栄養成分表示の計算の根拠</h1><div class="meta"><span>' . h(khy_pname($p)) . '</span><span>' . h(KHY_ORG_NAME) . '</span><span>印刷した日 ' . h(khy_wareki(khy_today())) . '</span></div>'
       . '<div class="scroll"><table><tr><th>原材料</th><th class="n">g</th><th class="n">熱量<br>kcal/100g</th><th class="n">たんぱく質<br>g/100g</th><th class="n">脂質<br>g/100g</th><th class="n">炭水化物<br>g/100g</th><th class="n">Na<br>mg/100g</th><th>値の出どころ・規格書</th></tr>';
    foreach ($L['lines'] as $l) { echo '<tr><td>' . h($l['name']) . '</td><td class="n">' . h(khy_fmt((float)$l['grams'], 3)) . '</td>'; foreach (array('kcal', 'prot', 'fat', 'carb', 'na_mg') as $k) echo '<td class="n">' . h($l[$k] !== '' ? $l[$k] : '—') . '</td>'; echo '<td>' . h(khy_join(array($l['nut_src'], $l['supplier'], $l['spec_on']))) . '</td></tr>'; }
    echo '</table></div><table><tr><th style="width:40%">配合の合計</th><td class="n">' . h(khy_fmt($L['total'], 3)) . ' g</td></tr><tr><th>仕上がりの重さ（計算に使った重さ）</th><td class="n">' . h(khy_fmt($L['yield'], 3)) . ' g</td></tr></table>';
    echo '<h2>計算の結果</h2><table><tr><th>項目</th><th class="n">100g当たり（計算の値）</th><th class="n">' . h($L['nut_head']) . '（表示する値）</th></tr>';
    $n = khy_nutrients(); $i = 0; foreach ($n as $k => $x) { echo '<tr><td>' . h($x['label']) . '</td><td class="n">' . h(number_format($L['per100'][$k], 3, '.', '')) . ' ' . h($x['unit']) . '</td><td class="n">' . h($L['nut'][$i][1] . $x['unit']) . '</td></tr>'; $i++; }
    echo '</table><p class="foot">100g当たりの値＝Σ（原材料の g × 100g当たりの値 ÷ 100）÷ 仕上がりの重さ × 100。食塩相当量＝ナトリウム（mg）× 2.54 ÷ 1000（食品表示基準 第3条第1項の表）。表示する値は最小表示の位（熱量・たんぱく質・脂質・炭水化物は1の位、食塩相当量は小数第1位）で四捨五入し、100g当たり「0と表示できる量」以上で 0 になるものは有効数字1桁で出しています（栄養成分表示のためのガイドライン 第6版）。'
       . 'この表は合理的な推定により得られた値の根拠資料の一部です。原材料の規格書・成分表の版も一緒に保管してください。</p>' . (!$L['nut_ok'] ? '<p class="draft">値が無い原材料：' . h(implode('・', $L['nut_miss'])) . '</p>' : '') . '</div></body></html>';
}
/** アレルゲンの一覧表（A4 横）。取引先の商品ごとに29品目の含む・含まない。取引先が店頭や問い合わせで使う。 */
function khy_print_matrix(int $cid): void
{
    $c = khy_get('clients', $cid); $ps = $c ? khy_all("SELECT * FROM products WHERE client_id = ? AND status <> 'stop' ORDER BY id", array($cid)) : khy_all("SELECT * FROM products WHERE status <> 'stop' ORDER BY client_id, id");
    $A = khy_allergens();
    khy_print_head('アレルゲンの一覧表｜' . KHY_NAME, 'A4 landscape');
    echo '<div class="sheet"><h1>アレルゲンの一覧表</h1><div class="meta"><span>' . h($c ? $c['name'] : 'すべての取引先') . '・' . count($ps) . '品</span><span>' . h(KHY_ORG_NAME) . '</span><span>印刷した日 ' . h(khy_wareki(khy_today())) . '</span></div>'
       . '<div class="scroll"><table><tr><th rowspan="2">商品</th><th class="c" colspan="9">特定原材料（表示の義務）</th><th class="c" colspan="20">特定原材料に準ずるもの（表示の推奨）</th></tr><tr>';
    foreach ($A as $a) echo '<th class="c" style="writing-mode:vertical-rl;font-size:7.5pt;padding:1mm .3mm">' . h($a['name']) . '</th>';
    echo '</tr>';
    foreach ($ps as $p) { $L = khy_label($p); echo '<tr><td style="font-size:8.5pt">' . h(($c ? '' : khy_cname((int)$p['client_id']) . '・') . $p['title']) . '</td>'; foreach ($A as $k => $a) echo '<td class="c">' . (in_array($k, $L['allergens'], true) ? '●' : '') . '</td>'; echo '</tr>'; }
    if (!$ps) echo '<tr><td colspan="30">商品がありません。</td></tr>';
    echo '</table></div><p class="foot">● 原材料として含む（入れた配合と原材料の規格書から）。同じ工場で作っている製品による混入の可能性は、商品ごとの注意の文をご覧ください。特定原材料等は令和8年4月時点（食品表示基準 別表第十四・消費者庁の通知）。法令に適合することを保証するものではありません。</p></div></body></html>';
}
/** 衛生管理計画（A4 縦）。 */
function khy_print_hplan(array $c): void
{
    khy_print_head('衛生管理計画｜' . $c['name'] . '｜' . KHY_NAME, 'A4');
    echo '<div class="sheet"><h1>衛生管理計画</h1><div class="meta"><span>' . h($c['name']) . '</span><span>印刷した日 ' . h(khy_wareki(khy_today())) . '</span></div>';
    foreach (khy_haccp_kinds() as $k => $l) {
        $items = array_values(array_filter(khy_hitems((int)$c['id']), fn($i) => $i['kind'] === $k)); if (!$items) continue;
        echo '<h2>' . h($l) . '</h2><table><tr><th style="width:24%">項目</th><th style="width:16%">いつ</th><th>どのように</th><th style="width:26%">問題があったとき</th></tr>';
        foreach ($items as $i) echo '<tr><td>' . h($i['name']) . '</td><td>' . h($i['when']) . '</td><td>' . h($i['how']) . '</td><td>' . h($i['ng']) . '</td></tr>';
        echo '</table>';
    }
    echo '<p class="foot">食品衛生法施行規則 第66条の2第3項（衛生管理計画の作成・実施の記録と保存・効果の検証と見直し）に沿って作る計画の写しです。法令の様式ではありません。業界団体の手引書と合わせてお使いください。</p><div class="sign"><div>作成日</div><div>責任者</div></div></div></body></html>';
}
/** 衛生管理の月の記録表（A4 横）。項目×日。問題と措置は下に。 */
function khy_print_haccp(array $c, string $ym): void
{
    $items = khy_hitems((int)$c['id']); $rec = khy_hmonth((int)$c['id'], $ym); $days = (int)date('t', strtotime($ym . '-01'));
    khy_print_head('衛生管理の記録｜' . $c['name'] . '｜' . $ym, 'A4 landscape');
    echo '<div class="sheet"><h1>衛生管理の記録（' . h(substr($ym, 0, 4) . '年' . (int)substr($ym, 5) . '月') . '）</h1><div class="meta"><span>' . h($c['name']) . '</span><span>○ 良い　× 問題あり　－ やっていない日</span><span>印刷した日 ' . h(khy_wareki(khy_today())) . '</span></div><div class="scroll"><table><tr><th>項目</th>';
    for ($d = 1; $d <= $days; $d++) echo '<th class="c">' . $d . '</th>';
    echo '</tr>';
    foreach ($items as $it) { echo '<tr><td style="font-size:8pt">' . h($it['name']) . '</td>'; for ($d = 1; $d <= $days; $d++) { $r = $rec[(int)$it['id']][sprintf('%s-%02d', $ym, $d)] ?? null; echo '<td class="c">' . ($r ? ($r['result'] === 'ok' ? '○' : ($r['result'] === 'ng' ? '×' : '－')) : '') . '</td>'; } echo '</tr>'; }
    echo '<tr><td style="font-size:8pt">確認した人</td>'; for ($d = 1; $d <= $days; $d++) { $who = ''; foreach ($rec as $r) if (isset($r[sprintf('%s-%02d', $ym, $d)])) $who = $r[sprintf('%s-%02d', $ym, $d)]['checker']; echo '<td class="c" style="font-size:6.5pt;writing-mode:vertical-rl">' . h(mb_substr($who, 0, 4)) . '</td>'; } echo '</tr></table></div>';
    $ngs = khy_all("SELECT r.*, i.name FROM haccp_records r JOIN haccp_items i ON i.id = r.item_id WHERE i.client_id = ? AND r.day LIKE ? AND r.result = 'ng' ORDER BY r.day", array((int)$c['id'], $ym . '-%'));
    echo '<h2>問題と措置</h2><table><tr><th style="width:14%">日</th><th style="width:24%">項目</th><th>測った値・見たこと</th><th>措置</th><th style="width:12%">確認した人</th></tr>';
    foreach ($ngs as $r) echo '<tr><td class="d">' . h($r['day']) . '</td><td>' . h($r['name']) . '</td><td>' . h($r['value']) . '</td><td>' . h($r['action']) . '</td><td>' . h($r['checker']) . '</td></tr>';
    if (!$ngs) echo '<tr><td colspan="5">この月はありません。</td></tr>';
    echo '</table><div class="sign"><div>振り返りの日</div><div>責任者</div></div></div></body></html>';
}
