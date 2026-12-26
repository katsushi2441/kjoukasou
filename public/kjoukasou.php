<?php
/**
 * Kurage 浄化槽管理台帳（kjoukasou）
 *
 * 浄化槽の管理会社が、お客様の浄化槽を1基ずつ台帳にし、保守点検・清掃・法定検査（7条検査・11条検査）の期限、記録と結果、指摘と直し、記録の交付、
 * 届出の期限、お客様あての報告書を1つにまとめる。
 * 点検の期間は、環境省関係浄化槽法施行規則 第6条の表から出す。表に無い方式は決めつけず「未確認」にする。法定検査の代わりにはならない。
 *
 *   ?p=           ホーム（きょう）   ?p=tanks 浄化槽の一覧   ?p=tank&id=   ?p=plan&m=2027-01 月の予定   ?p=due 期限   ?p=recs 記録
 *   ?p=rec_edit&tank=&k=mainte|clean|i7|i11|extra ／ &id=   ?p=finds ／ find_edit   ?p=report&client=   ?p=stats   ?p=permits   ?p=clients ／ client ／ client_end
 *
 * 入る人は1人ずつ登録する（事務・点検の担当）。
 *
 * 置くもの: kjoukasou.php / kjoukasou_lib.php / kjoukasou_core.php / kjoukasou_rec.php / kjoukasou_seido.php / kjoukasou_print.php / kjoukasou-mascot.png / kjoukasou_config.php
 * データ : kjoukasou_data/（SQLite と写真・PDF。初回に .htaccess で外から読めないようにする）
 * 必要  : PHP 8.1 以上・PDO SQLite・mbstring・GD
 *
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);
date_default_timezone_set('Asia/Tokyo');
define('JK_HOME', PHP_SAPI === 'cli' && !getenv('JK_WEB_TEST') ? __DIR__ : dirname((string)($_SERVER['SCRIPT_FILENAME'] ?? __FILE__)));
require __DIR__ . '/kjoukasou_seido.php';
require __DIR__ . '/kjoukasou_lib.php';
require __DIR__ . '/kjoukasou_core.php';
require __DIR__ . '/kjoukasou_rec.php';
require __DIR__ . '/kjoukasou_print.php';
if (is_file(JK_HOME . '/kjoukasou_config.php')) require JK_HOME . '/kjoukasou_config.php';
function jk_def(string $k, $v): void { if (!defined($k)) define($k, $v); }
jk_def('JK_ORG_NAME', '株式会社サンプル浄化槽');     // 画面と記録・報告書に出す会社の名前
jk_def('JK_ORG_TEL', '');                            // 記録・報告書に出す電話番号
jk_def('JK_ORG_NOTE', '');                           // 記録・報告書に出す登録や許可の番号（書いたとおりに出す）
jk_def('JK_SETUP_PASS', '');                         // 最初の1人を登録するときだけ使う合言葉（空のままでは登録できない）
jk_def('JK_DATA_DIR', JK_HOME . '/kjoukasou_data');
jk_def('JK_DEMO', false);                            // デモ（訪問者ごとに別のデータを作り、2日で消す）
jk_def('JK_API_TOKEN', '');                          // AI（MCP）の窓口の合言葉（空なら窓口は閉じている）
jk_def('JK_FILE_MAX_MB', 10);
jk_def('JK_BRAND_COLOR', '#17688f');
const JK_NAME = 'Kurage 浄化槽管理台帳';
const JK_EDIT_DAYS = 7;                              // 点検の担当が、自分の記録を直せる日数（それより前は事務が直す）
const JK_PASS_MIN = 10;                              // 合言葉の最低の文字数

/* ================= 入口 ================= */
/** 点検の担当が開ける画面。ここに無い画面は、サーバー側で断る。 */
function jk_tech_pages(): array { return array('', 'tanks', 'tank', 'plan', 'recs', 'rec_edit', 'finds', 'find_edit', 'file', 'file_add', 'print', 'rules', 'role', 'password', 'logout'); }
if (PHP_SAPI !== 'cli' || getenv('JK_WEB_TEST')) {
    if (($_GET['api'] ?? '') === 'mcp') { jk_api_mcp(); exit; }
    jk_session_start();
    $p = jk_get_s('p'); $id = jk_get_i('id');
    if ($p === 'login' || !jk_in()) { jk_page_login(); exit; }
    if (jk_post() && !$_POST && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { jk_404('送った写真が大きすぎて、受け取れませんでした。枚数を減らして、もう一度送ってください（記録は保存されていません）', 413); exit; }
    if (jk_post() && !jk_csrf_ok()) {   // 別の画面で入り直したあとに、開いたままの画面から送られた。書いた内容は捨てずに、欄へ戻す
        $k = jk_keep_pack(); if ($k !== '') { $b = jk_back((string)($_SERVER['QUERY_STRING'] ?? '')); jk_keep_set($b, $k); jk_go(jk_self() . '?' . $b); exit; }
        jk_404('画面が古くなっています。前の画面を開き直して、もう一度送ってください', 400); exit;
    }
    $pages = array('' => 'home') + array_combine($x = array('clients', 'client', 'client_edit', 'client_end', 'export', 'tanks', 'tank', 'tank_edit', 'plan', 'due', 'recs', 'rec_edit', 'finds', 'find_edit', 'permits', 'permit_edit', 'stats', 'report', 'users', 'user_edit', 'password', 'import', 'csv', 'print', 'file', 'file_edit', 'file_add', 'settings', 'rules', 'role', 'logout'), $x);
    if (!isset($pages[$p]) || ($p === 'role' && !JK_DEMO) || (JK_DEMO && in_array($p, array('user_edit', 'password', 'logout'), true))) jk_404();
    elseif (!jk_office() && !in_array($p, jk_tech_pages(), true)) jk_404('この画面は、事務の人だけが開けます', 403);
    else ('jk_page_' . $pages[$p])($id);
    exit;
}

/* ----- 入る・出る ----- */
function jk_page_role(): void { if (jk_post()) $_SESSION['jk_demo_role'] = ($_POST['role'] ?? '') === 'tech' ? 'tech' : 'office'; jk_go(jk_u()); }
function jk_page_logout(): void { if (jk_post()) { $_SESSION = array(); session_regenerate_id(true); } jk_go(jk_u()); }

/** ログイン。使う人がまだ1人もいないときだけ、設定の合言葉で最初の事務の人を登録する。入力の途中で切れたときは、書いた内容を持ったまま入り直せる。 */
function jk_page_login(): void
{
    if (JK_DEMO) { jk_go(jk_u()); return; }
    $err = ''; $first = jk_count('SELECT COUNT(*) FROM users') === 0; $login = jk_post_s('login', 40); $name = jk_post_s('name', 60); $pass = is_string($_POST['pass'] ?? null) ? $_POST['pass'] : ''; $keep = ''; $back = '';
    if (jk_post() && !isset($_POST['enter'])) {
        http_response_code(401); $keep = jk_keep_pack(); $back = jk_back((string)($_SERVER['QUERY_STRING'] ?? ''));
        $err = $keep !== '' ? '入り直しが必要です。書いた内容は、この画面が預かっています。入ると、元の画面に戻して見せます（写真は選び直してください）。' : '入り直しが必要です。送った内容は保存されていません（使う人の停止・合言葉の変更・時間切れのときに出ます）。';
    } elseif (jk_post()) {
        $keep = is_string($_POST['keep'] ?? null) && strlen($_POST['keep']) < 400000 && jk_same_origin() ? $_POST['keep'] : ''; $back = jk_back(is_string($_POST['back'] ?? null) ? $_POST['back'] : '');
        $in = function (array $u) use ($keep, $back): void { jk_enter($u); if ($keep !== '') jk_keep_set($back, $keep); };
        if (!jk_gate('login_fail.json', $first ? '' : $login)) { http_response_code(429); $err = '間違いが続いたため、しばらく止めています。10分ほどたってから入ってください。'; }
        elseif ($first) {
            if (JK_SETUP_PASS === '') $err = '最初の登録の合言葉（JK_SETUP_PASS）が設定されていません。kjoukasou_config.php に書いてください。';
            elseif (!hash_equals((string)JK_SETUP_PASS, is_string($_POST['setup'] ?? null) ? $_POST['setup'] : '')) { $err = '最初の登録の合言葉が違います。'; usleep(400000); }
            elseif (!preg_match('/^[A-Za-z0-9._@-]{2,40}$/', $login) || $name === '') $err = '入るときの名前（半角の英数字 2文字以上）と、表示する名前を入れてください。';
            elseif (($e = jk_pass_check($pass, $login)) !== '') $err = $e;
            else {
                jk_exec("INSERT INTO users (login, name, role, hash, stamp, created_at, updated_at) SELECT ?, ?, 'office', ?, ?, ?, ? WHERE NOT EXISTS (SELECT 1 FROM users)", array($login, $name, password_hash($pass, PASSWORD_DEFAULT), jk_new_stamp(), jk_now(), jk_now())); $u = jk_one('SELECT * FROM users WHERE login = ?', array($login));
                if ($u && password_verify($pass, $u['hash'])) { jk_gate('login_fail.json', '', true); $in($u); jk_flash('最初の人を登録しました。JK_SETUP_PASS は、もう使いません。設定ファイルから消してかまいません。'); jk_go(jk_u()); return; } $err = 'もう登録されています。入り直してください。';
            }
        } else {
            $u = jk_one('SELECT * FROM users WHERE login = ? COLLATE NOCASE', array($login)); $ok = password_verify($pass, $u['hash'] ?? '$2y$10$abcdefghijklmnopqrstuuW5p4y0G5C1xqGq9N0S7b0m2QkL5xj6K') && $u;   // 名前が無いときも同じだけ計算する
            if ($ok && (int)$u['active'] === 1) {
                jk_gate('login_fail.json', $login, true); if (password_needs_rehash($u['hash'], PASSWORD_DEFAULT)) { $u['hash'] = password_hash($pass, PASSWORD_DEFAULT); jk_exec('UPDATE users SET hash = ? WHERE id = ?', array($u['hash'], (int)$u['id'])); }
                jk_exec('UPDATE users SET last_at = ? WHERE id = ?', array(jk_now(), (int)$u['id'])); $in($u); jk_go($keep !== '' && $back !== '' ? jk_self() . '?' . $back : jk_u()); return;
            }
            $err = '名前か合言葉が違うか、いまは使えない人です。'; usleep(400000);
        }
    }
    jk_head(($first ? '最初の登録' : 'ログイン') . '｜' . JK_NAME); jk_top('login');
    echo '<div class="card" style="max-width:460px;margin:30px auto"><h1>' . ($first ? '最初の人を登録する' : 'ログイン') . '</h1>' . jk_msgs('', $err) . '<form method="post" action="' . h(jk_u('login')) . '">' . ($keep !== '' ? '<input type="hidden" name="keep" value="' . h($keep) . '"><input type="hidden" name="back" value="' . h($back) . '">' : '') . ($first ? '<p class="mut">まだ誰も登録されていません。設定ファイルの JK_SETUP_PASS を入れて、事務の人を1人登録します。</p><label class="f" for="setup">最初の登録の合言葉（JK_SETUP_PASS）</label><input type="password" id="setup" name="setup" autocomplete="off"><label class="f" for="name">表示する名前</label><input type="text" id="name" name="name" value="' . h($name) . '">' : '')
       . '<label class="f" for="login">入るときの名前</label><input type="text" id="login" name="login" value="' . h($login) . '" autocomplete="username" autocapitalize="none"><label class="f" for="pass">合言葉' . ($first ? '（' . JK_PASS_MIN . '文字以上）' : '') . '</label><input type="password" id="pass" name="pass" autocomplete="' . ($first ? 'new' : 'current') . '-password"><p style="margin-top:12px"><button class="btn" name="enter" value="1">' . ($first ? '登録して入る' : '入る') . '</button></p></form></div>'; jk_foot();
}

/* ----- 使う人 ----- */
function jk_page_users(): void
{
    jk_begin('使う人', 'x', JK_DEMO ? '' : jk_a('人を足す', 'user_edit', array(), 'btn sm'));
    echo '<div class="card">' . jk_table(array('名前', '入るときの名前', '役割', 'いま', '最後に入った時', ''), array_map(fn($u) => array('<b>' . h($u['name']) . '</b>' . ($u['qual'] !== '' ? '<br><span class="mut">' . h($u['qual']) . '</span>' : ''), h($u['login']), h(jk_roles()[$u['role']]), (int)$u['active'] ? jk_tag('ok', '使える') : jk_tag('gray', '停止'), h(substr($u['last_at'], 0, 16)) ?: '—', JK_DEMO ? '' : jk_a('直す・停止する', 'user_edit', array('id' => $u['id']))), jk_all("SELECT * FROM users ORDER BY active DESC, CASE role WHEN 'office' THEN 0 ELSE 1 END, id")), 'まだいません。', true)
       . '<p class="mut">停止した人、合言葉や役割を変えた人は、開いたままの画面でも次の操作から入り直しになります。</p><p class="mut">事務は全部の画面、点検の担当は浄化槽・月の予定・記録・指摘を開けます。お客様の一覧・報告書・集計・CSV・設定は、事務だけです。</p></div>'; jk_foot();
}
function jk_page_user_edit(int $id): void
{
    $u = $id ? jk_get('users', $id) : array('login' => '', 'name' => '', 'role' => 'tech', 'active' => 1, 'qual' => ''); if (!$u) { jk_404('人が見つかりません'); return; } $err = '';
    if (jk_post()) {
        $n = array('login' => jk_post_s('login', 40), 'name' => jk_post_s('name', 60), 'role' => jk_post_s('role') === 'office' ? 'office' : 'tech', 'qual' => jk_post_s('qual', 120), 'active' => isset($_POST['active']) ? 1 : 0); $pass = is_string($_POST['pass'] ?? null) ? $_POST['pass'] : '';
        if (!preg_match('/^[A-Za-z0-9._@-]{2,40}$/', $n['login'])) $err = '入るときの名前は、半角の英数字と . _ @ - で、2〜40文字にしてください。'; elseif ($n['name'] === '') $err = '表示する名前を入れてください。';
        elseif (jk_one('SELECT id FROM users WHERE login = ? COLLATE NOCASE AND id <> ?', array($n['login'], $id))) $err = '同じ「入るときの名前」の人がいます。';
        elseif (!$id && $pass === '') $err = '最初の合言葉を入れてください。'; elseif ($pass !== '' && ($e = jk_pass_check($pass, $n['login'])) !== '') $err = $e;
        elseif ($id && $u['role'] === 'office' && (int)$u['active'] && ($n['role'] !== 'office' || !$n['active']) && !jk_other_office($id)) $err = '入れる事務の人が、ほかにいません。先に別の事務の人を足してください。';
        if ($err === '') {
            if ($pass !== '') $n['hash'] = password_hash($pass, PASSWORD_DEFAULT); if (!$id || $pass !== '' || $n['role'] !== $u['role'] || $n['active'] !== (int)$u['active']) $n['stamp'] = jk_new_stamp();
            if ($id) jk_update('users', $id, $n); else $id = jk_insert('users', $n); if ($id === (int)jk_me()['id'] && isset($n['stamp']) && $n['active']) $_SESSION['jk_in']['fp'] = jk_fp(jk_get('users', $id));
            jk_flash('保存しました。' . (isset($n['stamp']) ? '前の画面が開いたままでも、入り直しになります。' : '')); jk_go(jk_u('users')); return;
        }
        $u = $n + $u;
    }
    jk_begin($id ? '使う人を直す' : '使う人を足す', 'x', '', $err);
    echo '<div class="card"><form method="post">' . jk_csrf() . '<div class="fg"><div class="w2"><label class="f" for="name">表示する名前（記録に出ます）</label><input type="text" id="name" name="name" value="' . h($u['name']) . '"></div><div class="w2"><label class="f" for="login">入るときの名前（半角の英数字）</label><input type="text" id="login" name="login" value="' . h($u['login']) . '" autocomplete="off" autocapitalize="none"></div><div class="w2"><label class="f" for="role">役割</label><select id="role" name="role">';
    foreach (jk_roles() as $k => $l) echo '<option value="' . $k . '"' . ($u['role'] === $k ? ' selected' : '') . '>' . h($l) . '</option>';
    echo '</select></div><div class="w2"><label class="f" for="qual">浄化槽管理士の免状の番号など（記録に、このとおり出ます）</label><input type="text" id="qual" name="qual" value="' . h($u['qual']) . '" placeholder="浄化槽管理士 第000号"></div><div class="w2"><label class="f" for="pass">' . ($id ? '新しい合言葉（変えるときだけ）' : '最初の合言葉') . '</label><input type="password" id="pass" name="pass" autocomplete="new-password"><p class="mut" style="margin:2px 0 0">' . JK_PASS_MIN . '文字以上。本人は、あとから「自分の合言葉」で変えられます</p></div><div class="w1"><label class="c"><input type="checkbox" name="active" value="1"' . ((int)$u['active'] ? ' checked' : '') . '> <span>使える（印を外すと停止。開いたままの画面も止まります）</span></label></div></div><p style="margin-top:14px"><button class="btn" name="save" value="1">保存する</button></p></form><p class="mut">記録に名前が残るので、人は消せません。辞めた人は停止にします。</p></div>'; jk_foot();
}
function jk_page_password(): void
{
    $err = ''; $u = jk_me(); $g = fn(string $k) => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    if (jk_post()) {
        if (!jk_gate('login_fail.json', $u['login'])) { http_response_code(429); $err = '間違いが続いたため、しばらく止めています。10分ほどたってからやり直してください。'; }
        elseif (!password_verify($g('old'), $u['hash'])) { $err = 'いまの合言葉が違います。'; usleep(400000); }
        else {
            jk_gate('login_fail.json', $u['login'], true); $err = $g('new') !== $g('new2') ? '新しい合言葉の2つの欄が違います。' : jk_pass_check($g('new'), $u['login']);
            if ($err === '') { jk_update('users', (int)$u['id'], array('hash' => password_hash($g('new'), PASSWORD_DEFAULT), 'stamp' => jk_new_stamp())); jk_enter(jk_get('users', (int)$u['id'])); jk_flash('合言葉を変えました。ほかの端末で開いている画面は、入り直しになります。'); jk_go(jk_u()); return; }
        }
    }
    jk_begin('自分の合言葉を変える', 'x', '', $err); echo '<div class="card" style="max-width:460px"><form method="post">' . jk_csrf();
    foreach (array('old' => 'いまの合言葉', 'new' => '新しい合言葉（' . JK_PASS_MIN . '文字以上）', 'new2' => '新しい合言葉（もう一度）') as $k => $l) echo '<label class="f" for="' . $k . '">' . $l . '</label><input type="password" id="' . $k . '" name="' . $k . '" autocomplete="' . ($k === 'old' ? 'current' : 'new') . '-password">'; echo '<p style="margin-top:12px"><button class="btn">変える</button></p></form></div>'; jk_foot();
}

/* ----- 表の共通 ----- */
function jk_tlink(array $t, string $id = 'id'): string { return '<a href="' . h(jk_u('tank', array('id' => $t[$id]))) . '"><b>' . h($t['no']) . '</b></a> ' . h($t['cname']) . '<br><span class="mut">' . h($t['sname'] . ($t['city'] !== '' ? '・' . $t['city'] : '')) . '</span>'; }
function jk_state_tag(array $t): string { return $t['state'] === 'rest' ? ' ' . jk_tag('gray', '休止中') : ($t['state'] === 'end' ? ' ' . jk_tag('gray', '廃止') : ''); }
/** 期限の短い札（一覧用）。 */
function jk_due_chip(array $d): string { if ($d['st'] === 'na') return '<span class="mut">' . h($d['why']) . '</span>'; if ($d['st'] === 'unknown') return jk_tag('unknown', '未確認'); $n = jk_days(jk_today(), $d['date']); return '<span class="nw">' . h($d['date']) . '</span><br>' . jk_tag($d['st'], $n < 0 ? -$n . '日過ぎた' : 'あと' . $n . '日'); }
function jk_tank_table(array $ts): string
{
    return jk_table(array('浄化槽', '方式', '保守点検', '清掃', '7条検査', '11条検査'), array_map(function ($t) { $d = jk_dues($t); return array(jk_tlink($t) . jk_state_tag($t), '<span class="mut">' . h(jk_kind_text($t)) . '</span>', '<span class="dl">保守点検 </span>' . jk_due_chip($d['mainte']), '<span class="dl">清掃 </span>' . jk_due_chip($d['clean']), '<span class="dl">7条検査 </span>' . jk_due_chip($d['i7']), '<span class="dl">11条検査 </span>' . jk_due_chip($d['i11'])); }, $ts), '浄化槽はまだありません。', true);
}
/** いま送られた内容か、預かっていた書きかけ。どちらも無ければ null。 */
function jk_src(): ?array { return jk_post() ? $_POST : jk_keep_take(); }
function jk_kept(?array $src): string { return $src !== null && !jk_post() ? '<div class="note" id="kept">' . JK_KEEP_NOTE . '</div>' : ''; }
/** 欄に出す値。送られた（預かった）内容があれば、打ったとおりに重ねる。 */
function jk_shown(array $sp, ?array $src, array $v): array { return $src !== null ? jk_raw($sp, $src) + $v : $v; }
function jk_li(string $p, array $q, string $t, string $by = ''): string { return '<li><a href="' . h(jk_u($p, $q)) . '">' . h($t) . '</a>' . ($by !== '' ? ' <span class="mut">' . h($by) . '</span>' : '') . '</li>'; }
function jk_list(string $h, array $l, int $max = 15): string { return $l ? jk_card($h, '<ul>' . implode('', array_slice($l, 0, $max)) . '</ul>' . (count($l) > $max ? '<p class="mut">ほか ' . (count($l) - $max) . ' 件</p>' : '')) : ''; }

/* ----- ホーム ----- */
function jk_page_home(): void
{
    $of = jk_office(); $c = array(); foreach (jk_due_names() as $k => $_) { $c[$k] = array('over' => 0, 'near' => 0, 'unknown' => 0, 'ok' => 0); } $rows = jk_due_rows(); foreach ($rows as $r) $c[$r['k']][$r['d']['st']]++; $ym = substr(jk_today(), 0, 7);
    jk_begin($of ? 'ホーム' : 'きょう　' . jk_today(), '', jk_a('今月の予定', 'plan', array('m' => $ym), 'btn sm') . ($of ? jk_a('浄化槽を CSV で入れる', 'import') : '')); echo '<div class="grid4">';
    foreach (jk_due_names() as $k => $l) echo '<a class="stat" href="' . h($of ? jk_u('due', array('k' => $k)) : jk_u('plan', array('m' => $ym))) . '"><b' . ($c[$k]['over'] ? ' class="ng"' : '') . '>' . $c[$k]['over'] . '</b><span>' . h($l) . 'の期限を過ぎた</span><br><span>近い ' . $c[$k]['near'] . '・未確認 ' . $c[$k]['unknown'] . '</span></a>'; echo '</div>';
    if (!jk_tanks()) echo '<div class="info">' . ($of ? 'はじめに、お客様 → 浄化槽の順に入れます。いまの一覧は CSV でまとめて入れられ、最後の点検・清掃・検査の日も一緒に取り込めます。' : '事務の人に、浄化槽を入れてもらってください。') . '</div>';
    $go = array_values(array_filter($rows, fn($r) => $r['o'] < 2 && in_array($r['k'], array('mainte', 'clean'), true))); if ($go) echo jk_card('先に回る所（保守点検・清掃）', jk_due_table(array_slice($go, 0, 12)) . (count($go) > 12 ? '<p class="mut">ほか ' . (count($go) - 12) . ' 件</p>' : ''));
    $fs = array_values(array_filter(jk_finds(), fn($f) => $f['cend'] === '')); $hi = array_values(array_filter($fs, fn($f) => $f['level'] === 'hi')); if ($hi) echo jk_card('急ぐ指摘', jk_find_table($hi, true)); if (!$of) { $ok = array_values(array_filter($fs, fn($f) => $f['state'] === 'ok')); if ($ok) echo jk_card('直すと決まった指摘', jk_find_table($ok, true)); jk_foot(); return; }
    $l = array(); foreach (jk_recs("v.status = 'draft'") as $r) $l[] = jk_li('rec_edit', array('id' => $r['id']), $r['done_on'] . ' ' . jk_rec_label($r['kind']) . '：' . jk_tname($r), $r['draft_by']); foreach (jk_finds(0, false, 0, true) as $r) $l[] = jk_li('find_edit', array('id' => $r['id']), $r['found_on'] . ' 指摘：' . jk_tname($r), $r['draft_by']);
    foreach (jk_all("SELECT r.*, c.name cname FROM reports r JOIN clients c ON c.id = r.client_id WHERE r.draft <> '' ORDER BY r.id DESC") as $r) $l[] = jk_li('report', array('client' => $r['client_id'], 'from' => $r['d_from'], 'to' => $r['d_to']), '報告書のまとめ：' . $r['cname'] . '（' . $r['d_from'] . '〜' . $r['d_to'] . '）', $r['draft_by']); echo jk_list('AI の下書き（まだ記録になっていません）', $l);
    $t = jk_today(); $l = array(); foreach (jk_ungiven() as $r) $l[] = jk_li('rec_edit', array('id' => $r['id']), $r['done_on'] . ' ' . jk_rec_label($r['kind']) . '：' . jk_tname($r)); echo jk_list('お客様に渡していない記録', $l);
    $l = array(); foreach (jk_tanks() as $x) if ($x['cend'] === '') foreach (jk_notices_open($x) as $n) $l[] = jk_li('tank', array('id' => $x['id']), $n['l'] . '（' . $n['by'] . ' まで' . ($n['by'] < $t ? '・過ぎています' : '') . '）：' . jk_tname($x), $n['law']); echo jk_list('届出・報告（お客様が出すもの）', $l);
    $l = array(); foreach ($fs as $f) { $n = jk_tname($f); $q = array('id' => $f['id']); if ($f['state'] === 'plan') $l[] = jk_li('find_edit', $q, 'お客様にまだ伝えていません：' . $n); elseif ($f['state'] === 'told' && ($d = jk_days($f['told_on'], $t)) >= jk_soon('reply')) $l[] = jk_li('find_edit', $q, '返事を ' . $d . '日 待っています：' . $n); elseif ($f['state'] === 'ok' && $f['plan_on'] !== '' && $f['plan_on'] < $t) $l[] = jk_li('find_edit', $q, '直す予定の日（' . $f['plan_on'] . '）を過ぎています：' . $n); }
    foreach (jk_recs("v.kind IN ('i7', 'i11') AND v.result = 'wait' AND v.status = '' AND v.void_on = '' AND c.end_on = ''") as $r) if (jk_days($r['done_on'], $t) >= 30) $l[] = jk_li('rec_edit', array('id' => $r['id']), jk_rec_label($r['kind']) . 'の結果がまだ入っていません（' . $r['done_on'] . '）：' . jk_tname($r));
    foreach (jk_all('SELECT * FROM permits') as $p) if ($p['d_to'] !== '' && ($s = jk_st($p['d_to'], jk_soon('contract'))) !== 'ok') $l[] = jk_li('permit_edit', array('id' => $p['id']), jk_permit_kinds()[$p['kind']] . 'の有効期間 ' . $p['d_to'] . ($s === 'over' ? '（過ぎています）' : '') . '：' . $p['office']);
    foreach (jk_all("SELECT * FROM clients WHERE contract_to <> '' AND end_on = ''") as $x) if (jk_st($x['contract_to'], jk_soon('contract')) !== 'ok') $l[] = jk_li('client', array('id' => $x['id']), '契約の終わり ' . $x['contract_to'] . ($x['contract_to'] < $t ? '（過ぎています）' : '') . '：' . $x['name']);
    echo jk_list('確かめること', $l); jk_foot();
}

/* ----- 期限・月の予定 ----- */
function jk_due_table(array $rs): string
{
    return jk_table(array('浄化槽', '仕事', '期限', ''), array_map(fn($r) => array(jk_tlink($r['t']) . jk_state_tag($r['t']), '<b>' . h(jk_due_names()[$r['k']]) . '</b>', jk_due_cell($r['d']), jk_office() || in_array($r['k'], array('mainte', 'clean'), true) ? jk_a('記録を入れる', 'rec_edit', array('tank' => $r['t']['id'], 'k' => $r['k'])) : ''), $rs), 'いま出すものはありません。', true);
}
function jk_page_due(): void
{
    $k = jk_get_s('k'); if (!isset(jk_due_names()[$k])) $k = ''; $r = jk_due_rows($k); jk_begin('期限', 'due', jk_a('CSV に書き出す', 'csv', array('t' => 'due'))); echo '<div class="card"><p class="bar">' . jk_a('全部', 'due', array(), $k === '' ? 'btn sm' : 'btn ghost sm'); foreach (jk_due_names() as $x => $l) echo jk_a($l, 'due', array('k' => $x), $k === $x ? 'btn sm' : 'btn ghost sm');
    echo '</p><p class="mut">日付は、前の記録と条文の表から計算した目安です。保守点検は、会社で決めた間隔と、表の期間と、「次に見る日」のいちばん早い日です。</p>' . jk_due_table(array_slice($r, 0, 400)) . (count($r) > 400 ? '<p class="mut">400 件までを出しています。全部は CSV で書き出せます。</p>' : '') . '</div>'; jk_foot();
}
function jk_page_plan(): void
{
    $m = jk_ym(jk_get_s('m')) ?: substr(jk_today(), 0, 7); $go = fn(int $n) => substr(jk_add_months($m . '-01', $n), 0, 7); $p = jk_plan($m); $city = jk_get_s('city'); $n = array_fill_keys(array_keys(jk_due_names()), 0); foreach ($p as $l) foreach ($l as $x) foreach ($x['w'] as $k => $_) $n[$k]++;
    jk_begin('月の予定　' . $m, 'plan', jk_a('前の月', 'plan', array('m' => $go(-1))) . jk_a('次の月', 'plan', array('m' => $go(1))) . jk_a('印刷する', 'print', array('f' => 'plan', 'm' => $m, 'city' => $city)));
    echo '<div class="card"><p>' . h(implode('　', array_map(fn($k) => jk_due_names()[$k] . ' ' . $n[$k] . '件', array_keys($n)))) . '</p><p class="bar">' . jk_a('全部の市町村', 'plan', array('m' => $m), $city === '' ? 'btn sm' : 'btn ghost sm'); foreach ($p as $c => $l) echo jk_a($c . '（' . count($l) . '）', 'plan', array('m' => $m, 'city' => $c), $city === $c ? 'btn sm' : 'btn ghost sm'); echo '</p><p class="mut">今月の画面には、期限を過ぎたものと、記録が無くて期限を出せないものも入ります。先の月は、保守点検の間隔をくり返して数えた見込みです。</p></div>';
    foreach ($p as $c => $l) if ($city === '' || $city === $c) echo jk_card($c, jk_table(array('浄化槽', '入り方・目印', '仕事', ''), array_map(fn($x) => array(jk_tlink($x['t']), h($x['t']['way']) ?: '—', implode('<br>', array_map(fn($k) => '<b>' . h(jk_due_names()[$k]) . '</b> ' . ($x['w'][$k]['days'] ? h(count($x['w'][$k]['days']) > 3 ? $x['w'][$k]['days'][0] . ' から ' . count($x['w'][$k]['days']) . '回' : implode('・', $x['w'][$k]['days'])) . ($x['w'][$k]['d']['st'] === 'over' ? ' ' . jk_tag('over', '過ぎた') : '') : jk_tag('unknown', '記録・方式が未確認')), array_keys($x['w']))), jk_a('開く', 'tank', array('id' => $x['t']['id']))), $l), '', true)); if (!$p) echo '<div class="card"><p class="mut">この月に期限が来る仕事はありません。</p></div>'; jk_foot();
}

/* ----- お客様・契約の終わり ----- */
function jk_page_clients(): void
{
    $q = jk_get_s('q'); jk_begin('お客様', 'clients', jk_a('お客様を足す', 'client_edit', array(), 'btn sm')); $a = jk_all("SELECT * FROM clients" . ($q !== '' ? " WHERE name LIKE ? ESCAPE '\\' OR kana LIKE ? ESCAPE '\\'" : '') . " ORDER BY CASE WHEN end_on = '' THEN 0 ELSE 1 END, kana, name", $q !== '' ? array_fill(0, 2, '%' . addcslashes($q, '%_\\') . '%') : array());
    echo '<div class="card"><form class="bar"><input type="hidden" name="p" value="clients"><input type="search" name="q" value="' . h($q) . '" placeholder="名前・ふりがな" aria-label="さがす"><button class="btn gray sm">さがす</button></form>' . jk_table(array('お客様', '浄化槽', '記録の渡し方', '契約の終わり'), array_map(fn($c) => array('<a href="' . h(jk_u('client', array('id' => $c['id']))) . '"><b>' . h($c['name']) . '</b></a><br><span class="mut">' . h(jk_client_kinds()[$c['kind']] ?? '') . '</span>', jk_count('SELECT COUNT(*) FROM tanks WHERE client_id = ?', array((int)$c['id'])) . ' 基', jk_el_tag($c), $c['end_on'] !== '' ? jk_tag('gray', $c['end_on'] . ' に終わった') : jk_u_na($c['contract_to'])), array_slice($a, 0, 500)), 'お客様はまだありません。', true) . (count($a) > 500 ? '<p class="mut">500 件までを出しています。</p>' : '') . '</div>'; jk_foot();
}
function jk_el_tag(array $c): string { return $c['el_ok_on'] !== '' && ($c['el_no_on'] === '' || $c['el_no_on'] > jk_today()) ? jk_tag('ok', '電子でよい') . ' <span class="mut nw">' . h($c['el_ok_on']) . '</span>' : '紙' . ($c['el_no_on'] !== '' ? '<br><span class="mut">' . h($c['el_no_on']) . ' に電子をやめる申し出</span>' : ''); }
function jk_page_client(int $id): void
{
    $c = jk_get('clients', $id); if (!$c) { jk_404('お客様が見つかりません'); return; } jk_begin($c['name'], 'clients', ($c['end_on'] === '' ? jk_a('浄化槽を足す', 'tank_edit', array('client' => $id), 'btn sm') . jk_a('報告書', 'report', array('client' => $id)) . jk_a('直す', 'client_edit', array('id' => $id)) : '') . jk_a('契約の終わり・書き出し', 'client_end', array('id' => $id)));
    echo '<div class="card">' . ($c['end_on'] !== '' ? '<div class="note">' . h($c['end_on']) . ' に受け持ちを終えました。</div>' : '') . '<dl class="meta"><dt>種類</dt><dd>' . jk_u_na(jk_client_kinds()[$c['kind']] ?? '') . '</dd><dt>窓口</dt><dd>' . jk_u_na($c['person']) . '</dd><dt>連絡先</dt><dd>' . jk_u_na(implode('　', array_filter(array($c['tel'], $c['email'], $c['address']), 'strlen'))) . '</dd><dt>契約の中身</dt><dd>' . ($c['contract'] !== '' ? nl2br(h($c['contract'])) : jk_u_na('')) . '</dd><dt>契約の期間</dt><dd>' . jk_u_na($c['contract_from']) . ' 〜 ' . jk_u_na($c['contract_to']) . '</dd><dt>記録の渡し方</dt><dd>' . jk_el_tag($c) . ($c['el_how'] !== '' ? '<br><span class="mut">' . h($c['el_how']) . '</span>' : '') . '</dd><dt>社内のメモ</dt><dd>' . (nl2br(h($c['note'])) ?: '—') . '</dd></dl></div>' . jk_card('浄化槽', jk_tank_table(jk_tanks($id)));
    $r = jk_all("SELECT * FROM reports WHERE client_id = ? AND (comment <> '' OR sent_on <> '') ORDER BY d_from DESC LIMIT 20", array($id)); if ($r) echo jk_card('報告書', jk_table(array('期間', '渡した日', ''), array_map(fn($x) => array(h($x['d_from'] . ' 〜 ' . $x['d_to']), jk_u_na($x['sent_on']), jk_a('開く', 'report', array('client' => $id, 'from' => $x['d_from'], 'to' => $x['d_to']))), $r), '', true)); jk_foot();
}
function jk_page_client_edit(int $id): void
{
    $v = $id ? jk_get('clients', $id) : array(); if ($v === null) { jk_404('お客様が見つかりません'); return; } $err = ''; $sp = jk_spec('client'); $src = jk_src();
    if (jk_post() && isset($_POST['del']) && $id) { if (jk_one('SELECT id FROM tanks WHERE client_id = ?', array($id))) $err = '浄化槽の登録があるお客様は、ここでは消せません。契約が終わったときは「契約の終わり・書き出し」から消します。'; else { jk_exec('DELETE FROM reports WHERE client_id = ?', array($id)); jk_exec('DELETE FROM clients WHERE id = ?', array($id)); jk_flash('お客様を消しました。'); jk_go(jk_u('clients')); return; } }
    elseif (jk_post()) {
        [$n, $err] = jk_read($sp, $_POST); if ($err === '' && $n['contract_from'] !== '' && $n['contract_to'] !== '' && $n['contract_to'] < $n['contract_from']) $err = '契約の終わりが、始まりより前になっています。'; if ($err === '' && $n['el_ok_on'] !== '' && $n['el_how'] === '') $err = '電子で渡す承諾には、お客様に示した方法とファイルの形式を書いてください（施行規則 第5条第6項）。'; if ($err === '' && ($n['el_ok_on'] > jk_today() || $n['el_no_on'] > jk_today())) $err = '承諾・申し出の日が、今日より先になっています。'; if ($err === '' && $n['el_no_on'] !== '' && ($n['el_ok_on'] === '' || $n['el_no_on'] < $n['el_ok_on'])) $err = '電子をやめる申し出の日が、承諾の日より前か、承諾の日が空です。';
        if ($err === '') { if ($id) jk_update('clients', $id, $n); else $id = jk_insert('clients', $n); jk_flash('保存しました。'); jk_go(jk_u('client', array('id' => $id))); return; }
    }
    jk_edit_form($id ? 'お客様を直す' : 'お客様を足す', $sp, jk_shown($sp, isset($_POST['del']) ? null : $src, $v), $err, $id ? 'このお客様を消す' : '', 'clients', '', '', jk_kept($src));
}
/** 契約の終わり：受け持ちを終える → そのお客様の分だけを書き出す → そのお客様の分だけを消す。 */
function jk_page_client_end(int $id): void
{
    $c = jk_get('clients', $id); if (!$c) { jk_404('お客様が見つかりません'); return; } $err = ''; [$kn, $kd] = jk_client_keep($id);
    if (jk_post()) {
        if (isset($_POST['end'])) { $d = jk_date(jk_post_s('end_on')); if ($d === '' || $d > jk_today()) $err = '受け持ちを終えた日を、今日までの日付で入れてください。'; else { jk_update('clients', $id, array('end_on' => $d)); jk_log($id, '受け持ちを終えた（' . $d . '）'); jk_flash('受け持ちを終えました。期限の一覧と月の予定から外れます。'); } }
        elseif (isset($_POST['undo'])) { jk_update('clients', $id, array('end_on' => '')); jk_log($id, '受け持ちに戻した'); jk_flash('受け持ちに戻しました。'); }
        elseif (isset($_POST['erase'])) {
            if ($c['end_on'] === '') $err = '先に、受け持ちを終えてください。'; elseif (jk_post_s('name') !== $c['name']) $err = 'お客様の名前が、登録と同じではありません。何も消していません。'; elseif (!isset($_POST['sure'])) $err = '書き出したことの印がありません。何も消していません。'; elseif ($kn && !isset($_POST['kept'])) $err = '保存しておく期間の中の記録が ' . $kn . ' 件あります。写しをほかに保存した印がないので、何も消していません。';
            else { jk_erase_client($id); jk_flash('「' . $c['name'] . '」の記録と写真を消しました。ほかのお客様の記録は変わっていません。サーバーの控え（バックアップ）に残っている分は、別に消してください。'); jk_go(jk_u('clients')); return; }
        }
        if ($err === '') { jk_go(jk_u('client_end', array('id' => $id))); return; }
    }
    jk_begin('契約の終わり・書き出し　' . $c['name'], 'clients', jk_a('お客様へ戻る', 'client', array('id' => $id)), $err); $l = ''; foreach (jk_client_size($id) as $k => $n) $l .= '<dt>' . h($k) . '</dt><dd>' . $n . '</dd>';
    echo '<div class="card"><h2>1. 受け持ちを終える</h2>' . ($c['end_on'] !== '' ? '<p>' . jk_tag('gray', $c['end_on'] . ' に終わった') . '</p><form method="post">' . jk_csrf() . '<button class="btn gray sm" name="undo" value="1">受け持ちに戻す</button></form>' : '<p class="mut">終えると、期限の一覧と月の予定から外れます。記録は残ります。</p><form method="post" class="bar">' . jk_csrf() . '<label class="mut">終えた日 <input type="text" name="end_on" value="' . h(jk_post_s('end_on') ?: jk_today()) . '" style="width:150px"></label><button class="btn sm" name="end" value="1">受け持ちを終える</button></form>') . '</div>';
    $b = ''; foreach (jk_csv_names() as $t => $n) if (!in_array($t, array('template', 'due'), true)) $b .= jk_a($n, 'csv', array('t' => $t, 'client' => $id));
    echo '<div class="card"><h2>2. このお客様の分だけを書き出す</h2><dl class="meta">' . $l . '</dl><p class="bar" style="margin-top:10px">' . jk_a('まとめて ZIP にする（CSV・写真・書類）', 'export', array('id' => $id), 'btn sm') . '</p><p class="bar">' . $b . '</p><p class="mut">社内のメモは入りません。</p></div>';
    echo '<div class="card"><h2>3. このお客様の分だけを消す</h2><p>保守点検・清掃の記録の写しは、契約が終わったあとも3年間保存します（施行規則 第5条第9項）。清掃業者の帳簿は、閉鎖後5年間です（同 第14条第3項）。</p>' . ($kn ? '<div class="note">保存しておく期間の中の記録が ' . $kn . ' 件あります（いちばん遅いもので ' . h($kd) . ' まで）。</div>' : '') . ($c['end_on'] === '' ? '<p class="mut">先に、受け持ちを終えてください。</p>' : '<form method="post" onsubmit="return confirm(\'このお客様の記録と写真を全部消します。元に戻せません。\')">' . jk_csrf() . '<label class="f" for="nm">確かめのため、お客様の名前を入れてください：' . h($c['name']) . '</label><input type="text" id="nm" name="name" autocomplete="off" style="max-width:420px"><br><label class="c"><input type="checkbox" name="sure" value="1"> <span>2 で書き出した（または、書き出さなくてよいことを確かめた）</span></label>' . ($kn ? '<br><label class="c"><input type="checkbox" name="kept" value="1"> <span>保存しておく期間の中の記録は、書き出した写しをこの台帳の外に保存した</span></label>' : '') . '<p style="margin-top:8px"><button class="btn gray" name="erase" value="1">このお客様の分だけを消す</button></p></form>') . '</div>';
    $lg = jk_all('SELECT * FROM logs WHERE client_id = ? ORDER BY id DESC LIMIT 20', array($id)); if ($lg) echo jk_card('このお客様の操作の記録', jk_table(array('時', '人', 'したこと'), array_map(fn($x) => array(h(substr($x['at'], 0, 16)), h($x['who']), h($x['act'])), $lg), '', true)); jk_foot();
}
function jk_page_export(int $id): void
{
    $c = jk_get('clients', $id); if (!$c) { jk_404('お客様が見つかりません'); return; } $f = jk_client_zip($id); jk_log($id, '記録を ZIP で書き出した');
    header('Content-Type: application/zip'); header('X-Robots-Tag: noindex'); header('Cache-Control: private, no-store'); header('Content-Length: ' . filesize($f)); header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode('浄化槽管理台帳_' . $c['name'] . '_' . date('Ymd') . '.zip')); readfile($f); @unlink($f);
}

