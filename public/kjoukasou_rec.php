<?php
/**
 * Kurage 浄化槽管理台帳 — 記録の画面（保守点検・清掃・法定検査・臨時の記録、指摘と直し、お客様への報告書）。
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);

/** 同じ画面から2回送られたとき（once の重なり）は、1回目だけを残す。$f が書き、true なら書けた。 */
function jk_write_once(string $table, bool $new, string $once, callable $f): bool
{
    try { jk_tx($f); return true; } catch (PDOException $e) { if ($new && jk_one("SELECT id FROM $table WHERE once = ?", array($once))) return false; throw $e; }
}
/** この記録を直せるか。下書きは事務だけ。点検の担当は、自分が入れた数日以内の記録だけ。取り消したものは、だれも直せない。 */
function jk_can_edit(array $v): bool { if ($v['void_on'] !== '') return false; return jk_office() || ($v['status'] === '' && (int)$v['user_id'] === (int)jk_me()['id'] && $v['done_on'] >= jk_add_days(jk_today(), -JK_EDIT_DAYS)); }

/* ----- 記録の一覧 ----- */
function jk_rec_table(array $rs, bool $who): string
{
    $mu = fn(string $x) => $x !== '' ? '<br><span class="mut">' . h($x) . '</span>' : '';
    return jk_table(array_merge(array('した日・種類'), $who ? array('浄化槽') : array(), array('結果・見立て', '中身', '渡した日', '')), array_map(function ($v) use ($who, $mu) {
        $k = $v['kind']; $ins = $k === 'i7' || $k === 'i11'; $d = '<b class="nw">' . h($v['done_on']) . '</b><br>' . h(jk_rec_label($k)) . ($v['status'] === 'draft' ? '<br>' . jk_tag('draft', 'AI の下書き') : '') . ($v['void_on'] !== '' ? '<br>' . jk_tag('gray', '取り消し') : ''); $b = array();
        if ($k === 'mainte') { $x = jk_result($v); $b[] = $x['text']; } if ($k === 'clean') $b[] = (jk_scopes()[$v['scope']] ?? '引き出しは未確認') . ($v['amount'] !== '' ? '・' . $v['amount'] . 'm³' : '');
        $r = array(); foreach (jk_read_rows($v, array('kind' => $v['tkind'] ?? '', 'bod' => '')) as $x) $r[] = $x[0] . ' ' . $x[1]; if ($r) $b[] = implode('・', array_slice($r, 0, 4)); $tx = $ins ? $v['points'] : $v['findings']; if ($tx !== '') $b[] = mb_strimwidth($tx, 0, 120, '…'); $nf = count(jk_files('rec', (int)$v['id'])); if ($nf) $b[] = '写真・書類 ' . $nf;
        $st = $ins ? jk_tag(jk_results()[$v['result']][1] ?? 'unknown', jk_results()[$v['result']][0] ?? '未確認') : ($k === 'clean' ? '—' : ($v['judge'] === '' && $v['org'] === '（前の台帳から）' ? '—' : jk_judge_tag($v['judge']) . ($v['next_on'] !== '' ? $mu('次 ' . $v['next_on']) : '')));
        $gv = $ins || $k === 'extra' ? '—' : ($v['org'] !== '' && $v['given_on'] === '' ? '<span class="mut">ほかの会社の記録</span>' : ($v['given_on'] !== '' ? '<span class="nw">' . h($v['given_on']) . '</span>' . $mu(mb_strimwidth(jk_gives()[$v['given_how']] ?? '', 0, 20, '…')) : jk_tag('near', 'まだ')));
        $go = jk_can_edit($v) ? jk_a($v['status'] === 'draft' ? '確かめる' : '開く', 'rec_edit', array('id' => $v['id'])) : ''; $go .= $v['status'] === '' && !$ins ? ' ' . jk_a('記録票', 'print', array('f' => 'rec', 'id' => $v['id'])) : '';
        return array_merge(array($d), $who ? array(jk_tlink(array('id' => $v['tank_id']) + $v)) : array(), array($st, implode('<br>', array_map(fn($x) => h($x), $b)) . $mu(trim($v['person'] . ($v['org'] !== '' && $v['org'] !== $v['person'] ? '　' . $v['org'] : ''))), $gv, $go));
    }, $rs), '記録はまだありません。', true);
}
function jk_page_recs(): void
{
    $ym = jk_ym(jk_get_s('ym')); $k = jk_get_s('k'); if (!isset(jk_rec_kinds()[$k])) $k = ''; $g = jk_get_s('g') === '1'; $w = '1=1'; $a = array(); if ($ym !== '') { $w .= ' AND substr(v.done_on, 1, 7) = ?'; $a[] = $ym; } if ($k !== '') { $w .= ' AND v.kind = ?'; $a[] = $k; } if ($g) $w .= " AND v.kind IN ('mainte', 'clean') AND v.given_on = '' AND v.org = '' AND v.status = '' AND v.void_on = ''"; $rs = jk_recs($w, $a, 300);
    jk_begin('点検・清掃・検査の記録', 'recs', jk_office() ? jk_a('CSV に書き出す', 'csv', array('t' => 'recs')) : ''); echo '<form class="bar"><input type="hidden" name="p" value="recs"><select name="k" aria-label="種類"><option value="">すべての種類</option>'; foreach (array_keys(jk_rec_kinds()) as $x) echo '<option value="' . $x . '"' . ($k === $x ? ' selected' : '') . '>' . h(jk_rec_label($x)) . '</option>';
    echo '</select><input type="text" name="ym" value="' . h($ym) . '" placeholder="年月（2026-04）" aria-label="年月" style="max-width:170px"><label class="c"><input type="checkbox" name="g" value="1"' . ($g ? ' checked' : '') . '> <span>渡していないもの</span></label><button class="btn sm">しぼる</button></form><div class="card">' . jk_rec_table($rs, true) . (count($rs) === 300 ? '<p class="mut">新しい 300 件までを出しています。種類か年月でしぼってください。</p>' : '') . '<p class="mut">記録は、浄化槽の画面から入れます。</p></div>'; jk_foot();
}

