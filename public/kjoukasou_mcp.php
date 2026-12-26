<?php
/**
 * Kurage 浄化槽管理台帳 — MCP サーバー（手元の PC に置くブリッジ・1ファイル・依存ライブラリなし）。
 *
 * サーバーに置いた kjoukasou.php の AI の窓口（?api=mcp）を、HTTPS 越しに Claude Code / Claude Desktop / Codex などの AI につなぐ。
 * AI ができるのは、読むこと（概要・浄化槽と記録・期限・月の予定・指摘・報告書の材料・決まり）と、記録・指摘・報告書のまとめの下書きを作ることだけ。
 * 下書きは人が台帳の画面で確かめるまで、記録・期限・報告・指摘の一覧に入らない。登録・変更・取り消し・削除はできない。
 * お客様の名前・住所・電話・設置場所の所在地・社内のメモ・写真・使う人の一覧は、サーバーの側で出さない。
 *
 * サーバー側の準備: kjoukasou_config.php に合言葉を入れる（未定義・空なら窓口は閉じている）
 *   define('JK_API_TOKEN', '（php -r "echo bin2hex(random_bytes(32));" で作った文字列）');
 *
 * 手元の PC での登録（Claude Code）:
 *   claude mcp add kjoukasou \
 *     -e KJOUKASOU_URL=https://example.co.jp/joukasou/kjoukasou.php \
 *     -e KJOUKASOU_TOKEN=（サーバーに入れた合言葉） \
 *     -- php /path/to/kjoukasou_mcp.php
 *
 * プロトコル: MCP stdio transport（JSON-RPC 2.0・1行1メッセージ）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$URL = getenv('KJOUKASOU_URL') ?: '';
$TOKEN = getenv('KJOUKASOU_TOKEN') ?: '';

if ($URL === '' || $TOKEN === '') {
    fwrite(STDERR, "KJOUKASOU_URL と KJOUKASOU_TOKEN を環境変数で渡してください。\n例: claude mcp add kjoukasou -e KJOUKASOU_URL=https://example.co.jp/joukasou/kjoukasou.php -e KJOUKASOU_TOKEN=xxxx -- php " . __FILE__ . "\n");
    exit(1);
}
if (stripos($URL, 'https://') !== 0 && stripos($URL, 'http://127.0.0.1') !== 0 && stripos($URL, 'http://localhost') !== 0) {
    fwrite(STDERR, "KJOUKASOU_URL は https:// で指定してください（合言葉と台帳の中身が平文で流れるため）。\n");
    exit(1);
}

function jk_api(string $cmd, array $args): array
{
    $ch = curl_init($GLOBALS['URL'] . (strpos($GLOBALS['URL'], '?') === false ? '?' : '&') . 'api=mcp');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['cmd' => $cmd, 'args' => $args], JSON_UNESCAPED_UNICODE),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-KJOUKASOU-Token: ' . $GLOBALS['TOKEN']],
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_FOLLOWLOCATION => false,
    ]);
    $body = curl_exec($ch); $err = curl_error($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($body === false) { return [false, 'サーバーにつながりません: ' . $err]; }
    $j = json_decode((string)$body, true);
    if (!is_array($j)) { return [false, 'API の応答が JSON ではありません（HTTP ' . $code . '）。KJOUKASOU_URL が kjoukasou.php を指しているか確かめてください。']; }
    if (empty($j['ok'])) { return [false, (string)($j['error'] ?? 'エラー（HTTP ' . $code . '）')]; }
    return [true, json_encode($j['result'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)];
}

$S = fn(array $props, array $req = []) => ['type' => 'object', 'properties' => $props ?: new stdClass(), 'required' => $req];
$int = fn(string $d) => ['type' => 'integer', 'description' => $d];
$str = fn(string $d) => ['type' => 'string', 'description' => $d];
$en = fn(array $e, string $d) => ['type' => 'string', 'enum' => $e, 'description' => $d];
$fy = ['from' => $str('期間の始まり（2026-04-01）'), 'to' => $str('期間の終わり')]; $by = $str('下書きを作った者の名前');
$T = [
    'summary' => ['概要：保守点検・清掃・7条検査・11条検査の期限を過ぎた・近い・未確認の数、済んでいない指摘、お客様に渡していない記録、まだの届出、AI の下書きの数。', $S([])],
    'tanks' => ['浄化槽の一覧（管理番号・市町村・種類・処理方式・人員・期限と、その理由）。お客様の名前と住所は出さない。', $S(['city' => $str('市町村の名前。省くと全部'), 'no' => $str('管理番号。省くと全部'), 'include_ended' => ['type' => 'boolean', 'description' => '廃止した・受け持ちが終わったものも読む']])],
    'tank' => ['1基の浄化槽の、保守点検・清掃・法定検査の記録と、指摘と直し。', $S(['tank_id' => $int('浄化槽の id')], ['tank_id'])],
    'due' => ['期限を過ぎた・近い・未確認の仕事。', $S(['kind' => $en(['mainte', 'clean', 'i7', 'i11'], 'mainte=保守点検・clean=清掃・i7=7条検査・i11=11条検査。省くと全部')])],
    'plan' => ['月の予定。その月に期限が来る仕事を、市町村ごとに返す。', $S(['month' => $str('年月（2027-01）')], ['month'])],
    'finds' => ['指摘と直し。初めは済んでいないものだけ。', $S(['tank_id' => $int('浄化槽の id。省くと全部'), 'include_done' => ['type' => 'boolean', 'description' => '済んだもの・直さないものも読む']])],
    'report' => ['期間の報告書の材料。渡した浄化槽と同じお客様の浄化槽を、全部まとめて返す。', $S(['tank_id' => $int('そのお客様の浄化槽の id')] + $fy, ['tank_id', 'from', 'to'])],
    'draft_record' => ['記録の下書きを作る。人が台帳の画面で確かめるまで記録にならない。見ていない項目・測っていない値は推し量らず、入れない（未確認のまま残る）。お客様に渡した日は入れられない。', $S(['tank_id' => $int('浄化槽の id'), 'kind' => $en(['mainte', 'clean', 'i7', 'i11', 'extra'], 'mainte=保守点検・clean=清掃・i7=7条検査・i11=11条検査・extra=臨時'), 'done_on' => $str('した日（2026-04-01・今日まで）'), 'person' => $str('した人'), 'org' => $str('した会社（自社なら空）。検査なら指定検査機関（必ず入れる）'), 'qual' => $str('浄化槽管理士の免状の番号など（書いてあるとおりに）'),
        'checks' => ['type' => 'object', 'description' => '保守点検で見た項目だけ。none=変わりなし・adj=調整や掃除をした・some=気になる（notes が要る）・na=見られない（notes が要る）・no=設備が無い。tsukai=使い方 kan=流入管と放流管 suihei=槽の水平と本体 nagare=流れ方と水位 souchi=装置の位置 scum=スカム・汚泥・生物膜 blower=送風機 pump=ポンプと汚泥の移送 screen=スクリーンとろ過 shoudoku=消毒 yakuzai=薬剤と計器 nioi=におい・音・振動 mushi=蚊とはえ futa=ふたと周り', 'additionalProperties' => ['type' => 'string', 'enum' => ['none', 'adj', 'some', 'na', 'no']]], 'notes' => ['type' => 'object', 'description' => '項目ごとのようす。キーは checks と同じ', 'additionalProperties' => ['type' => 'string']],
        'r_temp' => $str('水温（℃）'), 'r_ph' => $str('pH'), 'r_do' => $str('溶存酸素量（mg/L）'), 'r_sv' => $str('汚泥沈殿率 SV30（%）'), 'r_tr' => $str('透視度（度）'), 'r_cl' => $str('残留塩素（mg/L）'), 'r_ion' => $str('塩化物イオン濃度（mg/L）'), 'r_bod' => $str('BOD（mg/L）'), 'chem' => $str('消毒剤の残りと足した量'), 'judge' => $en(['keep', 'watch', 'clean', 'fix', 'ask', 'urgent'], '点検した人の見立て（保守点検・臨時で要る）。keep=いまの手入れを続ける・watch=経過を見る（next_on が要る）・clean=清掃をすすめる・fix=直すことを提案・ask=製造者や役所に確かめる・urgent=急いで対応'), 'why' => $str('見立ての理由'), 'next_on' => $str('次に見る日'), 'findings' => $str('ようすと、したこと（お客様に渡る。問題なし・検査は不要とは書かない）'),
        'scope' => $en(['full', 'part', 'other'], '清掃の引き出し。full=全部の槽を全量・part=槽ごとに基準のとおり・other=そのほか'), 'amount' => $str('引き出した量（m3）'), 'water' => $str('張り水'), 'dest' => $str('汚泥の搬入先'), 'result' => $en(['good', 'mostly', 'bad', 'wait', 'none'], '検査の結果。good=適正・mostly=おおむね適正・bad=不適正・wait=結果待ち・none=未確認'), 'result_on' => $str('結果書が届いた日'), 'points' => $str('結果書に書かれた指摘（書いてあるとおりに）'), 'by' => $by], ['tank_id', 'kind', 'done_on'])],
    'draft_finding' => ['指摘の下書きを作る（お客様の電話やメールをまとめるときなど）。人が確かめるまで一覧に入らない。お客様の名前・電話は入れない。', $S(['tank_id' => $int('浄化槽の id'), 'found_on' => $str('見つけた日・連絡を受けた日'), 'source' => $en(['mainte', 'clean', 'insp', 'call', 'other'], 'mainte=保守点検・clean=清掃のとき・insp=法定検査・call=お客様の連絡・other=そのほか'), 'what' => $str('指摘の中身'), 'urgent' => ['type' => 'boolean', 'description' => '急ぐもの'], 'by' => $by], ['tank_id', 'found_on', 'source', 'what'])],
    'draft_report' => ['報告書の「お客様へのまとめ」の下書きを作る。人が画面で確かめるまで報告書に入らない。未確認のことを「問題なし」と書かない。', $S(['tank_id' => $int('そのお客様の浄化槽の id')] + $fy + ['comment' => $str('まとめ'), 'by' => $by], ['tank_id', 'from', 'to', 'comment'])],
    'rules' => ['保守点検・清掃・法定検査・記録・届出の決まり、確かめる先、条文の出どころ。', $S([])],
];
$TOOLS = []; $MAP = []; foreach ($T as $k => $x) { $TOOLS[] = ['name' => 'jk_' . $k, 'description' => $x[0], 'inputSchema' => $x[1]]; $MAP['jk_' . $k] = $k; }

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
                'serverInfo' => ['name' => 'kjoukasou', 'version' => '0.1.0'],
                'instructions' => 'Kurage 浄化槽管理台帳（浄化槽の管理会社が、お客様の浄化槽の保守点検・清掃・法定検査を管理する台帳）の窓口です。期限の日付は、記録と条文の表から計算した目安です。保守点検・清掃・法定検査は別のもので、保守点検をしていても法定検査は要ります。「未確認」「見られない」は異常が無いという意味ではないので、そのまま伝えてください。処理方式の期間が「未確認」のときは推し量らず、維持管理要領書と都道府県・市に確かめるよう伝えてください。お客様の名前・住所・電話・社内のメモ・写真は出ません。下書きは、人が画面で確かめるまで記録になりません。']);
            break;
        case 'ping': reply($id, []); break;
        case 'tools/list': reply($id, ['tools' => $TOOLS]); break;
        case 'tools/call':
            $name = (string)($m['params']['name'] ?? '');
            $args = (array)($m['params']['arguments'] ?? []);
            if (!isset($MAP[$name])) {
                reply($id, ['content' => [['type' => 'text', 'text' => 'この機能は使えません: ' . $name]], 'isError' => true]); break;
            }
            [$ok, $text] = jk_api($MAP[$name], $args);
            reply($id, ['content' => [['type' => 'text', 'text' => $text]], 'isError' => !$ok]);
            break;
        default: reply_err($id, -32601, 'Method not found: ' . $method);
    }
}