/* ----- 浄化槽 ----- */
function jk_page_tanks(): void
{
    $q = jk_get_s('q'); $of = jk_office(); jk_begin('浄化槽', 'tanks', $of ? jk_a('CSV で入れる', 'import') . jk_a('CSV に書き出す', 'csv', array('t' => 'tanks')) : ''); $n = mb_strtolower(mb_convert_kana($q, 'as', 'UTF-8')); $a = array_values(array_filter(jk_tanks(), fn($t) => $q === '' || mb_strpos(mb_strtolower(mb_convert_kana($t['no'] . ' ' . $t['cname'] . ' ' . $t['sname'] . ' ' . $t['city'] . ' ' . $t['address'], 'as', 'UTF-8')), $n) !== false)); $on = fn($t) => $t['state'] !== 'end' && $t['cend'] === ''; $live = array_values(array_filter($a, $on)); $end = array_values(array_filter($a, fn($t) => !$on($t)));
    echo '<div class="card"><form class="bar"><input type="hidden" name="p" value="tanks"><input type="search" name="q" value="' . h($q) . '" placeholder="管理番号・お客様・市町村・所在地" aria-label="さがす"><button class="btn gray sm">さがす</button></form>' . jk_tank_table(array_slice($live, 0, 200)) . (count($live) > 200 ? '<p class="mut">200 基までを出しています。言葉でしぼってください。</p>' : '') . ($of ? '<p class="mut">浄化槽は、お客様の画面の「浄化槽を足す」から足します。</p>' : '') . '</div>' . ($end ? '<details class="box"><summary>廃止した・受け持ちが終わった浄化槽（' . count($end) . '）</summary>' . jk_tank_table(array_slice($end, 0, 200)) . '</details>' : ''); jk_foot();
}
function jk_page_tank(int $id): void
{
    $t = jk_tank($id); if (!$t) { jk_404('浄化槽が見つかりません'); return; } $of = jk_office(); $on = $t['state'] !== 'end' && $t['cend'] === ''; $q = array('tank' => $id); $b = '';
    if ($on) foreach ($of ? array_keys(jk_rec_kinds()) : array('mainte', 'clean', 'extra') as $k) $b .= jk_a(jk_rec_label($k) . ($k === 'extra' ? 'の対応を入れる' : 'を入れる'), 'rec_edit', $q + array('k' => $k), $k === 'mainte' ? 'btn sm' : 'btn ghost sm'); jk_begin(jk_tname($t), 'tanks', $b);
    $d = jk_dues($t); [$tb, $why, $use, $long] = jk_interval($t); $ev = jk_every(); echo '<div class="grid4">'; foreach (jk_due_names() as $k => $l) echo '<div class="stat"><span><b style="font-size:14px;display:inline">' . h($l) . '</b></span><br>' . jk_due_cell($d[$k]) . '</div>'; echo '</div>';
    foreach (jk_notices_open($t) as $n) echo '<div class="note">' . h($n['l'] . '：' . $n['on'] . ' から30日以内（' . $n['by'] . ' まで）。お客様が' . ($t['pref'] !== '' ? ' ' . $t['pref'] . ' へ' : '、都道府県か保健所設置市へ') . '出します（' . $n['law'] . '）。出したら、日付を「直す」から入れます。') . '</div>';
    if ($t['state'] === 'rest') echo '<div class="note">' . h($t['rest_on'] . ' から休止しています（届出 ' . $t['rest_filed_on'] . '）。使い始めたら、30日以内に再開の届出が要ります。') . '</div>'; if ((int)$t['persons'] >= JK_MANAGER_N && $t['manager'] === '') echo '<div class="note">処理対象人員が ' . JK_MANAGER_N . ' 人以上なので、技術管理者を置きます（法 第10条第2項）。まだ入っていません。</div>'; if ($long) echo '<div class="note">会社で決めた間隔（' . h($ev[$t['every']][0]) . '）が、条文の表の期間（' . h($ev[$tb][0]) . '）より長くなっています。期限は表の期間で出しています。</div>';
    foreach (array('mainte', 'clean') as $k) { [$s, $x] = jk_permit_for($k, $t); if ($of && $on && in_array($s, array('none', 'over'), true)) echo '<div class="note">' . h($x . '。自社でするなら、' . jk_permit_kinds()[$k] . 'の区域と期間を確かめてください。ほかの会社がするなら、そのままでかまいません。') . '</div>'; }
    echo '<div class="grid2"><div class="card"><h2>設置場所</h2><dl class="meta"><dt>お客様</dt><dd>' . ($of ? '<a href="' . h(jk_u('client', array('id' => $t['client_id']))) . '">' . h($t['cname']) . '</a>' : h($t['cname'])) . '</dd><dt>所在地</dt><dd>' . jk_u_na(trim($t['city'] . ' ' . $t['address'])) . '</dd><dt>現地の連絡先</dt><dd>' . jk_u_na($t['tel']) . '</dd><dt>入り方・目印</dt><dd>' . jk_u_na($t['way']) . '</dd><dt>届出・報告の先</dt><dd>' . jk_u_na($t['pref']) . '</dd></dl></div><div class="card"><h2>浄化槽</h2><dl class="meta"><dt>種類</dt><dd>' . jk_u_na(jk_kinds()[$t['kind']] ?? '') . '</dd><dt>処理方式</dt><dd>' . jk_u_na(jk_methods()[$t['method']]['t'] ?? '') . '</dd><dt>処理対象人員</dt><dd>' . jk_u_na($t['persons'] !== '' ? $t['persons'] . ' 人' : '') . ($t['users_n'] !== '' ? '（いま使っている人 ' . h($t['users_n']) . ' 人）' : '') . '</dd>' . (isset(jk_extras()[$t['extra']]) ? '<dt>付いている設備</dt><dd>' . h(jk_extras()[$t['extra']]) . '</dd>' : '') . '<dt>処理性能</dt><dd>' . jk_u_na(isset(jk_bods()[$t['bod']]) ? 'BOD ' . jk_bods()[$t['bod']] : '') . '</dd><dt>製造者・型式</dt><dd>' . jk_u_na(trim($t['maker'] . ' ' . $t['model'])) . '</dd><dt>送風機・ポンプ</dt><dd>' . jk_u_na($t['gear']) . '</dd><dt>使用開始</dt><dd>' . jk_u_na($t['start_on']) . '</dd><dt>点検の期間</dt><dd>' . ($use !== '' ? '<b>' . h($ev[$use][0]) . '</b>' : jk_tag('unknown', '未確認')) . '<br><span class="mut">' . h($why) . '</span></dd>' . ($t['manager'] !== '' ? '<dt>技術管理者</dt><dd>' . h($t['manager']) . '</dd>' : '') . '</dl></div></div>' . ($t['note'] !== '' ? '<div class="note">社内のメモ：' . nl2br(h($t['note'])) . '</div>' : '');
    echo '<p class="bar">' . ($of && $on ? jk_a('台帳を直す', 'tank_edit', array('id' => $id)) : '') . jk_a('点検の用紙', 'print', array('f' => 'sheet', 'id' => $id)) . jk_a('履歴を印刷する', 'print', array('f' => 'tank', 'id' => $id)) . jk_a('指摘を足す', 'find_edit', $q) . '</p>'; $fs = jk_finds($id, false); echo jk_card('指摘と直し', jk_find_table($fs, false)); echo jk_card('点検・清掃・検査の記録', jk_rec_table(jk_recs('v.tank_id = ?', array($id)), false)) . jk_card('写真・書類', jk_files_block('tank', $id) . ($on ? jk_upload_form('tank', $id, '説明（例：設置の届出書・本体の位置）') : '')); jk_foot();
}
function jk_page_tank_edit(int $id): void
{
    $v = $id ? jk_tank($id) : array('state' => 'use'); $c = $v ? jk_get('clients', $id ? (int)$v['client_id'] : jk_get_i('client')) : null; if (!$c) { jk_404('浄化槽かお客様が見つかりません'); return; } $err = ''; $sp = jk_spec('tank'); $src = jk_src(); if (!$id && $c['kind'] === 'home') $v['sname'] = '自宅'; if (!$id) $v['address'] = $c['address'];
    if (jk_post() && isset($_POST['del']) && $id) { if (jk_one('SELECT id FROM recs WHERE tank_id = ?', array($id)) || jk_one('SELECT id FROM finds WHERE tank_id = ?', array($id))) $err = '記録のある浄化槽は消せません。使うのをやめたときは、状態を「使うのをやめた」にします。'; else { jk_delete_files('tank', $id); jk_exec('DELETE FROM tanks WHERE id = ?', array($id)); jk_flash('浄化槽を消しました。'); jk_go(jk_u('client', array('id' => $c['id']))); return; } }
    elseif (jk_post()) {
        [$n, $err] = jk_read($sp, $_POST); if ($err === '') $err = jk_check_tank($n, $id);
        if ($err === '') { $w = ''; if ($n['state'] === 'rest' && !($id && jk_one("SELECT id FROM recs WHERE tank_id = ? AND kind = 'clean' AND for_rest = 1 AND status = '' AND void_on = ''", array($id)))) $w = '休止に当たっての清掃の記録が、まだありません。休止の届出には、清掃の記録を添えます。'; if ($id) jk_update('tanks', $id, $n); else $id = jk_insert('tanks', $n + array('client_id' => (int)$c['id'])); jk_flash('保存しました。' . $w); jk_go(jk_u('tank', array('id' => $id))); return; }
    }
    jk_edit_form($id ? '浄化槽を直す' : '浄化槽を足す　' . $c['name'], $sp, jk_shown($sp, isset($_POST['del']) ? null : $src, $v), $err, $id ? 'この浄化槽を消す' : '', 'tanks', '分からない欄は空のままにします。「未確認」と出て、期限を推し量ることはしません。', '', jk_kept($src));
}

