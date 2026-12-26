<?php
/**
 * Kurage 浄化槽管理台帳 — 印刷（独自の書式）。保守点検・清掃の記録票、期間の報告書、浄化槽の履歴、現場の用紙、月の予定、清掃の帳簿。
 * 社内のメモは、どの印刷にも出さない。押さなかった項目は「未確認」と印刷し、変わりが無いようには書かない。
 * 都道府県・市で記録票の様式が決まっているときは、その様式を使う。
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
function jk_print_head(string $title, bool $land = false): void
{
    header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin'); header('X-Frame-Options: SAMEORIGIN'); if (!JK_DEMO) header('X-Robots-Tag: noindex');
    $w = $land ? '277mm' : '190mm'; $c = h(JK_BRAND_COLOR);
    echo '<!doctype html><html lang="ja"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' . (!JK_DEMO ? '<meta name="robots" content="noindex">' : '') . '<title>' . h($title) . '</title><style>'
       . '@page{size:A4 ' . ($land ? 'landscape' : 'portrait') . ';margin:10mm}*{box-sizing:border-box}body{margin:0;font-family:"Hiragino Sans","Noto Sans JP","Noto Sans CJK JP","Yu Gothic",sans-serif;color:#000;font-size:9.5pt;line-height:1.5;background:#e8eef3}'
       . '.sheet{background:#fff;max-width:' . $w . ';margin:12px auto;padding:9mm;box-shadow:0 1px 4px rgba(0,0,0,.15)}h1{font-size:15pt;text-align:center;margin:0 0 3mm;letter-spacing:.08em}h2{font-size:11pt;margin:4mm 0 2mm;border-left:4px solid ' . $c . ';padding-left:2mm;break-after:avoid}h3{font-size:9.5pt;margin:2mm 0 1mm;break-after:avoid}'
       . 'table{border-collapse:collapse;width:100%;margin:0 0 3mm}tr{break-inside:avoid}th,td{border:1px solid #000;padding:1.2mm 1.6mm;vertical-align:top;text-align:left;word-break:break-word}th{background:#e3eef6;font-weight:700;font-size:8.5pt}thead{display:table-header-group}'
       . '.un{font-weight:700;text-decoration:underline}.foot{font-size:8pt;color:#333;margin-top:3mm;border-top:1px solid #999;padding-top:2mm}.bar{max-width:' . $w . ';margin:10px auto 0;display:flex;gap:8px;flex-wrap:wrap;padding:0 6px}.bar button,.bar a{font-size:14px;padding:7px 14px;border-radius:8px;border:1px solid ' . $c . ';background:#fff;color:#0d4f70;text-decoration:none;cursor:pointer}'
       . '.to{font-size:12pt;border-bottom:1px solid #000;display:inline-block;padding:0 8mm 1mm 0;margin-bottom:2mm}.from{text-align:right;font-size:9.5pt}.box{border:1px solid #000;padding:2mm 3mm;margin:0 0 3mm;white-space:pre-wrap}.ph{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:3mm;margin:0 0 3mm}.ph figure{margin:0;break-inside:avoid}.ph img{width:100%;height:42mm;object-fit:contain;background:#f2f4f3;border:1px solid #999}.ph figcaption{font-size:8pt}.nw{white-space:nowrap}.sm{font-size:8pt;color:#333}'
       . '@media print{.noprint{display:none!important}body{background:#fff}.sheet{box-shadow:none;margin:0;padding:0;max-width:none}.bar{display:none}th{-webkit-print-color-adjust:exact;print-color-adjust:exact}}@media(max-width:760px){.sheet{padding:4mm;margin:6px}.scroll{overflow-x:auto}.scroll table{min-width:640px}.ph{grid-template-columns:repeat(2,minmax(0,1fr))}}</style></head><body>'
       . '<div class="bar"><button onclick="print()">印刷する</button><a href="' . h(jk_u()) . '">台帳に戻る</a></div><div class="sheet">';
}
function jk_print_foot(string $more = ''): void { echo '<p class="foot">' . ($more !== '' ? h($more) . '<br>' : '') . h(jk_disclaimer()) . '</p></div></body></html>'; }
function jk_pun(string $s, string $w = '未確認'): string { return $s !== '' ? nl2br(h($s)) : '<span class="un">' . h($w) . '</span>'; }
function jk_ptable(array $head, array $rows, string $empty): string
{
    if (!$rows) return '<p>' . h($empty) . '</p>'; $o = '<div class="scroll"><table><thead><tr>'; foreach ($head as $x) $o .= '<th>' . h($x) . '</th>'; $o .= '</tr></thead><tbody>';
    foreach ($rows as $r) { $o .= '<tr>'; foreach ($r as $c) $o .= '<td>' . $c . '</td>'; $o .= '</tr>'; } return $o . '</tbody></table></div>';
}
function jk_page_print(int $id): void
{
    $f = jk_get_s('f'); if ($f === 'plan') { jk_print_plan(jk_ym(jk_get_s('m')) ?: substr(jk_today(), 0, 7), jk_get_s('city')); return; } if ($f === 'sheet' && ($t = jk_tank($id))) { jk_print_sheet($t); return; } if ($f === 'tank' && ($t = jk_tank($id))) { jk_print_tank($t); return; }
    if ($f === 'rec' && ($v = jk_get('recs', $id)) && $v['status'] === '' && in_array($v['kind'], array('mainte', 'clean', 'extra'), true)) { jk_print_rec($v); return; }
    if ($f === 'book' || $f === 'report') { if (!jk_office()) { jk_404('この印刷は、事務の人だけが開けます', 403); return; } if ($f === 'book') { $y = jk_get_i('y'); jk_print_book($y >= 1985 && $y <= 2100 ? $y : (int)substr(jk_today(), 0, 4)); return; } $c = jk_get('clients', jk_get_i('client')); $a = jk_date(jk_get_s('from')); $b = jk_date(jk_get_s('to')); if ($c && $a !== '' && $b !== '' && $a <= $b) { jk_print_report($c, $a, $b); return; } }
    jk_404('印刷するものが見つかりません');
}
function jk_print_from(string $d): string { return '<p class="from">' . h(JK_ORG_NAME) . (JK_ORG_TEL !== '' ? '　' . h(JK_ORG_TEL) : '') . (JK_ORG_NOTE !== '' ? '<br>' . h(JK_ORG_NOTE) : '') . '<br>作成日 ' . h($d) . '</p>'; }
function jk_print_to(array $c): string { return '<div class="to">' . h($c['name']) . '　' . (in_array($c['kind'], array('', 'home'), true) ? '様' : '御中') . '</div>'; }
/** 項目ごとの見たこと。未確認・見られないも、そのまま出す。 */
function jk_print_checks(array $v): string
{
    $ck = jk_json($v['checks']); $nt = jk_json($v['notes']); $rows = array(); foreach (jk_points() as $k => $x) { $m = (string)($ck[$k] ?? ''); $l = jk_marks()[$m][0]; $rows[] = array(h($x['t']), ($m === 'some' ? '<b>気になる</b>' : (in_array($m, array('', 'na'), true) ? '<span class="un">' . h($l) . '</span>' : h($l))) . (isset($nt[$k]) ? '：' . nl2br(h($nt[$k])) : '')); } return jk_ptable(array('見た項目', 'ようす・したこと'), $rows, '');
}
function jk_print_reads(array $v, array $t): string { $r = array(); foreach (jk_read_rows($v, $t) as $x) $r[] = array(h($x[0]), '<b>' . h($x[1]) . '</b>', $x[2] !== '' ? h($x[2]) . ($x[3] === false ? '　<span class="un">範囲の外</span>' : '') : '—'); return $r ? jk_ptable(array('測ったもの', '値', '望ましい範囲（国の通知）'), $r, '') . '<p class="sm">範囲を外れたことだけで、不適正と判断されるものではありません。</p>' : ''; }
function jk_print_photos(string $o, int $id, string $d = ''): string { $r = ''; foreach (jk_files($o, $id, true) as $f) if ($f['mime'] === 'image/jpeg') $r .= '<figure><img src="' . h(jk_u('file', array('id' => $f['id']))) . '" alt=""><figcaption>' . h(trim($d . ' ' . $f['caption'])) . '</figcaption></figure>'; return $r !== '' ? '<div class="ph">' . $r . '</div>' : ''; }
function jk_print_tankhead(array $t): string { return '<table><tr><th style="width:36mm">設置場所</th><td>' . h($t['sname']) . '　' . jk_pun(trim($t['city'] . ' ' . $t['address'])) . '</td></tr><tr><th>浄化槽</th><td>管理番号 ' . h($t['no']) . '　' . h(jk_kind_text($t)) . ($t['maker'] . $t['model'] !== '' ? '<br>' . h(trim($t['maker'] . ' ' . $t['model'])) : '') . '</td></tr></table>'; }
/** 1回ごとの記録票。保守点検・清掃の記録として、お客様に渡す。 */
function jk_print_rec(array $v): void
{
    $t = jk_tank((int)$v['tank_id']); $c = jk_get('clients', (int)$t['client_id']); $k = $v['kind']; $lab = $k === 'extra' ? '臨時の対応' : jk_rec_label($k); jk_print_head('浄化槽の' . $lab . 'の記録 ' . $t['no'] . ' ' . $v['done_on']); if ($v['void_on'] !== '') echo '<div class="box"><b>この記録は取り消しました（' . h($v['void_on'] . '）：' . $v['void_why']) . '</b></div>';
    echo '<h1>浄化槽の' . h($lab) . 'の記録</h1>' . jk_print_to($c) . jk_print_from(jk_today()) . jk_print_tankhead($t) . '<table><tr><th style="width:36mm">' . ($k === 'clean' ? '清掃した日' : ($k === 'mainte' ? '点検した日' : '対応した日')) . '</th><td><b>' . h($v['done_on']) . '</b></td></tr><tr><th>した人</th><td>' . h(($v['org'] !== '' ? $v['org'] : JK_ORG_NAME) . '　' . $v['person']) . ($v['qual'] !== '' ? '<br>' . h($v['qual']) : '') . ($v['permit_no'] !== '' ? '<br>清掃業の許可 ' . h($v['permit_no']) : '') . '</td></tr>';
    if ($k === 'clean') echo '<tr><th>引き出し</th><td>' . jk_pun(jk_scopes()[$v['scope']] ?? '') . '　' . jk_pun($v['amount'] !== '' ? $v['amount'] . ' m³' : '', '量は未確認') . ((int)$v['for_rest'] ? '<br>使用の休止に当たっての清掃' : '') . '</td></tr><tr><th>張り水</th><td>' . jk_pun($v['water']) . '</td></tr><tr><th>汚泥の搬入先</th><td>' . jk_pun($v['dest']) . '</td></tr>';
    else echo ($v['judge'] !== '' ? '<tr><th>点検した人の見立て</th><td><b>' . h(jk_judges()[$v['judge']][0] ?? '') . '</b>' . ($v['why'] !== '' ? '　' . h($v['why']) : '') . '</td></tr>' : '') . ($v['next_on'] !== '' ? '<tr><th>次に見る日</th><td>' . h($v['next_on']) . '</td></tr>' : '') . ($v['chem'] !== '' ? '<tr><th>消毒剤</th><td>' . h($v['chem']) . '</td></tr>' : ''); echo '</table>';
    if ($v['findings'] !== '') echo '<h2>' . ($k === 'clean' ? 'したこと・気づいたこと' : 'ようすと、したこと') . '</h2><div class="box">' . h($v['findings']) . '</div>'; if ($k === 'mainte' || jk_json($v['checks'])) echo '<h2>見た項目</h2>' . jk_print_checks($v); $x = jk_print_reads($v, $t); if ($x !== '') echo '<h2>測った値</h2>' . $x; $x = jk_print_photos('rec', (int)$v['id']); if ($x !== '') echo '<h2>写真</h2>' . $x;
    $d = jk_dues($t); echo '<h2>次の予定（作成日の時点）</h2>' . jk_ptable(array('仕事', '期限の目安'), array_map(fn($k) => array(h(jk_due_names()[$k]), jk_print_due($d[$k])), array_keys($d)), '');
    if ($k !== 'extra') echo '<table><tr><th style="width:36mm">渡した日</th><td style="height:9mm">' . h($v['given_on']) . '</td><th style="width:36mm">受け取った人</th><td></td></tr></table><p class="sm">この記録は、浄化槽管理者（お客様）が3年間保存します（環境省関係浄化槽法施行規則 第5条第8項）。写しは当社が3年間保存します（同条第9項）。</p>'; jk_print_foot($k === 'mainte' ? '保守点検は、都道府県知事が指定した指定検査機関が行う法定検査（7条検査・11条検査）とは別のものです。' : '');
}
/** 次の期限。過ぎたものも、そのまま出す。 */
function jk_print_due(array $d): string { return $d['st'] === 'na' ? h($d['why']) : ($d['st'] === 'unknown' ? '<span class="un">未確認</span>　' . h($d['why']) : '<b>' . h($d['date']) . '</b>' . ($d['st'] === 'over' ? '　<span class="un">過ぎています</span>' : '')); }
function jk_print_finds(array $a): string { return jk_ptable(array('見つけた日', '指摘・したこと', '進み具合'), array_map(fn($f) => array('<span class="nw">' . h($f['found_on']) . '</span><br>' . h(jk_find_from()[$f['source']] ?? ''), nl2br(h($f['what'])) . ($f['fix'] !== '' ? '<br>直し方：' . h(jk_fix_kinds()[$f['fix']]) : '') . ($f['doer'] !== '' ? '<br>直す人：' . h($f['doer']) : '') . ($f['result'] !== '' ? '<br>結果：' . nl2br(h($f['result'])) : ''), h($f['state'] === 'plan' ? 'お知らせします' : (jk_find_states()[$f['state']] ?? '')) . '<br><span class="nw">' . h($f['state'] === 'done' ? $f['done_on'] : ($f['plan_on'] !== '' ? '予定 ' . $f['plan_on'] : '')) . '</span>'), $a), '記録はありません。'); }
/** 記録1件の中身を短く（報告書・履歴用）。 */
function jk_print_line(array $v, array $t): array
{
    $k = $v['kind']; $b = array(); if ($k === 'i7' || $k === 'i11') { $b[] = '<b>' . h(jk_results()[$v['result']][0] ?? '未確認') . '</b>'; if ($v['points'] !== '') $b[] = nl2br(h($v['points'])); } elseif ($k === 'clean') $b[] = h((jk_scopes()[$v['scope']] ?? '引き出しは未確認') . ($v['amount'] !== '' ? '・' . $v['amount'] . 'm³' : '')); else { if ($v['judge'] !== '') $b[] = '<b>' . h(jk_judges()[$v['judge']][0] ?? '') . '</b>'; if ($k === 'mainte' && jk_json($v['checks'])) $b[] = h(jk_result($v)['text']); }
    $r = array(); foreach (jk_read_rows($v, $t) as $x) $r[] = $x[0] . ' ' . $x[1]; if ($r) $b[] = h(implode('・', $r)); if ($v['findings'] !== '') $b[] = nl2br(h($v['findings'])); return array('<span class="nw">' . h($v['done_on']) . '</span>', h(jk_rec_label($k)), implode('<br>', $b), h($v['org'] !== '' ? $v['org'] : JK_ORG_NAME) . '<br>' . h($v['person'] === $v['org'] ? '' : $v['person']));
}
function jk_print_report(array $c, string $a, string $b): void
{
    $m = jk_report_data((int)$c['id'], $a, $b); jk_print_head('浄化槽の管理の報告 ' . $c['name'] . ' ' . $a); $n = array(); foreach ($m['n'] as $k => $x) $n[] = jk_rec_label($k) . ' ' . $x . '回'; echo '<h1>浄化槽の管理の報告書</h1>' . jk_print_to($c) . jk_print_from(jk_today()) . '<table><tr><th style="width:36mm">報告の期間</th><td>' . h($a) . ' 〜 ' . h($b) . '</td></tr><tr><th>この期間の記録</th><td>' . h(implode('　', $n)) . '</td></tr></table>'; if (($m['report']['comment'] ?? '') !== '') echo '<div class="box">' . h($m['report']['comment']) . '</div>';
    foreach ($m['tanks'] as $x) { $t = $x['t']; echo '<h2>' . h($t['no'] . '　' . $t['sname']) . '</h2>' . jk_print_tankhead($t) . '<h3>この期間の点検・清掃・検査</h3>' . jk_ptable(array('した日', '種類', '中身', 'した会社・人'), array_map(fn($v) => jk_print_line($v, $t), $x['recs']), 'この期間の記録はありません。'); if ($x['finds']) echo '<h3>指摘と直し</h3>' . jk_print_finds($x['finds']);
        $p = ''; foreach ($x['recs'] as $v) $p .= jk_print_photos('rec', (int)$v['id'], $v['done_on']); foreach ($x['finds'] as $f) $p .= jk_print_photos('find', (int)$f['id'], $f['found_on']); if ($p !== '') echo '<h3>写真</h3>' . $p; echo '<h3>次の予定（作成日の時点）</h3>' . jk_ptable(array('仕事', '期限の目安'), array_map(fn($k) => array(h(jk_due_names()[$k]), jk_print_due($x['dues'][$k])), array_keys($x['dues'])), ''); foreach ($x['notices'] as $o) echo '<p>お客様が出す届出・報告：<b>' . h($o['l']) . '</b>（' . h($o['by']) . ' まで・' . h($o['law']) . '）</p>'; }
    if (!$m['tanks']) echo '<p>この期間に報告する浄化槽はありません。</p>'; jk_print_foot('保守点検と清掃の1回ごとの記録は、記録票でお渡しします。法定検査（7条検査・11条検査）は、指定検査機関が行う別の検査です。');
}
function jk_print_tank(array $t): void
{
    $id = (int)$t['id']; jk_print_head('浄化槽の履歴 ' . $t['no']); $d = jk_dues($t); echo '<h1>浄化槽の履歴</h1>' . jk_print_from(jk_today()) . '<table><tr><th style="width:36mm">浄化槽管理者</th><td>' . h($t['cname']) . '</td></tr><tr><th>使用開始</th><td>' . jk_pun($t['start_on']) . '</td></tr><tr><th>処理性能</th><td>' . jk_pun(isset(jk_bods()[$t['bod']]) ? 'BOD ' . jk_bods()[$t['bod']] : '') . '</td></tr></table>' . jk_print_tankhead($t) . '<h2>いまの期限</h2>' . jk_ptable(array('仕事', '期限の目安', '理由'), array_map(fn($k) => array(h(jk_due_names()[$k]), jk_print_due($d[$k]), h($d[$k]['st'] === 'na' ? '' : $d[$k]['why'])), array_keys($d)), '');
    echo '<h2>点検・清掃・検査の記録</h2>' . jk_ptable(array('した日', '種類', '中身', 'した会社・人'), array_map(fn($v) => jk_print_line($v, $t), jk_recs("v.tank_id = ? AND v.status = '' AND v.void_on = ''", array($id), 200)), '記録はありません。') . '<h2>指摘と直し</h2>' . jk_print_finds(jk_finds($id, false)); jk_print_foot();
}
/** 現場で書く紙。電波の届かない所で使い、あとで台帳に入れる。 */
function jk_print_sheet(array $t): void
{
    jk_print_head('点検の用紙 ' . $t['no']); $p = jk_last((int)$t['id'], array('mainte')); $pc = $p ? jk_json($p['checks']) : array(); $pn = $p ? jk_json($p['notes']) : array(); echo '<h1>浄化槽の保守点検の用紙</h1>' . jk_print_tankhead($t) . '<table><tr><th style="width:36mm">入り方・目印</th><td>' . h($t['way']) . '</td></tr><tr><th>前の点検</th><td>' . ($p ? h($p['done_on'] . '　' . (jk_judges()[$p['judge']][0] ?? '')) . '<br>' . nl2br(h($p['findings'])) : 'なし') . '</td></tr><tr><th>点検した日・人</th><td style="height:9mm"></td></tr></table>'; $op = jk_finds((int)$t['id']); if ($op) echo '<div class="box">まだ済んでいない指摘：' . h(implode('／', array_map(fn($f) => mb_strimwidth($f['what'], 0, 100, '…'), $op))) . '</div>';
    echo jk_ptable(array('項目', '変わりなし・調整・気になる・見られない・無い', 'ようす・したこと'), array_map(fn($k, $x) => array('<b>' . h($x['t']) . '</b><br><span class="sm">' . h($x['ex']) . '</span>', '<span class="nw">変 ・ 調 ・ 気 ・ 見 ・ 無</span>', '<div style="min-height:9mm">' . (($pc[$k] ?? '') === 'some' ? '<span class="sm">前：' . h($pn[$k] ?? '気になる') . '</span>' : '') . '</div>'), array_keys(jk_points()), jk_points()), '');
    echo jk_ptable(array_map(fn($r) => str_replace(array('（水素イオン濃度指数）', '（洗浄水との差）'), '', $r[0]) . ($r[1] !== '' ? ' ' . $r[1] : ''), array_values(jk_reads())), array(array_fill(0, count(jk_reads()), '<div style="height:9mm"></div>')), '') . '<table><tr><th style="width:36mm">消毒剤（残り・足した）</th><td></td></tr><tr><th>見立て・次に見る日</th><td style="height:12mm"></td></tr><tr><th>ようす・したこと</th><td style="height:22mm"></td></tr></table>'; jk_print_foot('丸が付いていない項目は「未確認」として入れます。');
}
function jk_print_plan(string $m, string $city): void
{
    jk_print_head('月の予定 ' . $m, true); echo '<h1>月の予定　' . h($m) . '</h1>' . jk_print_from(jk_today()); $n = 0; foreach (jk_plan($m) as $c => $l) if ($city === '' || $city === $c) { $n += count($l); echo '<h2>' . h($c) . '（' . count($l) . ' 基）</h2>' . jk_ptable(array('管理番号', 'お客様・設置場所', '所在地', '入り方・目印', '仕事と期限', '済'), array_map(fn($x) => array(h($x['t']['no']), h($x['t']['cname']) . '<br>' . h($x['t']['sname']), h($x['t']['address']), h($x['t']['way']), implode('<br>', array_map(fn($k) => h(jk_due_names()[$k] . '　' . ($x['w'][$k]['days'] ? (count($x['w'][$k]['days']) > 3 ? $x['w'][$k]['days'][0] . ' から ' . count($x['w'][$k]['days']) . '回' : implode('・', $x['w'][$k]['days'])) : '未確認')), array_keys($x['w']))), '□'), $l), ''); } if (!$n) echo '<p>この月に期限が来る仕事はありません。</p>'; jk_print_foot('お客様の名前と所在地が載っています。持ち出したら、終わったあとに会社の決まりで処分してください。');
}
/** 清掃業者の帳簿（営業所ごと・1年ごとに閉じる）。条文の3つの記載事項を出す。 */
function jk_print_book(int $y): void
{
    jk_print_head('清掃の帳簿 ' . $y . '年'); echo '<div class="bar noprint" style="margin:0 0 3mm"><a href="' . h(jk_u('print', array('f' => 'book', 'y' => $y - 1))) . '">前の年</a><a href="' . h(jk_u('print', array('f' => 'book', 'y' => $y + 1))) . '">次の年</a></div><h1>浄化槽の清掃の帳簿　' . $y . '年</h1>' . jk_print_from(jk_today()) . jk_ptable(array('清掃の年月日', '浄化槽管理者の氏名又は名称', '設置場所', '引き出した量', '搬入先'), array_map(fn($r) => array('<span class="nw">' . h($r['done_on']) . '</span>', h($r['cname']), h($r['address'] ?: $r['sname']) . '<br><span class="sm">' . h($r['no']) . '</span>', $r['amount'] !== '' ? h($r['amount']) . ' m³' : '<span class="un">未確認</span>', jk_pun($r['dest'])), jk_book($y)), 'この年の清掃の記録はありません。'); jk_print_foot('清掃業者の帳簿は、営業所ごとに、毎月末までに前月分までを書き、1年ごとに閉鎖して、閉鎖後5年間保存します（浄化槽法 第40条・施行規則 第14条）。営業所が複数あるときは、営業所ごとに分けて台帳を置いてください。自社がした清掃だけが載ります。');
}