/* ----- 記録を入れる・直す ----- */
/** 点検の項目。初めはどれも「未確認」。まとめて「変わりなし」にするボタンは、わざと置いていない。 */
function jk_check_form(array $ck, array $nt, ?array $prev): string
{
    $pc = $prev ? jk_json($prev['checks']) : array(); $pn = $prev ? jk_json($prev['notes']) : array(); $o = '<h3 class="g">見た項目</h3><p class="mut">押していない項目は「未確認」のまま残り、変わりなしには数えません。規則 第2条の保守点検の技術上の基準から、当社で項目に分けたものです。処理方式ごとの細かい項目は、製造者の維持管理要領書と、都道府県・市の記録票で確かめてください。</p>';
    foreach (jk_points() as $k => $x) {
        $cur = (string)($ck[$k] ?? ''); $o .= '<div class="it" data-k="' . $k . '"><b id="l_' . $k . '">' . h($x['t']) . ' <span class="mut">' . h($x['ex']) . '</span></b>' . (($pc[$k] ?? '') === 'some' ? '<p class="mut">前の点検：気になる' . (isset($pn[$k]) ? '（' . h($pn[$k]) . '）' : '') . '</p>' : '') . '<div class="seg" role="radiogroup" aria-labelledby="l_' . $k . '">';
        foreach (jk_marks() as $m => $z) $o .= '<label><input type="radio" name="ck[' . $k . ']" value="' . $m . '" data-k="' . $z[1] . '"' . ($cur === (string)$m ? ' checked' : '') . '><span>' . h($z[0]) . '</span></label>';
        $o .= '</div><textarea name="nt[' . $k . ']" aria-label="' . h($x['t']) . 'のようす" placeholder="どこが・どうなっているか。したこと（見られなかったときは理由）"' . (in_array($cur, array('some', 'na', 'adj'), true) || isset($nt[$k]) ? '' : ' hidden') . '>' . h($nt[$k] ?? '') . '</textarea></div>';
    }
    return $o;
}
/** 点検の期間の外・入力の順など、保存は止めないが知らせること。 */
function jk_rec_hint(string $kind, array $n, array $t): string
{
    $w = array(); if ($kind === 'mainte' || $kind === 'extra') { foreach (jk_read_rows($n, $t) as $r) if ($r[3] === false) $w[] = $r[0] . ' ' . $r[1] . ' は、望ましい範囲（' . $r[2] . '）の外です'; }
    if ($kind === 'clean' && $n['scope'] === 'other') $w[] = '全部の槽を引き出していない理由が、したことに書いてあるかを確かめてください'; return $w ? '【確かめること】' . implode('。', $w) . '。' : '';
}
function jk_page_rec_edit(int $id): void
{
    $v0 = $id ? jk_get('recs', $id) : null; $t = $id && !$v0 ? null : jk_tank($v0 ? (int)$v0['tank_id'] : jk_get_i('tank')); $kind = $v0 ? $v0['kind'] : (jk_get_s('k') ?: 'mainte'); if (!$t || !isset(jk_rec_kinds()[$kind])) { jk_404($id ? '記録が見つかりません' : '浄化槽が見つかりません'); return; }
    $tid = (int)$t['id']; $of = jk_office(); $me = jk_me(); $err = ''; $draft = $v0 && $v0['status'] === 'draft'; $ins = $kind === 'i7' || $kind === 'i11'; $lab = jk_rec_label($kind); $src = jk_src(); $act = jk_post() && (isset($_POST['void']) || isset($_POST['del']));
    if ($v0 && !jk_can_edit($v0)) { jk_404($v0['void_on'] !== '' ? 'この記録は取り消してあります（' . $v0['void_on'] . '・' . $v0['void_why'] . '）。直せません' : 'この記録は、事務の人だけが直せます（点検の担当が直せるのは、自分が入れた ' . JK_EDIT_DAYS . '日以内の記録です）', $v0['void_on'] !== '' ? 409 : 403); return; }
    if (!$of && $ins) { jk_404('法定検査の結果は、事務の人が入れます', 403); return; } if (!$v0 && ($t['cend'] !== '' || $t['state'] === 'end')) { jk_404('この浄化槽は、受け持ちが終わったか、使うのをやめています', 409); return; }
    $prev = jk_last($tid, array($kind), $id); $once = jk_once($src); $back = jk_u('tank', array('id' => $tid)); $sp = jk_rec_spec($kind); $v = $v0 ?? array('done_on' => jk_today(), 'person' => $ins ? '' : $me['name'], 'qual' => $me['qual'], 'checks' => '{}', 'notes' => '{}');
    if (!$v0 && $kind === 'clean') { $pm = jk_all("SELECT * FROM permits WHERE kind = 'clean' ORDER BY d_to DESC"); foreach ($pm as $p) if ($t['city'] !== '' && in_array($t['city'], array_map('trim', preg_split('/[・、,\s]+/u', $p['area']) ?: array()), true)) { $v['permit_no'] = trim($p['office'] . ' ' . $p['num']); break; } } if (!$v0 && $kind === 'i11' && $prev) $v['org'] = $prev['org'] === '（前の台帳から）' ? '' : $prev['org'];
    if ($act && $v0) {
        if (!$of) { jk_404('記録を取り消せるのは、事務の人だけです', 403); return; }
        if (isset($_POST['del'])) { if (!$draft) $err = '記録は消せません。間違えたときは、理由を書いて取り消します。'; else { jk_tx(function () use ($id) { jk_delete_files('rec', $id); jk_exec('DELETE FROM recs WHERE id = ?', array($id)); }); jk_flash('下書きを捨てました。'); jk_go($back); return; } }
        else {
            $why = jk_post_s('void_why', 300); if ($draft) $err = '下書きは「この下書きを捨てる」を使います。'; elseif ($why === '') $err = '取り消す理由を書いてください。';
            else { $m = ''; jk_tx(function () use ($id, $v0, $why, $t, $lab, &$m) { jk_rev($v0); jk_update('recs', $id, array('void_on' => jk_today(), 'void_why' => $why)); foreach (jk_all('SELECT * FROM finds WHERE src = ?', array('rec:' . $id)) as $f) { if ($f['state'] === 'plan' && $f['told_on'] === '' && $f['reply'] === '' && !jk_files('find', (int)$f['id'])) jk_exec('DELETE FROM finds WHERE id = ?', array((int)$f['id'])); else $m = 'この記録から作った指摘には、やりとりが入っているので残してあります。'; } jk_log((int)$t['client_id'], $lab . 'の記録（' . $v0['done_on'] . '・' . $t['no'] . '）を取り消した：' . $why); }); jk_flash('記録を取り消しました。期限・報告書・集計には数えません（取り消したことと、中身は残ります）。' . $m); jk_go($back); return; }
        }
    } elseif (jk_post()) {
        if (!$v0 && jk_one('SELECT id FROM recs WHERE once = ?', array($once))) { jk_flash('この記録は、もう保存されています。'); jk_go($back); return; }
        [$n, $err] = jk_read($sp, $_POST); if ($kind === 'mainte' || $kind === 'extra') $n += jk_read_checks($_POST['ck'] ?? null, $_POST['nt'] ?? null); if ($err === '') $err = jk_check_rec($kind, $n, $t, $id);
        if ($err === '') {
            $n['status'] = ''; if (!$v0 || $draft) $n['user_id'] = (int)$me['id']; $msg = '';
            if (!jk_write_once('recs', !$v0, $once, function () use (&$id, &$msg, $v0, $draft, $n, $tid, $kind, $once) { if ($v0) { $df = false; foreach ($n as $k => $x) if ((string)$x !== (string)$v0[$k]) $df = true; if (!$draft && $df) jk_rev($v0); jk_update('recs', $id, $n); } else $id = jk_insert('recs', $n + array('tank_id' => $tid, 'kind' => $kind, 'once' => $once)); $msg = jk_sync_rec($id); })) { jk_flash('この記録は、もう保存されています。'); jk_go($back); return; }
            $fe = jk_save_files('rec', $id, (int)$t['client_id']); $m = $kind === 'mainte' ? jk_result(jk_get('recs', $id))['text'] . '。' : ''; jk_flash(trim($t['no'] . ' の' . $lab . 'を保存しました。' . $m . ($fe !== '' ? '【写真】' . $fe . ' ' : '') . $msg . jk_rec_hint($kind, $n, $t) . (in_array($kind, array('mainte', 'clean'), true) && $n['org'] === '' && $n['given_on'] === '' ? '記録票を印刷して、お客様に渡してください。' : ''))); jk_go($back); return;
        }
    }
    if ($src && !$act) $v = jk_read_checks($src['ck'] ?? null, $src['nt'] ?? null) + jk_shown($sp, $src, $v); $ck = jk_json((string)$v['checks']); $nt = jk_json((string)$v['notes']);
    if ($src && !$act && is_array($src['nt'] ?? null)) foreach ($src['nt'] as $k => $x) if (is_string($x) && $x !== '') $nt[$k] = $x; jk_begin($lab . ($v0 ? 'の記録を直す' : 'を入れる'), 'recs', $v0 && !$draft && !$ins ? jk_a('記録票を印刷する', 'print', array('f' => 'rec', 'id' => $id)) : '', $err); echo jk_kept($src);
    echo '<p class="mut"><a href="' . h($back) . '">' . h(jk_tname($t)) . '</a>　' . h(jk_kind_text($t)) . '</p><div class="card">'; if ($draft) echo '<div class="note">これは AI の下書き（' . h($v0['draft_by']) . '）です。中身を確かめて「確かめて記録にする」を押すまで、期限・報告・指摘の一覧に入りません。</div>';
    if ($t['way'] !== '') echo '<div class="info">入り方・目印：' . h($t['way']) . '</div>'; if ($t['note'] !== '') echo '<div class="note">社内のメモ：' . nl2br(h($t['note'])) . '</div>'; if ($kind === 'clean') { $cm = jk_clean_months((string)$t['method']); echo '<div class="info">' . h('清掃の回数：' . $cm[1]) . '</div>'; [$s, $x] = jk_permit_for('clean', $t); if ($s === 'none' || $s === 'over') echo '<div class="note">' . h($x . '。自社でするときは、許可の区域と期間を確かめてください。') . '</div>'; }
    if ($kind === 'mainte') { $iv = jk_interval($t); echo '<div class="info">' . h('点検の期間：' . ($iv[2] !== '' ? jk_every()[$iv[2]][0] : '未確認') . '（' . $iv[1] . '）') . '</div>'; } if ($ins) echo '<div class="info">指定検査機関の結果書を見て、書いてあるとおりに入れます。結果がまだなら「結果を待っている」にします。</div>';
    if ($prev) echo '<div class="info">前の' . h($lab) . '（' . h($prev['done_on']) . '）：' . h(trim(($ins ? (jk_results()[$prev['result']][0] ?? '') : ($kind === 'clean' ? (jk_scopes()[$prev['scope']] ?? '') : (jk_judges()[$prev['judge']][0] ?? '') . ($kind === 'mainte' ? '・' . jk_result($prev)['text'] : ''))))) . ($prev['findings'] !== '' ? '<br>' . nl2br(h($prev['findings'])) : '') . '</div>';
    $op = jk_finds($tid); if ($op) echo '<div class="note">まだ済んでいない指摘：' . h(implode('／', array_map(fn($f) => mb_strimwidth($f['what'], 0, 80, '…'), $op))) . '</div>'; $a = array(); $b = array(); $cut = $kind === 'mainte' || $kind === 'extra'; $in2 = false; foreach ($sp as $f) { if ($cut && str_starts_with($f['k'], 'r_')) $in2 = true; if ($in2) $b[] = $f; else $a[] = $f; }
    echo '<form method="post" enctype="multipart/form-data" data-once>' . jk_csrf() . '<input type="hidden" name="once" value="' . h($once) . '">' . jk_fields($a, $v); if ($cut) echo ($kind === 'extra' ? '<details class="box"' . ($ck ? ' open' : '') . '><summary>見た項目があれば（保守点検をしたときは「保守点検」に入れます）</summary>' : '') . jk_check_form($ck, $nt, $kind === 'mainte' ? $prev : null) . ($kind === 'extra' ? '</details>' : '') . jk_fields($b, $v);
    $rg = array(); if ($kind !== 'clean') foreach (jk_reads() as $k => [$l, $u]) { $r = jk_range($k, (string)$t['kind'], (string)$t['bod']); if ($r) $rg[] = $l . ' ' . $r[2]; } if ($rg) echo '<p class="mut">望ましい範囲（法定検査の国の通知の値。外れただけで不適正とは限りません）：' . h(implode('　', $rg)) . '</p>';
    echo jk_photo_field($ins ? '説明（例：検査結果書）' : '写真の説明（例：送風機の銘板）') . '<p class="save bar" style="margin-top:14px"><button class="btn" name="save" value="1">' . ($draft ? '確かめて記録にする' : '保存する') . '</button></p></form>';
    if ($v0) {
        echo '<h3>付いている写真・書類</h3>' . jk_files_block('rec', $id); $rv = jk_all('SELECT * FROM revs WHERE rec_id = ? ORDER BY id DESC', array($id)); $now = $v0; $rw = array(); foreach ($rv as $r) { $o = jk_json($r['body']); $rw[] = array(h(substr($r['at'], 0, 16)), h($r['who']), implode('<br>', array_map(fn($x) => h($x), jk_rev_diff($o, $now)))); $now = $o; }
        if ($rw) echo '<details class="box"><summary>直した履歴（' . count($rw) . '回・直す前の中身）</summary>' . jk_table(array('直した時', '人', '直す前'), $rw, '', true) . '</details>';
        if ($of) echo $draft ? '<form method="post" onsubmit="return confirm(\'この下書きを捨てます。\')" style="margin-top:14px">' . jk_csrf() . '<button class="btn gray sm" name="del" value="1">この下書きを捨てる</button></form>' : '<details class="box"><summary>この記録を取り消す</summary><p class="mut">浄化槽や日付を間違えて入れたときに使います。3年間の保存があるので、消さずに「取り消し」の印と理由を残します。</p><form method="post" class="bar">' . jk_csrf() . '<input type="text" name="void_why" aria-label="取り消す理由" placeholder="理由（例：別の浄化槽の記録だった）" style="max-width:420px"><button class="btn gray sm" name="void" value="1">取り消す</button></form></details>';
    }
    echo '</div>' . jk_shrink_js() . jk_once_js() . '<script>document.querySelectorAll(".it").forEach(function(d){d.addEventListener("change",function(e){if(e.target.type!=="radio")return;var t=d.querySelector("textarea");t.hidden=!(["some","na","adj"].indexOf(e.target.value)>=0||t.value!=="")})})</script>'; jk_foot();
}