/* ----- 登録と許可 ----- */
function jk_page_permits(): void
{
    jk_begin('登録と許可', 'permits', jk_a('登録・許可を足す', 'permit_edit', array(), 'btn sm')); echo '<div class="card"><p class="mut">自社の、保守点検業の登録（都道府県や市の条例）・清掃業の許可・一般廃棄物の許可を、区域と有効期間で持ちます。登録の制度があるか、区域と範囲がどこまでかは、都道府県・市町村に確かめてください。</p>' . jk_table(array('種類', '出した役所・番号', '区域', '有効期間', ''), array_map(fn($p) => array('<b>' . h(jk_permit_kinds()[$p['kind']] ?? '') . '</b>', h($p['office']) . '<br><span class="mut">' . h($p['num']) . '</span>', h($p['area']), $p['d_to'] !== '' ? jk_due_cell(array('st' => jk_st($p['d_to'], jk_soon('contract')), 'date' => $p['d_to'], 'why' => '有効期間の終わり')) : jk_tag('unknown', '未確認'), jk_a('直す', 'permit_edit', array('id' => $p['id']))), jk_all("SELECT * FROM permits ORDER BY kind DESC, d_to")), 'まだありません。', true) . '</div>';
    $m = array(); foreach (jk_tanks(0, true) as $t) foreach (array('mainte', 'clean') as $k) { [$s, $w] = jk_permit_for($k, $t); if ($s === 'none' || $s === 'over') $m[$w] = ($m[$w] ?? 0) + 1; } if ($m) { ksort($m); echo jk_card('受け持っている浄化槽の市町村で、一覧に無い・期間が過ぎたもの', '<ul>' . implode('', array_map(fn($w, $n) => '<li>' . h($w) . '（浄化槽 ' . $n . ' 基）</li>', array_keys($m), $m)) . '</ul><p class="mut">清掃などをほかの会社がしている市町村も出ます。</p>'); } jk_foot();
}
function jk_page_permit_edit(int $id): void
{
    $v = $id ? jk_get('permits', $id) : array('kind' => jk_get_s('kind') ?: 'mainte'); if (!$v) { jk_404('登録・許可が見つかりません'); return; } $err = ''; $sp = jk_spec('permit'); $src = jk_src();
    if (jk_post() && isset($_POST['del']) && $id) { jk_exec('DELETE FROM permits WHERE id = ?', array($id)); jk_flash('消しました。'); jk_go(jk_u('permits')); return; }
    if (jk_post()) { [$n, $err] = jk_read($sp, $_POST); if ($err === '' && $n['d_from'] !== '' && $n['d_to'] !== '' && $n['d_to'] < $n['d_from']) $err = '有効期間の終わりが、始まりより前になっています。'; if ($err === '') { if ($id) jk_update('permits', $id, $n); else jk_insert('permits', $n); jk_flash('保存しました。'); jk_go(jk_u('permits')); return; } } jk_edit_form($id ? '登録・許可を直す' : '登録・許可を足す', $sp, jk_shown($sp, $src, $v), $err, $id ? 'この行を消す' : '', 'permits', '', '', jk_kept($src));
}

