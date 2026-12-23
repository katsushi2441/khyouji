<?php
/**
 * Kurage 食品表示台帳 — MCP サーバー（手元の PC に置くブリッジ・1ファイル・依存ライブラリなし）。
 *
 * サーバーに置いた khyouji.php の AI の窓口（?api=mcp）を、HTTPS 越しに Claude Code / Claude Desktop / Codex などの AI につなぐ。
 * AI ができるのは、読むこと（概要・確かめることの一覧・取引先・商品と表示の案・原材料・衛生管理の記録・決まり）と、原材料の下書きを作ることだけ。
 * 下書きは人が台帳の画面で規格書と見比べて「確かめて登録する」を押すまで、配合にも表示の案にも入らない。登録・変更・削除・確認の記録はできない。
 *
 * サーバー側の準備: khyouji_config.php に合言葉を入れる（未定義・空なら窓口は閉じている）
 *   define('KHY_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
 *
 * 手元の PC での登録（Claude Code）:
 *   claude mcp add khyouji \
 *     -e KHYOUJI_URL=https://example.co.jp/hyouji/khyouji.php \
 *     -e KHYOUJI_TOKEN=（サーバーに入れた合言葉） \
 *     -- php /path/to/khyouji_mcp.php
 *
 * プロトコル: MCP stdio transport（JSON-RPC 2.0・1行1メッセージ）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$URL = getenv('KHYOUJI_URL') ?: '';
$TOKEN = getenv('KHYOUJI_TOKEN') ?: '';

if ($URL === '' || $TOKEN === '') {
    fwrite(STDERR, "KHYOUJI_URL と KHYOUJI_TOKEN を環境変数で渡してください。\n例: claude mcp add khyouji -e KHYOUJI_URL=https://example.co.jp/hyouji/khyouji.php -e KHYOUJI_TOKEN=xxxx -- php " . __FILE__ . "\n");
    exit(1);
}
if (stripos($URL, 'https://') !== 0 && stripos($URL, 'http://127.0.0.1') !== 0 && stripos($URL, 'http://localhost') !== 0) {
    fwrite(STDERR, "KHYOUJI_URL は https:// で指定してください（合言葉と台帳の情報が平文で流れるため）。\n");
    exit(1);
}

function khy_api(string $cmd, array $args): array
{
    $ch = curl_init($GLOBALS['URL'] . (strpos($GLOBALS['URL'], '?') === false ? '?' : '&') . 'api=mcp');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['cmd' => $cmd, 'args' => $args], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-KHYOUJI-Token: ' . $GLOBALS['TOKEN']],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false) { return [false, 'サーバーにつながりません: ' . $err]; }
    $j = json_decode((string)$body, true);
    if (!is_array($j)) { return [false, 'API の応答が JSON ではありません（HTTP ' . $code . '）。KHYOUJI_URL が khyouji.php を指しているか確かめてください。']; }
    if (empty($j['ok'])) { return [false, (string)($j['error'] ?? 'エラー（HTTP ' . $code . '）')]; }
    return [true, json_encode($j['result'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)];
}

$S = fn(array $props, array $req = []) => ['type' => 'object', 'properties' => $props ?: new stdClass(), 'required' => $req];
$int = fn(string $d) => ['type' => 'integer', 'description' => $d];
$str = fn(string $d) => ['type' => 'string', 'description' => $d];
$TOOLS = [
    ['name' => 'khy_summary', 'description' => '概要：取引先・商品・原材料の数、確かめることが残る商品、カシューナッツの表示に切り替わっていない商品、取引先の確認待ち、見直す時期の規格書、AI の下書き、衛生管理の記録の抜け。', 'inputSchema' => $S([])],
    ['name' => 'khy_due', 'description' => '確かめることの一覧：商品ごとの確かめること（根拠の条文つき）、カシューナッツの切り替え、取引先の確認待ち、古い規格書、衛生管理の記録の抜けと問題。', 'inputSchema' => $S([])],
    ['name' => 'khy_clients', 'description' => '取引先の一覧（小規模の事業者か）と、それぞれの商品（id・名前・状態）。', 'inputSchema' => $S([])],
    ['name' => 'khy_products', 'description' => '商品の一覧。product_id を渡すと、表示の案（原材料名・添加物・内容量・期限・保存方法・製造者）、アレルゲン、栄養成分の計算、注意喚起、配合、確かめること、取引先が確認した版と今の配合が同じか。', 'inputSchema' => $S(['product_id' => $int('商品の id。省くと一覧')])],
    ['name' => 'khy_ingredients', 'description' => '原材料：アレルゲン（規格書で確かめた印）・100g当たりの栄養成分・原産地・仕入先・規格書の日付。', 'inputSchema' => $S(['state' => ['type' => 'string', 'enum' => ['ok', 'draft', 'all'], 'description' => 'ok=登録済み（既定）・draft=AI の下書き・all=全部'], 'q' => $str('名前の一部')])],
    ['name' => 'khy_haccp', 'description' => '取引先の衛生管理計画の項目と、月の記録（良い・問題あり・措置）。', 'inputSchema' => $S(['client_id' => $int('取引先の id'), 'month' => $str('月（2026-12）。省くと今月')], ['client_id'])],
    ['name' => 'khy_draft_ingredient', 'description' => '原材料の下書きを作る（例：仕入先の規格書の PDF を読んで）。人が台帳の画面で規格書と見比べて「確かめて登録する」を押すまで、配合にも表示の案にも入らない。アレルゲンを確かめた印は人が付ける。値は規格書にあるものだけを入れ、推測で埋めない。', 'inputSchema' => $S(['name' => $str('表示に使う名前（例 薄力粉）'), 'kind' => ['type' => 'string', 'enum' => ['gen', 'tenka'], 'description' => 'gen=原材料・tenka=添加物'], 'sub' => $str('複合原材料の中身（重い順、読点で区切る）'), 'allergens' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => '含むアレルゲン（えび・小麦・乳 など、表示の名前で）'], 'kcal' => ['type' => 'number', 'description' => '100g当たりの熱量 kcal'], 'protein_g' => ['type' => 'number'], 'fat_g' => ['type' => 'number'], 'carb_g' => ['type' => 'number'], 'sodium_mg' => ['type' => 'number', 'description' => '100g当たりのナトリウム mg'], 'origin' => $str('原産地・製造地'), 'supplier' => $str('仕入先'), 'spec_on' => $str('規格書の日付（2026-04-01）'), 'source' => $str('値の出どころ（規格書の名前など）'), 'note' => $str('メモ'), 'by' => $str('下書きを作った者の名前（例 Claude）')], ['name'])],
    ['name' => 'khy_rules', 'description' => '決まり：特定原材料（義務）と準ずるもの（推奨）、カシューナッツの経過措置、食塩相当量の計算、栄養成分の位と0と書ける量、原材料の順、原料原産地、衛生管理の記録、確かめた法令の版と消費者庁の資料。', 'inputSchema' => $S([])],
];
$MAP = ['khy_summary' => 'summary', 'khy_due' => 'due', 'khy_clients' => 'clients', 'khy_products' => 'products', 'khy_ingredients' => 'ingredients', 'khy_haccp' => 'haccp', 'khy_draft_ingredient' => 'draft_ingredient', 'khy_rules' => 'rules'];

function reply($id, array $result): void { fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => $result], JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }
function reply_err($id, int $code, string $msg): void { fwrite(STDOUT, json_encode(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $msg]], JSON_UNESCAPED_UNICODE) . "\n"); fflush(STDOUT); }

while (($line = fgets(STDIN)) !== false) {
    $line = trim($line);
    if ($line === '') { continue; }
    $m = json_decode($line, true);
    if (!is_array($m)) { reply_err(null, -32700, 'Parse error'); continue; }
    $id = $m['id'] ?? null;
    $method = (string)($m['method'] ?? '');
    if ($id === null) { continue; }   // 通知（notifications/initialized など）には返事をしない
    switch ($method) {
        case 'initialize':
            reply($id, ['protocolVersion' => (string)($m['params']['protocolVersion'] ?? '2025-06-18'), 'capabilities' => ['tools' => new stdClass()],
                'serverInfo' => ['name' => 'khyouji', 'version' => '0.1.0'],
                'instructions' => 'Kurage 食品表示台帳（食品製造会社が取引先の食品表示の案（原材料名・アレルゲン・栄養成分）と衛生管理の記録を作る台帳）の窓口です。確かめることが残る商品を洗い出す、カシューナッツの表示に切り替わっていない商品を探す、栄養成分の計算や表示の案を読む、衛生管理の記録の抜けを確かめる、といったことに使えます。表示の案は法令に適合することを保証するものではなく、最終判断は表示内容に責任を有する事業者です。原材料は下書きだけ作れ、人が画面で確かめるまで使われません。']);
            break;
        case 'ping': reply($id, []); break;
        case 'tools/list': reply($id, ['tools' => $TOOLS]); break;
        case 'tools/call':
            $name = (string)($m['params']['name'] ?? '');
            $args = (array)($m['params']['arguments'] ?? []);
            if (!isset($MAP[$name])) {
                reply($id, ['content' => [['type' => 'text', 'text' => 'この機能は使えません: ' . $name]], 'isError' => true]); break;
            }
            [$ok, $text] = khy_api($MAP[$name], $args);
            reply($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => !$ok]);
            break;
        default: reply_err($id, -32601, 'Method not found: ' . $method);
    }
}