/* ----- 指摘と直し ----- */
function jk_find_table(array $a, bool $who): string
{
    $c = array('done' => 'ok', 'no' => 'gray');
    return jk_table(array_merge($who ? array('浄化槽') : array(), array('見つけた日', '指摘・したこと', '進み具合', '')), array_map(function ($f) use ($who, $c) {
        $day = $f['state'] === 'done' ? $f['done_on'] : ($f['plan_on'] !== '' ? '予定 ' . $f['plan_on'] : ($f['told_on'] !== '' ? '伝えた ' . $f['told_on'] : ''));
        return array_merge($who ? array(jk_tlink($f, 'tank_id')) : array(), array('<span class="nw">' . h($f['found_on']) . '</span><br><span class="mut">' . h(jk_find_from()[$f['source']] ?? '') . '</span>' . ($f['level'] === 'hi' ? '<br>' . jk_tag('ng', '急ぐ') : ''), nl2br(h(mb_strimwidth($f['what'], 0, 180, '…'))) . '<br><span class="mut">' . h((jk_fix_kinds()[$f['fix']] ?? '直し方は未定') . ($f['doer'] !== '' ? '・' . $f['doer'] : '')) . '</span>' . ($f['result'] !== '' ? '<br><span class="mut">結果：' . h(mb_strimwidth($f['result'], 0, 160, '…')) . '</span>' : ''), jk_tag($c[$f['state']] ?? 'near', jk_find_states()[$f['state']] ?? '') . '<br><span class="mut nw">' . h($day) . '</span>', jk_a('開く', 'find_edit', array('id' => $f['id']))));
    }, $a), '指摘の記録はありません。', true);
}
function jk_page_finds(): void
{
    $all = jk_get_s('all') === '1'; $a = jk_finds(0, !$all); if (!$all) $a = array_values(array_filter($a, fn($f) => $f['cend'] === '')); jk_begin('指摘と直し', 'finds', jk_a($all ? '済んでいないものだけ' : '済んだものも出す', 'finds', $all ? array() : array('all' => 1)) . (jk_office() ? jk_a('CSV に書き出す', 'csv', array('t' => 'finds')) : ''));
    echo '<div class="card">' . jk_find_table(array_slice($a, 0, 300), true) . (count($a) > 300 ? '<p class="mut">300 件までを出しています。</p>' : '') . '<p class="mut">指摘は、点検の見立てと法定検査の結果から1件ずつ足されます。ほかの指摘は、浄化槽の画面の「指摘を足す」から入れます。</p></div>'; jk_foot();
}
function jk_page_find_edit(int $id): void
{
    $w0 = $id ? jk_get('finds', $id) : null; $t = $id && !$w0 ? null : jk_tank($w0 ? (int)$w0['tank_id'] : jk_get_i('tank')); if (!$t) { jk_404('浄化槽か記録が見つかりません'); return; } $tid = (int)$t['id']; $draft = $w0 && $w0['status'] === 'draft'; if ($draft && !jk_office()) { jk_404('AI の下書きは、事務の人が確かめます', 403); return; }
    $v = $w0 ?? array('state' => 'plan', 'found_on' => jk_today(), 'source' => 'mainte'); $err = ''; $sp = jk_spec('find'); $src = jk_src(); $once = jk_once($src); $back = jk_u('tank', array('id' => $tid)); $del = jk_post() && isset($_POST['del']);
    if ($del && $w0) { if (!jk_office()) { jk_404('記録を消せるのは、事務の人だけです', 403); return; } jk_tx(function () use ($id, $t, $w0) { jk_log((int)$t['client_id'], '指摘の行を消した：' . $w0['what']); jk_delete_files('find', $id); jk_exec('DELETE FROM finds WHERE id = ?', array($id)); }); jk_flash('消しました。'); jk_go($back); return; }
    if (jk_post()) {
        if (!$w0 && jk_one('SELECT id FROM finds WHERE once = ?', array($once))) { jk_flash('もう保存されています。'); jk_go($back); return; } [$n, $err] = jk_read($sp, $_POST); if ($err === '') $err = jk_check_find($n);
        if ($err === '') { $n['status'] = ''; if (!jk_write_once('finds', !$w0, $once, function () use (&$id, $w0, $n, $tid, $once) { if ($w0) jk_update('finds', $id, $n); else $id = jk_insert('finds', $n + array('tank_id' => $tid, 'person' => jk_me()['name'], 'once' => $once)); })) { jk_flash('もう保存されています。'); jk_go($back); return; }
            $fe = jk_save_files('find', $id, (int)$t['client_id']); jk_flash('保存しました。' . ($fe !== '' ? '【ファイル】' . $fe : '') . ($n['state'] === 'done' && $n['fix'] === 'clean' ? '清掃をしたら、清掃の記録も入れてください（次の期限は、その日から数えます）。' : '')); jk_go($back); return; }
    }
    $v = jk_shown($sp, $src, $v); jk_begin($w0 ? '指摘と直しの記録' : '指摘を足す', 'finds', '', $err); echo jk_kept($src) . '<p class="mut"><a href="' . h($back) . '">' . h(jk_tname($t)) . '</a>' . ($w0 && $w0['person'] !== '' ? '　見つけた人 ' . h($w0['person']) : '') . '</p><div class="card">' . ($draft ? '<div class="note">これは AI の下書き（' . h($w0['draft_by']) . '）です。中身を確かめて「確かめて記録にする」を押すまで、指摘の一覧に入りません。</div>' : '');
    echo '<form method="post" enctype="multipart/form-data" data-once>' . jk_csrf() . '<input type="hidden" name="once" value="' . h($once) . '">' . jk_fields($sp, $v) . jk_photo_field('説明（例：直したあと・見積書）') . '<p style="margin-top:14px"><button class="btn" name="save" value="1">' . ($draft ? '確かめて記録にする' : '保存する') . '</button></p></form>';
    if ($w0) echo '<h3>付いているファイル</h3>' . jk_files_block('find', $id) . (jk_office() ? '<form method="post" onsubmit="return confirm(\'消します。元に戻せません。\')" style="margin-top:12px">' . jk_csrf() . '<button class="btn gray sm" name="del" value="1">' . ($draft ? 'この下書きを捨てる' : 'この行を消す') . '</button></form>' : ''); echo '</div>' . jk_shrink_js() . jk_once_js(); jk_foot();
}