/* ----- 集計・決まり・設定・CSV ----- */
function jk_page_stats(): void
{
    $fy = jk_get_i('y') ?: jk_fy(jk_today()); $c = jk_get_i('client'); $s = jk_stats($fy, $c); $n = $s['tanks']; $q = $c ? array('client' => $c) : array(); jk_begin($fy . '年度の集計', 'stats', jk_a('前の年度', 'stats', array('y' => $fy - 1) + $q) . jk_a('次の年度', 'stats', array('y' => $fy + 1) + $q) . jk_a('清掃の帳簿', 'print', array('f' => 'book', 'y' => (int)substr(jk_today(), 0, 4)))); $pc = fn(int $x) => $x . ' ／ ' . $n . ' 基' . ($n ? '（' . round($x / $n * 100) . '%）' : '');
    echo '<div class="card"><p class="mut">' . $fy . '年4月〜' . ($fy + 1) . '年3月の記録です。割合は、いま使っている浄化槽（休止・廃止・受け持ちが終わったものを除く）のうち、その年度に1回以上の記録があるものの数です。</p><dl class="meta"><dt>保守点検の記録がある</dt><dd>' . $pc($s['have']['mainte']) . '　のべ ' . $s['n']['mainte'] . ' 回</dd><dt>清掃の記録がある</dt><dd>' . $pc($s['have']['clean']) . '　のべ ' . $s['n']['clean'] . ' 回</dd><dt>11条検査の記録がある</dt><dd>' . $pc($s['have']['i11']) . '</dd><dt>7条検査</dt><dd>' . $s['n']['i7'] . ' 件</dd><dt>臨時</dt><dd>' . $s['n']['extra'] . ' 回</dd><dt>お客様に渡した記録</dt><dd>' . $s['given'] . ' ／ ' . ($s['n']['mainte'] + $s['n']['clean']) . ' 件</dd><dt>見つかった指摘・済んだ指摘</dt><dd>' . $s['finds'] . ' 件・' . $s['fixed'] . ' 件</dd></dl></div>' . jk_card('11条検査の結果', jk_table(array('結果', '件数'), array_map(fn($k) => array(jk_tag(jk_results()[$k][1], jk_results()[$k][0]), (string)$s['res'][$k]), array_keys($s['res'])), '')); jk_foot();
}
function jk_page_rules(): void
{
    jk_begin('決まりと出どころ', 'x'); echo '<div class="card"><div class="note">' . h(jk_disclaimer()) . '</div>' . jk_table(array('決まり', '中身', '出どころ'), array_map(fn($r) => array('<b>' . h($r[0]) . '</b>', h($r[1]), '<span class="mut">' . h($r[2]) . '</span>'), jk_rule_rows()), '', true) . '</div>';
    $r = array(); $e = jk_every(); foreach (jk_methods() as $k => $m) { $x = array(); foreach ($m['g'] === 'A' ? array('20人以下' => array(20, ''), '21〜50人' => array(50, ''), '51人以上' => array(51, '')) : ($m['g'] === 'C' ? array('砂ろ過など' => array(1, 'suna'), 'スクリーンと流量調整' => array(1, 'screen'), 'どちらでもない' => array(1, 'none')) : (in_array($m['g'], array('D', 'E'), true) ? array('20人以下' => array(20, ''), '21〜300人' => array(300, ''), '301人以上' => array(301, '')) : array('' => array(1, '')))) as $l => [$n, $q]) $x[] = ($l !== '' ? $l . '：' : '') . ($e[jk_table_every($k, $n, $q)[0]][0] ?? '表に無い（確かめる）'); $r[] = array(h($m['k'] === 'gappei' ? '合併' : '単独'), '<b>' . h($m['t']) . '</b>', h(implode('　', $x))); }
    echo jk_card('処理方式ごとの保守点検の期間（施行規則 第6条の表）', jk_table(array('種類', '処理方式', '期間ごとに1回以上'), $r, '', true) . '<p class="mut">通常の使用状態での期間です。都道府県や市の条例・指導で、別の回数が示されていることがあります。</p>') . jk_card('この台帳では決められないこと（確かめる先）', jk_table(array('確かめること', '確かめる先'), array_map(fn($r) => array(h($r[0]), h($r[1])), jk_ask_rows()), '', true)) . jk_card('点検の項目と、もとにしたところ', jk_table(array('項目', '見ること', 'もとにしたところ'), array_map(fn($x) => array('<b>' . h($x['t']) . '</b>', h($x['ex']), '<span class="mut">' . h($x['b']) . '</span>'), array_values(jk_points())), '', true));
    $l = ''; foreach (jk_laws() as $x) $l .= '<li><a href="https://laws.e-gov.go.jp/law/' . h($x['id']) . '" rel="noopener">' . h($x['name']) . '</a>（' . h($x['num']) . '）<br><span class="mut">' . h($x['ver']) . '</span></li>'; $s = ''; foreach (jk_sources() as $x) $s .= '<li><a href="' . h($x[1]) . '" rel="noopener">' . h($x[0]) . '</a></li>'; echo jk_card('確かめた法令の版・公表物（' . JK_CHECKED_ON . '）', '<ul>' . $l . '</ul><ul>' . $s . '</ul>'); jk_foot();
}
function jk_page_settings(): void
{
    $err = ''; if (jk_post()) { $n = array(); foreach (jk_soon_spec() as $k => [$d, $lo, $hi, $l]) { $x = jk_int(jk_post_s($k)); if ($x === null || $x < $lo || $x > $hi) { $err = $l . 'は ' . $lo . '〜' . $hi . ' の整数で入れてください。'; break; } $n[$k] = $x; } if ($err === '') { foreach ($n as $k => $x) jk_set('soon_' . $k, (string)$x); jk_flash('保存しました。'); jk_go(jk_u('settings')); return; } }
    jk_begin('設定', 'x', '', $err); echo '<div class="card"><p class="mut">会社で決める値です（法令の値ではありません）。</p><form method="post">' . jk_csrf(); foreach (jk_soon_spec() as $k => [$d, $lo, $hi, $l]) echo '<label class="f" for="s_' . $k . '">' . h($l) . '（' . $lo . '〜' . $hi . '）</label><input type="text" id="s_' . $k . '" name="' . $k . '" value="' . h(jk_post() ? jk_post_s($k) : (string)jk_soon($k)) . '" inputmode="numeric" style="max-width:140px">';
    echo '<p style="margin-top:14px"><button class="btn">保存する</button></p></form></div>' . jk_card('会社の名前など', '<p>サーバーの kjoukasou_config.php で決めます：JK_ORG_NAME（会社の名前）・JK_ORG_TEL（電話）・JK_ORG_NOTE（記録に出す登録や許可の番号）・JK_API_TOKEN（AI の窓口）・JK_FILE_MAX_MB・JK_DATA_DIR・JK_BRAND_COLOR。使う人は「使う人」で足します。</p>'); $b = ''; foreach (jk_csv_names() as $t => $l) if ($t !== 'template') $b .= jk_a($l, 'csv', array('t' => $t)); echo jk_card('CSV', '<p class="mut">社内のメモは、どの CSV にも出しません。</p><p class="bar">' . $b . jk_a('浄化槽を CSV で入れる', 'import') . '</p>'); jk_foot();
}
function jk_page_csv(): void { $t = jk_get_s('t'); $c = jk_get_i('client'); $r = $c ? jk_get('clients', $c) : null; if (!isset(jk_csv_names()[$t]) || ($c && !$r)) { jk_404(); return; } $o = jk_csv_out(jk_csv_names()[$t] . ($r ? '_' . $r['name'] : '')); jk_csv_rows($t, function (array $x) use ($o) { jk_put($o, $x); }, $c); fclose($o); }
function jk_page_import(): void
{
    $err = ''; if (jk_post()) { $f = $_FILES['csv'] ?? array(); if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || $f['size'] > 5 * 1048576) $err = 'CSV ファイル（5MB まで）を選んでください。'; else { [$a, $u, $e, $sk] = jk_import((string)file_get_contents($f['tmp_name'])); if ($e) $err = "読めない行があるので、何も入れていません。\n" . implode("\n", $e); else { jk_flash('浄化槽を ' . $a . ' 基足し、' . $u . ' 基を直しました。' . ($sk ? '読まなかった列：' . mb_strimwidth(implode('・', $sk), 0, 120, '…') . '。' : '')); jk_go(jk_u('tanks')); return; } } }
    jk_begin('浄化槽を CSV で入れる', 'tanks', '', $err); echo '<div class="card"><p>見出しの行は、見本のとおりにしてください。お客様が無ければ作ります。同じ管理番号の浄化槽があれば、入っている欄だけを直します（空の欄は前の値を残します）。1行でも読めなければ、何も入れません。UTF-8 と Shift_JIS を読めます。</p><p>「最後の保守点検・清掃・11条検査の日」を入れると、その日から次の期限を計算します。</p><p>' . jk_a('見本の CSV', 'csv', array('t' => 'template')) . '</p><form method="post" enctype="multipart/form-data">' . jk_csrf() . '<input type="file" name="csv" accept=".csv,text/csv" aria-label="CSV"><p style="margin-top:12px"><button class="btn">読み込む</button></p></form></div>'; jk_foot();
}

/* ----- ファイル ----- */
function jk_page_file(int $id): void
{
    $f = jk_get('files', $id); $path = $f ? jk_dir() . '/files/' . basename((string)$f['path']) : ''; if (!$f || !is_file($path)) { jk_404('ファイルが見つかりません'); return; }
    header('Content-Type: ' . (in_array($f['mime'], array('image/jpeg', 'application/pdf'), true) ? $f['mime'] : 'application/octet-stream')); header('X-Content-Type-Options: nosniff'); header('X-Robots-Tag: noindex'); header('Cache-Control: private, no-store'); header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode($f['mime'] === 'application/pdf' ? 'document_' . $id . '.pdf' : 'photo_' . $id . '.jpg')); readfile($path);
}
function jk_owner_url(string $o, int $id): string { return jk_u(array('tank' => 'tank', 'rec' => 'rec_edit', 'find' => 'find_edit')[$o] ?? '', array('id' => $id)); }
function jk_page_file_edit(int $id): void { $f = jk_get('files', $id); if (!$f || !jk_post()) { jk_404(); return; } if (isset($_POST['del'])) { @unlink(jk_dir() . '/files/' . basename((string)$f['path'])); jk_exec('DELETE FROM files WHERE id = ?', array($id)); } else jk_update('files', $id, array('pub' => ($_POST['pub'] ?? '') === '1' ? 1 : 0)); jk_go(jk_owner_url($f['owner'], (int)$f['owner_id'])); }
function jk_page_file_add(int $id): void { $t = jk_get_s('o') === 'tank' ? jk_tank($id) : null; if (!jk_post() || !$t) { jk_404(); return; } $e = jk_save_files('tank', $id, (int)$t['client_id']); jk_flash($e !== '' ? $e : 'ファイルを置きました。'); jk_go(jk_owner_url('tank', $id)); }
function jk_upload_form(string $o, int $id, string $ph): string { return '<form method="post" enctype="multipart/form-data" action="' . h(jk_u('file_add', array('o' => $o, 'id' => $id))) . '">' . jk_csrf() . jk_photo_field($ph) . '<p style="margin-top:8px"><button class="btn sm">ファイルを足す</button></p></form>' . jk_shrink_js(); }

/* ================= デモの見本 ================= */
function jk_demo_seed(PDO $db): void { $f = JK_HOME . '/demo_seed/seed.php'; if (is_file($f)) { require $f; jk_demo_seed_run($db); } }