/* ----- お客様への報告書 ----- */
function jk_page_report(): void
{
    $c = jk_get('clients', jk_get_i('client')); $err = '';
    if (!$c) {
        $q = jk_get_s('q'); jk_begin('報告書', 'report'); $a = jk_all('SELECT * FROM clients' . ($q !== '' ? " WHERE name LIKE ? ESCAPE '\\' OR kana LIKE ? ESCAPE '\\'" : '') . " ORDER BY CASE WHEN end_on = '' THEN 0 ELSE 1 END, kana, name LIMIT 300", $q !== '' ? array_fill(0, 2, '%' . addcslashes($q, '%_\\') . '%') : array());
        echo '<div class="card"><p>お客様を選びます。1回ごとの記録票は、記録の画面から印刷します。</p><form class="bar"><input type="hidden" name="p" value="report"><input type="search" name="q" value="' . h($q) . '" placeholder="名前・ふりがな" aria-label="さがす"><button class="btn gray sm">さがす</button></form>' . jk_table(array('お客様', '最後の記録', '最後に渡した報告', ''), array_map(function ($x) { $l = jk_recs("t.client_id = ? AND v.status = '' AND v.void_on = ''", array((int)$x['id']), 1); $r = jk_one('SELECT MAX(sent_on) d FROM reports WHERE client_id = ?', array((int)$x['id'])); return array('<b>' . h($x['name']) . '</b>', $l ? h($l[0]['done_on'] . ' ' . jk_rec_label($l[0]['kind'])) : '—', h((string)($r['d'] ?? '')) ?: '—', jk_a('報告書を作る', 'report', array('client' => $x['id']), 'btn sm')); }, $a), 'お客様はまだありません。', true) . '</div>'; jk_foot(); return;
    }
    $cid = (int)$c['id']; [$f, $to] = jk_report_range($cid); $q = array('client' => $cid, 'from' => $f, 'to' => $to); $m = jk_report_data($cid, $f, $to); $r = $m['report']; $cm = (string)($r['comment'] ?? ''); $df = (string)($r['draft'] ?? ''); $sent = (string)($r['sent_on'] ?? ''); $src = jk_src();
    if (jk_post()) {
        $t = jk_post_s('comment', 4000);
        if (isset($_POST['drop'])) { jk_report_save($cid, $f, $to, array('draft' => '', 'draft_by' => '')); jk_flash('下書きを捨てました。'); }
        elseif (isset($_POST['sent'])) { $x = jk_post_s('sent_on'); $d = jk_date($x); if ($x !== '' && ($d === '' || $d > jk_today() || $d < $f)) $err = '渡した日「' . mb_substr($x, 0, 30) . '」は、報告の期間の始まりから今日までの日付で入れてください。'; else { jk_report_save($cid, $f, $to, array('sent_on' => $d)); jk_flash($d !== '' ? '渡した日を保存しました。' : '渡した日を消しました。'); } }
        else { $err = jk_guard(array('まとめ' => $t), isset($_POST['open_ok'])); if ($err === '') { jk_report_save($cid, $f, $to, array('comment' => $t) + (isset($_POST['adopt']) ? array('draft' => '', 'draft_by' => '') : array())); jk_flash(isset($_POST['adopt']) ? '下書きを確かめて、報告書のまとめにしました。' : 'まとめを保存しました。'); } elseif (isset($_POST['adopt'])) $df = $t; else $cm = $t; }
        if ($err === '') { jk_go(jk_u('report', $q)); return; }
    } elseif ($src && is_string($src['comment'] ?? null)) $cm = mb_substr($src['comment'], 0, 4000);
    jk_begin('報告書　' . $c['name'], 'report', jk_a('報告書を印刷する', 'print', array('f' => 'report') + $q, 'btn sm'), $err); $ok = '<label class="c"><input type="checkbox" name="open_ok" value="1"> <span>「問題ありません」「検査は不要です」などの、約束になる言葉を読み直した</span></label>';
    echo jk_kept($src) . '<form class="bar noprint"><input type="hidden" name="p" value="report"><input type="hidden" name="client" value="' . $cid . '"><label class="mut">期間 <input type="text" name="from" value="' . h($f) . '" style="width:140px" aria-label="期間の始まり"></label><span>〜</span><input type="text" name="to" value="' . h($to) . '" style="width:140px" aria-label="期間の終わり"><button class="btn sm">見る</button></form>';
    $n = array(); foreach ($m['n'] as $k => $x) $n[] = jk_rec_label($k) . ' ' . $x . '回'; echo jk_card('この期間の中身', '<p>' . h(implode('　', $n)) . '</p>' . jk_table(array('浄化槽', 'この期間の記録', '残っている指摘', '次の期限'), array_map(fn($x) => array(jk_tlink($x['t'] + array('cname' => $c['name'])), implode('<br>', array_map(fn($v) => h($v['done_on'] . ' ' . jk_rec_label($v['kind'])), $x['recs'])) ?: '<span class="mut">なし</span>', count(array_filter($x['finds'], fn($y) => !in_array($y['state'], array('done', 'no'), true))) . ' 件', implode('<br>', array_map(fn($k) => h(jk_due_names()[$k] . ' ' . jk_due_text($x['dues'][$k])), array_keys($x['dues'])))), $m['tanks']), '浄化槽はまだありません。', true));
    if ($df !== '') echo jk_card('AI の下書き', '<div class="note">' . h($r['draft_by'] ?? '') . ' の下書きです。確かめて直し、押すまで報告書に入りません。</div><form method="post">' . jk_csrf() . '<textarea name="comment" aria-label="AI の下書き" style="min-height:120px">' . h($df) . '</textarea>' . $ok . '<p class="bar" style="margin-top:8px"><button class="btn sm" name="adopt" value="1">確かめて報告書に入れる</button><button class="btn gray sm" name="drop" value="1">捨てる</button></p></form>');
    echo jk_card('まとめと渡した日', '<form method="post">' . jk_csrf() . '<label class="f" for="cm">お客様へのまとめ（報告書のはじめに載ります）</label><textarea id="cm" name="comment" style="min-height:110px">' . h($cm) . '</textarea>' . $ok . '<p style="margin-top:8px"><button class="btn sm" name="save" value="1">保存する</button></p></form><form method="post" class="bar">' . jk_csrf() . '<label class="mut">渡した日 <input type="text" name="sent_on" value="' . h($sent) . '" placeholder="' . h(jk_today()) . '" style="width:140px"></label><button class="btn gray sm" name="sent" value="1">渡した日を保存</button></form><p class="mut">この報告書は、期間のまとめです。規則で渡すことになっている1回ごとの記録は、記録票で渡し、その日を記録に入れてください。</p>'); jk_foot();
}
