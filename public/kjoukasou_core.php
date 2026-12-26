<?php
/**
 * Kurage 浄化槽管理台帳 — 決まり（入力欄・期限・記録の確かめ・指摘・届出・報告・集計・CSV・書き出しと消去・AI の窓口）。画面は持たない。
 * MIT License / (c) 株式会社エクスブリッジ
 */
declare(strict_types=1);

/* ================= 入力欄の決まり ================= */
/** k=列 l=見出し t=text|date|select|textarea|check|num|int o=選ぶ欄 ph=例 w=幅（1=全幅・2=半分・3=3分の1） req=必須 help=説明 g=見出し max=数の上限 */
function jk_spec(string $t): array
{
    $un = array('' => '（未確認）'); $f0 = fn(array $a): array => array_map(fn($x) => $x[0], $a); $mt = array(); foreach (jk_methods() as $k => $m) $mt[$k] = ($m['k'] === 'gappei' ? '合併：' : '単独：') . $m['t'];
    if ($t === 'client') return array(
        array('k' => 'name', 'l' => 'お客様（浄化槽管理者）の名前', 'req' => 1, 'ph' => '見本 花子 ／ 見本荘'), array('k' => 'kana', 'l' => 'ふりがな'),
        array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => $un + jk_client_kinds()), array('k' => 'person', 'l' => '窓口の人'), array('k' => 'tel', 'l' => '電話番号', 'w' => 3), array('k' => 'email', 'l' => 'メール', 'w' => 3), array('k' => 'address', 'l' => '住所（報告書のあて先）', 'w' => 3),
        array('k' => 'contract', 'l' => '契約の中身', 't' => 'textarea', 'w' => 1, 'g' => '契約', 'ph' => '例：保守点検（4月に1回）と清掃。11条検査の申し込みの手続きも任された'), array('k' => 'contract_from', 'l' => '契約の始まり', 't' => 'date'), array('k' => 'contract_to', 'l' => '契約の終わり', 't' => 'date'),
        array('k' => 'el_ok_on', 'l' => '記録を電子で渡すことの承諾を得た日', 't' => 'date', 'g' => '記録の渡し方', 'help' => '紙でなくメールなどで渡すには、方法とファイルの形式を示して、先に書面か電磁的方法で承諾を得ます（施行規則 第5条第6項）'), array('k' => 'el_how', 'l' => '示した方法とファイルの形式', 'ph' => 'メールに PDF を付けて送る'), array('k' => 'el_no_on', 'l' => '電子をやめてほしいと申し出のあった日', 't' => 'date', 'help' => '入れると、その日から紙に戻します（同条第7項）。もう一度承諾を得たら空にします'),
        array('k' => 'note', 'l' => '社内のメモ（報告書・CSV・AI には出ません）', 't' => 'textarea', 'w' => 1));
    if ($t === 'tank') return array(
        array('k' => 'no', 'l' => '管理番号', 'req' => 1, 'w' => 3, 'ph' => 'A-012'), array('k' => 'sname', 'l' => '設置場所の名前', 'req' => 1, 'w' => 3, 'ph' => '自宅 ／ 本館の裏'), array('k' => 'city', 'l' => '市町村', 'w' => 3, 'ph' => '見本市', 'help' => '清掃の許可の区域と、月の予定のまとめに使います'),
        array('k' => 'pref', 'l' => '届出・報告の先', 'ph' => '見本県 ○○保健所', 'help' => '都道府県。保健所を設置する市・特別区は、その市・区'), array('k' => 'address', 'l' => '設置場所の所在地'), array('k' => 'tel', 'l' => '現地の連絡先', 'help' => '点検の担当の画面にも出ます'), array('k' => 'way', 'l' => '入り方・目印', 'ph' => '勝手口の左。犬あり。車は前の道'),
        array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => $un + jk_kinds(), 'g' => '浄化槽'), array('k' => 'method', 'l' => '処理方式', 't' => 'select', 'o' => $un + $mt, 'help' => '設置の届出書・型式の認定・維持管理要領書で確かめます'), array('k' => 'persons', 'l' => '処理対象人員（人）', 't' => 'int', 'w' => 3), array('k' => 'bod', 'l' => '処理性能（BOD）', 't' => 'select', 'o' => $un + jk_bods(), 'w' => 3), array('k' => 'users_n', 'l' => 'いま使っている人数', 't' => 'int', 'w' => 3),
        array('k' => 'extra', 'l' => '付いている設備', 't' => 'select', 'o' => $un + jk_extras(), 'w' => 1, 'help' => '合併の回転板接触・接触ばっ気・散水ろ床方式だけ、これで点検の期間が分かれます'), array('k' => 'maker', 'l' => '製造者', 'w' => 3), array('k' => 'model', 'l' => '型式・名称', 'w' => 3), array('k' => 'gear', 'l' => '送風機・ポンプ', 'w' => 3, 'ph' => '送風機 60L・2019年交換'),
        array('k' => 'filed_on', 'l' => '設置の届出の日', 't' => 'date', 'w' => 3, 'g' => '日付と届出'), array('k' => 'start_on', 'l' => '使用開始の日', 't' => 'date', 'w' => 3, 'help' => '7条検査の期間は、この日から数えます'), array('k' => 'start_filed_on', 'l' => '使用開始を報告した日', 't' => 'date', 'w' => 3),
        array('k' => 'change_on', 'l' => '管理者が替わった日', 't' => 'date'), array('k' => 'change_filed_on', 'l' => 'その報告をした日', 't' => 'date'), array('k' => 'manager', 'l' => '技術管理者（501人以上）', 'w' => 1),
        array('k' => 'every', 'l' => '会社で決めた点検の間隔', 't' => 'select', 'o' => array('' => '（条文の表の期間で見る）') + $f0(jk_every()), 'g' => '保守点検・検査の間隔', 'help' => '表の期間より長くしても、期限は表のほうで出します（環境大臣が定める回数のときを除く）'), array('k' => 'every_why', 'l' => '間隔の根拠', 't' => 'select', 'o' => array('' => '（選ぶ）') + jk_every_why()),
        array('k' => 'chk7', 'l' => '7条検査', 't' => 'select', 'o' => array('' => '記録で見る', 'before' => '受け持つ前に済んでいることを確かめた')), array('k' => 'i11_next', 'l' => '11条検査の次の予定の日', 't' => 'date', 'help' => '指定検査機関から案内があったとき。空なら、前の検査から12月を目安にします'),
        array('k' => 'state', 'l' => 'いまの状態', 't' => 'select', 'o' => jk_tank_states(), 'g' => '休止・再開・廃止'), array('k' => 'rest_on', 'l' => '休止した日', 't' => 'date', 'w' => 3), array('k' => 'rest_filed_on', 'l' => '休止の届出をした日', 't' => 'date', 'w' => 3, 'help' => '清掃の記録を添えます'), array('k' => 'restart_on', 'l' => '再開した日', 't' => 'date', 'w' => 3), array('k' => 'restart_filed_on', 'l' => '再開の届出をした日', 't' => 'date', 'w' => 3), array('k' => 'end_on', 'l' => '使うのをやめた日', 't' => 'date', 'w' => 3), array('k' => 'end_filed_on', 'l' => '廃止の届出をした日', 't' => 'date', 'w' => 3),
        array('k' => 'note', 'l' => '社内のメモ（報告書・CSV・AI には出ません）', 't' => 'textarea', 'w' => 1));
    if ($t === 'find') return array(
        array('k' => 'found_on', 'l' => '見つけた日', 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'source', 'l' => 'どこから', 't' => 'select', 'o' => jk_find_from(), 'w' => 3), array('k' => 'level', 'l' => '急ぎ', 't' => 'select', 'o' => array('' => '通常', 'hi' => '急ぐ'), 'w' => 3), array('k' => 'what', 'l' => '指摘の中身（報告書に出ます）', 't' => 'textarea', 'w' => 1, 'req' => 1),
        array('k' => 'state', 'l' => '進み具合', 't' => 'select', 'o' => jk_find_states(), 'g' => 'お客様とのやりとり'), array('k' => 'told_on', 'l' => 'お客様に伝えた日', 't' => 'date'), array('k' => 'reply', 'l' => 'お客様の返事', 't' => 'textarea', 'w' => 1),
        array('k' => 'fix', 'l' => '直し方', 't' => 'select', 'o' => array('' => '（未定）') + jk_fix_kinds(), 'g' => '直し', 'help' => '構造や規模が変わる工事は、設置の届出が要るかを都道府県・市に確かめます（浄化槽法 第5条）'), array('k' => 'doer', 'l' => '直す人・会社'), array('k' => 'plan_on', 'l' => '予定の日', 't' => 'date'), array('k' => 'done_on', 'l' => '終わった日', 't' => 'date'), array('k' => 'result', 'l' => 'したこと・結果（報告書に出ます）', 't' => 'textarea', 'w' => 1),
        array('k' => 'open_ok', 'l' => '「問題ない」などの言葉を読み直した。このまま残す', 't' => 'check', 'w' => 1), array('k' => 'memo', 'l' => '社内のメモ', 't' => 'textarea', 'w' => 1));
    if ($t === 'permit') return array(
        array('k' => 'kind', 'l' => '種類', 't' => 'select', 'o' => jk_permit_kinds()), array('k' => 'office', 'l' => '出した役所', 'req' => 1, 'ph' => '見本県知事 ／ 見本市長'), array('k' => 'area', 'l' => '区域（市町村の名前を「・」で並べる）', 'req' => 1, 'ph' => '見本市・見本町', 'w' => 1, 'help' => '浄化槽の「市町村」と同じ書き方にします。県の全部なら、受け持っている市町村を並べます'), array('k' => 'num', 'l' => '番号'), array('k' => 'd_from', 'l' => '有効期間の始まり', 't' => 'date', 'w' => 3), array('k' => 'd_to', 'l' => '有効期間の終わり', 't' => 'date', 'w' => 3), array('k' => 'note', 'l' => '社内のメモ', 'w' => 3));
    return array();
}
/** 記録の欄（種類ごと）。 */
function jk_rec_spec(string $kind): array
{
    $insp = $kind === 'i7' || $kind === 'i11'; $me = array('mainte' => '点検した人', 'clean' => '清掃した人', 'extra' => '対応した人')[$kind] ?? '検査員（分かれば）';
    $a = array(array('k' => 'done_on', 'l' => $insp ? '検査を受けた日' : ($kind === 'clean' ? '清掃した日' : ($kind === 'mainte' ? '点検した日' : '対応した日')), 't' => 'date', 'req' => 1, 'w' => 3), array('k' => 'person', 'l' => $me, 'req' => !$insp, 'w' => 3), $insp ? array('k' => 'org', 'l' => '指定検査機関', 'req' => 1, 'w' => 3) : array('k' => 'org', 'l' => 'した会社（自社なら空）', 'w' => 3));
    if ($kind === 'mainte' || $kind === 'extra') $a[] = array('k' => 'qual', 'l' => '浄化槽管理士の免状の番号・登録など（記録に出ます）', 'w' => 1);
    if ($kind === 'clean') array_push($a, array('k' => 'permit_no', 'l' => '清掃業の許可の番号', 'w' => 3), array('k' => 'scope', 'l' => '引き出し', 't' => 'select', 'req' => 1, 'o' => array('' => '（選ぶ）') + jk_scopes(), 'w' => 3), array('k' => 'amount', 'l' => '引き出した量（m³）', 't' => 'num', 'max' => 9999, 'w' => 3), array('k' => 'water', 'l' => '張り水', 'ph' => '水道水で高水位まで', 'w' => 2), array('k' => 'dest', 'l' => '汚泥の搬入先', 'w' => 2), array('k' => 'for_rest', 'l' => '使用の休止に当たっての清掃', 't' => 'check', 'w' => 1, 'help' => '休止のときは、方式にかかわらず全量を引き出します（施行規則 第3条第6号）'));
    if ($insp) array_push($a, array('k' => 'result', 'l' => '結果', 't' => 'select', 'req' => 1, 'o' => array('' => '（選ぶ）') + array_map(fn($x) => $x[0], jk_results()), 'w' => 3), array('k' => 'result_on', 'l' => '結果書が届いた日', 't' => 'date', 'w' => 3), array('k' => 'points', 'l' => '結果書に書かれた指摘（書いてあるとおりに）', 't' => 'textarea', 'w' => 1));
    $g = $insp ? '結果書の水質の値' : '測った値'; foreach (jk_reads() as $k => [$l, $u, $max]) { $a[] = array('k' => 'r_' . $k, 'l' => $l . ($u !== '' ? '（' . $u . '）' : ''), 't' => 'num', 'max' => $max, 'w' => 3) + ($g !== '' && $kind !== 'clean' ? array('g' => $g) : array()); $g = ''; }
    if ($kind === 'mainte' || $kind === 'extra') array_push($a, array('k' => 'chem', 'l' => '消毒剤の残りと、足した量', 'w' => 1, 'ph' => '残り半分。錠剤を4個足した', 'g' => '見立てと次'), array('k' => 'judge', 'l' => '見立て', 't' => 'select', 'req' => 1, 'o' => array('' => '（選ぶ）') + array_map(fn($x) => $x[0], jk_judges())), array('k' => 'next_on', 'l' => '次に見る日（期限より早く見るとき）', 't' => 'date'), array('k' => 'why', 'l' => '見立ての理由', 'w' => 1));
    if (!$insp) array_push($a, array('k' => 'findings', 'l' => $kind === 'clean' ? 'したこと・気づいたこと（記録に出ます）' : 'ようすと、したこと（記録に出ます）', 't' => 'textarea', 'w' => 1, 'req' => $kind !== 'mainte'), array('k' => 'given_on', 'l' => '記録をお客様に渡した日', 't' => 'date', 'g' => '記録の交付', 'w' => 3), array('k' => 'given_how', 'l' => '渡し方', 't' => 'select', 'o' => array('' => '（まだ）') + jk_gives(), 'w' => 3), array('k' => 'explained', 'l' => '中身を説明した', 't' => 'check', 'w' => 3, 'help' => $kind === 'mainte' ? '保守点検の記録は、渡すときに説明します（施行規則 第5条第3項）' : ''));
    array_push($a, array('k' => 'open_ok', 'l' => '「問題ない」などの言葉を読み直した。このまま残す', 't' => 'check', 'w' => 1), array('k' => 'memo', 'l' => '社内のメモ（記録・報告書・AI には出ません）', 't' => 'textarea', 'w' => 1)); return $a;
}
/** 記録の表に要る列（種類ごとの欄を1つにまとめる）。 */
function jk_rec_cols(): array { $o = array(); foreach (array_keys(jk_rec_kinds()) as $k) foreach (jk_rec_spec($k) as $f) $o[$f['k']] = $f; return array_values($o); }
/** お客様に出る欄に、約束になってしまう言葉があるか。読み直した印（open_ok）があれば通す。 */
function jk_guard(array $texts, bool $ok): string
{
    if ($ok) return ''; foreach ($texts as $l => $s) { $w = jk_overclaim((string)$s); if ($w !== '') return $l . 'に、約束や「しなくてよい」と受け取られる言葉（' . $w . '）があります。見た範囲と測った値の書き方に直すか、読み直した印を付けてください。'; } return '';
}
/** 「近い」とみる日数など（会社で決める値。法令の値ではない）。戻り値 [初めの値, 下限, 上限, 見出し]。 */
function jk_soon_spec(): array { return array('mainte' => array(14, 1, 60, '保守点検の期限が「近い」とみる日数'), 'clean' => array(45, 1, 120, '清掃の期限が「近い」とみる日数'), 'insp' => array(60, 1, 180, '法定検査の期限が「近い」とみる日数'), 'give' => array(14, 1, 60, '記録を渡していないことを知らせるまでの日数'), 'reply' => array(14, 1, 90, 'お客様の返事を待つ日数'), 'contract' => array(60, 1, 180, '契約・登録・許可の終わりが「近い」とみる日数')); }
function jk_soon(string $what): int { [$d, $lo, $hi] = jk_soon_spec()[$what]; $r = jk_set('soon_' . $what); return $r !== '' && (int)$r >= $lo && (int)$r <= $hi ? (int)$r : $d; }

/* ================= 浄化槽 ================= */
const JK_TSQL = "SELECT t.*, c.name cname, c.kind ckind, c.end_on cend, c.el_ok_on, c.el_no_on FROM tanks t JOIN clients c ON c.id = t.client_id WHERE 1=1";
/** $live=true は、いま受け持っていて、廃止していないもの（休止中も入る）。 */
function jk_tanks(int $client = 0, bool $live = false): array { $a = jk_all(JK_TSQL . ($client ? ' AND t.client_id = ' . $client : '') . ($live ? " AND t.state <> 'end' AND c.end_on = ''" : '')); usort($a, fn($x, $y) => strnatcmp((string)$x['no'], (string)$y['no'])); return $a; }
function jk_tank(int $id): ?array { return $id ? jk_one(JK_TSQL . ' AND t.id = ?', array($id)) : null; }
function jk_tname(array $t): string { return $t['no'] . ' ' . $t['cname'] . '・' . $t['sname']; }
function jk_kind_text(array $t): string { return (array('gappei' => '合併', 'minashi' => '単独（みなし）')[$t['kind']] ?? '種類は未確認') . '・' . (jk_methods()[$t['method']]['t'] ?? '方式は未確認') . '・' . ($t['persons'] !== '' ? $t['persons'] . '人' : '人員は未確認'); }
function jk_check_tank(array $v, int $id = 0): string
{
    if (jk_one('SELECT id FROM tanks WHERE no = ? AND id <> ?', array($v['no'], $id))) return '同じ管理番号の浄化槽があります。';
    $m = jk_methods()[$v['method']] ?? null; if ($m && $v['kind'] !== '' && $m['k'] !== $v['kind']) return '種類と処理方式が合いません（' . (jk_kinds()[$v['kind']]) . ' に、' . $m['t'] . ' は選べません）。';
    if ($v['every'] !== '' && $v['every_why'] === '') return '会社で決めた点検の間隔には、根拠を選んでください。'; if ($v['every'] === '' && $v['every_why'] !== '') return '間隔の根拠だけが選ばれています。間隔も選んでください。';
    $t = jk_today(); foreach (array('filed_on' => '設置の届出の日', 'start_filed_on' => '使用開始を報告した日', 'change_on' => '管理者が替わった日', 'change_filed_on' => 'その報告をした日', 'rest_on' => '休止した日', 'rest_filed_on' => '休止の届出をした日', 'restart_on' => '再開した日', 'restart_filed_on' => '再開の届出をした日', 'end_on' => '使うのをやめた日', 'end_filed_on' => '廃止の届出をした日') as $k => $l) if (($v[$k] ?? '') > $t) return $l . 'が、今日より先になっています。';
    foreach (array(array('start_on', 'start_filed_on', '使用開始'), array('change_on', 'change_filed_on', '管理者の変更'), array('restart_on', 'restart_filed_on', '再開'), array('end_on', 'end_filed_on', '廃止')) as [$a, $b, $l]) if ($v[$b] !== '' && ($v[$a] === '' || $v[$b] < $v[$a])) return $l . 'の報告・届出の日が、' . $l . 'の日より前か、' . $l . 'の日が空です。';
    if ($v['state'] === 'rest') { if ($v['rest_on'] === '' || $v['rest_filed_on'] === '') return '「休止の届出をした」には、休止した日と、届出をした日が要ります。届け出ていないあいだは、点検・清掃・11条検査の決まりが続くので「使っている」のままにします。'; if ($v['restart_on'] !== '' && $v['restart_on'] >= $v['rest_on']) return '再開した日が入っています。状態を「使っている」にしてください。'; }
    if ($v['restart_on'] !== '' && ($v['rest_on'] === '' || $v['restart_on'] < $v['rest_on'])) return '再開した日が、休止した日より前か、休止した日が空です。';
    if ($v['state'] === 'end' && $v['end_on'] === '') return '「使うのをやめた」には、やめた日が要ります。'; if ($v['state'] !== 'end' && $v['end_on'] !== '') return '使うのをやめた日が入っています。状態を「使うのをやめた」にしてください。';
    return '';
}

/* ================= 期限 ================= */
function jk_st(string $date, int $soon): string { $d = jk_days(jk_today(), $date); return $d < 0 ? 'over' : ($d <= $soon ? 'near' : 'ok'); }
function jk_un(string $why): array { return array('st' => 'unknown', 'date' => '', 'why' => $why); }
function jk_na(string $why): array { return array('st' => 'na', 'date' => '', 'why' => $why); }
function jk_step(string $ymd, string $every): string { $e = jk_every()[$every] ?? null; return !$e ? '' : ($e[1] === 'w' ? jk_add_days($ymd, 7 * $e[2]) : jk_add_months($ymd, $e[2])); }
/** いちばん新しい記録。下書きと、取り消したものは数えない。 */
function jk_last(int $tank, array $kinds, int $not = 0): ?array { return jk_one("SELECT * FROM recs WHERE tank_id = ? AND status = '' AND void_on = '' AND kind IN ('" . implode("','", array_intersect(array_keys(jk_rec_kinds()), $kinds)) . "')" . ($not ? ' AND id <> ' . $not : '') . ' ORDER BY done_on DESC, id DESC LIMIT 1', array($tank)); }
/** この浄化槽の点検の間隔。戻り値 [表の期間, 表の理由, 使う期間（'' は決まらない）, 会社の間隔が表より長いか]。 */
function jk_interval(array $t): array
{
    [$tb, $why] = jk_table_every((string)$t['method'], (int)$t['persons'], (string)$t['extra']); $own = (string)$t['every']; $e = jk_every(); if (!isset($e[$own])) return array($tb, $why, $tb, false);
    if ($t['every_why'] === 'kokuji' || $tb === '') return array($tb, $why, $own, false); $long = $e[$own][3] > $e[$tb][3]; return array($tb, $why, $long ? $tb : $own, $long);
}
/** 使用開始の日だけから出した期限が、1年より前に過ぎているとき。受け持つ前の記録が手元に無いだけのことが多いので、過ぎたとは決めない。 */
function jk_old(string $date): bool { return $date < jk_add_months(jk_today(), -12); }
function jk_due_mainte(array $t): array
{
    [, $why, $use, $long] = jk_interval($t); $id = (int)$t['id']; $l = jk_last($id, array('mainte')); $base = $l['done_on'] ?? ''; $by = '前の点検 ' . $base;
    if ($t['restart_on'] !== '' && $t['restart_on'] > $base) return array('st' => jk_st($t['restart_on'], jk_soon('mainte')), 'date' => $t['restart_on'], 'why' => '再開に当たっての保守点検の記録がありません');
    if ($base === '') return $t['start_on'] !== '' && !jk_old($t['start_on']) ? array('st' => jk_st($t['start_on'], jk_soon('mainte')), 'date' => $t['start_on'], 'why' => '最初の保守点検は、使用開始の直前（施行規則 第5条第1項）。記録がありません') : jk_un('保守点検の記録がありません');
    $c = array(); if ($use !== '') $c[] = array(jk_step($base, $use), $by . 'から' . jk_every()[$use][0] . ($use === $t['every'] && !$long ? '（' . jk_every_why()[$t['every_why']] . '）' : '（' . $why . '）') . ($long ? '。会社で決めた間隔（' . jk_every()[$t['every']][0] . '）は、これより長い' : ''));
    foreach (jk_all("SELECT kind, done_on, next_on FROM recs WHERE tank_id = ? AND status = '' AND void_on = '' AND kind IN ('mainte', 'extra') AND next_on <> '' AND done_on >= ?", array($id, $base)) as $x) $c[] = array($x['next_on'], $x['done_on'] . ' の' . jk_rec_kinds()[$x['kind']][1] . 'で決めた「次に見る日」');
    if ($use === '' && !$c) return jk_un($why); sort($c); $d = array('st' => jk_st($c[0][0], jk_soon('mainte')), 'date' => $c[0][0], 'why' => $c[0][1] . ($use === '' ? '。期間は未確認：' . $why : '')); return $d;
}
function jk_due_clean(array $t): array
{
    [$m, $why] = jk_clean_months((string)$t['method']); $l = jk_last((int)$t['id'], array('clean')); $base = $l['done_on'] ?? ''; $by = '前の清掃 ' . $base;
    if ($t['restart_on'] > $base) { $base = $t['restart_on']; $by = '再開 ' . $base; } elseif ($base === '') { if ($t['start_on'] === '' || jk_old(jk_add_months($t['start_on'], $m))) return jk_un('清掃の記録がありません'); $base = $t['start_on']; $by = '使用開始 ' . $base; }
    $d = jk_add_months($base, $m); return array('st' => jk_st($d, jk_soon('clean')), 'date' => $d, 'why' => $by . 'から' . $m . '月。' . $why);
}
/** 7条検査を受ける期間 [始まり, 終わり]。使用開始後三月を経過した日（3月たった日の次の日）から五月間。 */
function jk_i7_window(string $start): array { return array(jk_add_days(jk_add_months($start, JK_I7_FROM_M), 1), jk_add_months($start, JK_I7_FROM_M + JK_I7_LEN_M)); }
function jk_due_i7(array $t): array
{
    $l = jk_last((int)$t['id'], array('i7')); if ($l) return jk_na('受けた ' . $l['done_on']); if ($t['chk7'] === 'before') return jk_na('受け持つ前に済み'); if ($t['start_on'] === '') return jk_un('使用開始の日が未確認です');
    [$a, $b] = jk_i7_window($t['start_on']); $n = jk_today(); $w = '受ける期間 ' . $a . ' 〜 ' . $b . '（使用開始後3月を経過した日から5月間）'; if ($n > jk_add_months($b, 12)) return jk_un('記録がありません。受けたかをお客様か指定検査機関に確かめます。' . $w);
    return array('st' => $n > $b ? 'over' : ($n >= $a ? 'near' : 'ok'), 'date' => $b, 'why' => $w);
}
function jk_due_i11(array $t): array
{
    $l = jk_last((int)$t['id'], array('i11', 'i7')); $base = $l['done_on'] ?? ''; if ($t['i11_next'] > $base) return array('st' => jk_st($t['i11_next'], jk_soon('insp')), 'date' => $t['i11_next'], 'why' => '指定検査機関の案内の日');
    if ($t['restart_on'] > $base) { $base = $t['restart_on']; $by = '再開 ' . $base; } elseif ($base !== '') $by = '前の検査 ' . $base; elseif ($t['start_on'] !== '' && !jk_old(jk_add_months(jk_i7_window($t['start_on'])[1], 12))) { $base = jk_i7_window($t['start_on'])[1]; $by = '7条検査の期間の終わり ' . $base; } else return jk_un('検査の記録がありません。最後に受けた日を、お客様か指定検査機関に確かめます');
    $d = jk_add_months($base, 12); return array('st' => jk_st($d, jk_soon('insp')), 'date' => $d, 'why' => $by . 'から12月。毎年1回（法 第11条第1項）の目安で、時期は指定検査機関の案内に合わせます');
}
/** 4つの期限。廃止・契約の終わりは対象外、休止の届出をしたものは保守点検・清掃・11条検査が不要。 */
function jk_dues(array $t): array
{
    $all = fn(string $w) => array('mainte' => jk_na($w), 'clean' => jk_na($w), 'i7' => jk_na($w), 'i11' => jk_na($w)); if (($t['cend'] ?? '') !== '') return $all('受け持ちが終わった'); if ($t['state'] === 'end') return $all('使うのをやめた'); $i7 = jk_due_i7($t);
    if ($t['state'] === 'rest') return array('mainte' => jk_na('休止の届出'), 'clean' => jk_na('休止の届出'), 'i7' => $i7, 'i11' => jk_na('休止の届出')); return array('mainte' => jk_due_mainte($t), 'clean' => jk_due_clean($t), 'i7' => $i7, 'i11' => jk_due_i11($t));
}
function jk_due_names(): array { return array('mainte' => '保守点検', 'clean' => '清掃', 'i7' => '7条検査', 'i11' => '11条検査'); }
function jk_worst(array $ds): string { foreach (array('over', 'near', 'unknown', 'ok') as $s) foreach ($ds as $d) if ($d['st'] === $s) return $s; return 'na'; }
/** 期限の一覧（過ぎた・近い・未確認・まだ先の順、日付の順）。 */
function jk_due_rows(string $kind = '', int $client = 0): array
{
    $o = array(); $ord = array('over' => 0, 'near' => 1, 'unknown' => 2, 'ok' => 3); foreach (jk_tanks($client, true) as $t) foreach (jk_dues($t) as $k => $d) if ($d['st'] !== 'na' && ($kind === '' || $kind === $k)) $o[] = array('o' => $ord[$d['st']], 't' => $t, 'k' => $k, 'd' => $d);
    usort($o, fn($a, $b) => array($a['o'], $a['d']['date']) <=> array($b['o'], $b['d']['date']) ?: strnatcmp($a['t']['no'], $b['t']['no'])); return $o;
}
/** 月の予定。その月に期限が来る仕事（保守点検は間隔ごとに先まで数える）。今月には、過ぎたものも入る。戻り値は市町村ごと。 */
function jk_plan(string $ym): array
{
    $a = $ym . '-01'; $z = jk_month_end($a); $now = substr(jk_today(), 0, 7) === $ym; $o = array();
    foreach (jk_tanks(0, true) as $t) { $w = array(); foreach (jk_dues($t) as $k => $d) {
        if ($d['date'] === '') { if ($now && $d['st'] === 'unknown') $w[$k] = array('days' => array(), 'd' => $d); continue; }
        if ($k === 'i7') { $s = $t['start_on'] !== '' ? jk_i7_window($t['start_on'])[0] : $a; if (($s <= $z && $d['date'] >= $a) || ($now && $d['st'] === 'over')) $w[$k] = array('days' => array($d['date']), 'd' => $d); continue; }
        $days = $now && $d['date'] < $a ? array($d['date']) : array(); $x = $d['date']; $iv = $k === 'mainte' ? jk_interval($t)[2] : ''; $m = $k === 'clean' ? jk_clean_months((string)$t['method'])[0] : 12;
        for ($i = 0; $i < 600 && $x <= $z; $i++) { if ($x >= $a) $days[] = $x; elseif ($now && $i === 0) $x = jk_today() > $x ? jk_today() : $x; $n = $k === 'mainte' ? jk_step($x, $iv) : jk_add_months($x, $m); if ($n === '' || $n <= $x) break; $x = $n; }
        if ($days) $w[$k] = array('days' => array_values(array_unique($days)), 'd' => $d);
    } if ($w) $o[$t['city'] !== '' ? $t['city'] : '（市町村が未入力）'][] = array('t' => $t, 'w' => $w); }
    ksort($o); return $o;
}

/* ================= 届出と報告（出すのは浄化槽管理者） ================= */
/** [印, 見出し, もとの日, 期限, 出した日, 根拠] */
function jk_notices(array $t): array
{
    $o = array(); foreach (array(array('start', '使用開始の報告', 'start_on', '法 第10条の2第1項'), array('change', '管理者の変更の報告', 'change_on', '法 第10条の2第3項'), array('restart', '再開の届出', 'restart_on', '法 第11条の2第2項'), array('end', '廃止の届出', 'end_on', '法 第11条の3')) as [$k, $l, $c, $b]) if ($t[$c] !== '' && $t[$c] <= jk_today()) $o[] = array('k' => $k, 'l' => $l, 'on' => $t[$c], 'by' => jk_add_days($t[$c], JK_NOTICE_DAYS), 'filed' => $t[$k === 'end' ? 'end_filed_on' : $k . '_filed_on'], 'law' => $b);
    return $o;
}
/** まだ出したことを確かめていない届出。古い使用開始（1年より前）は、受け持つ前のことが多いので知らせに出さない。 */
function jk_notices_open(array $t): array { return array_values(array_filter(jk_notices($t), fn($n) => $n['filed'] === '' && ($n['k'] !== 'start' || $n['on'] >= jk_add_months(jk_today(), -12)))); }

/* ================= 登録と許可 ================= */
/** この浄化槽の市町村で使える、自社の登録・許可。戻り値 [状態 ok|near|over|none|unknown, 文]。区域と範囲は、最後は人が役所に確かめる。 */
function jk_permit_for(string $kind, array $t): array
{
    if ($t['city'] === '') return array('unknown', '浄化槽の市町村が未入力です'); $r = array_values(array_filter(jk_all('SELECT * FROM permits WHERE kind = ? ORDER BY d_to DESC', array($kind)), fn($p) => in_array($t['city'], array_map('trim', preg_split('/[・、,\s]+/u', $p['area']) ?: array()), true)));
    if (!$r) return array('none', $t['city'] . 'で使える「' . jk_permit_kinds()[$kind] . '」が、登録と許可の一覧にありません'); $p = $r[0]; $s = $p['office'] . ' ' . $p['num']; if ($p['d_to'] === '') return array('unknown', $s . '：有効期間の終わりが未入力です'); $st = jk_st($p['d_to'], jk_soon('contract')); return array($st, $s . '：' . $p['d_to'] . ' まで');
}

/* ================= 記録 ================= */
function jk_rec_label(string $k): string { return jk_rec_kinds()[$k][1] ?? '記録'; }
/** 送られた印とようすを読む。知らない項目・値は捨てる。 */
function jk_read_checks($ck, $nt): array
{
    $c = array(); $n = array(); foreach (jk_points() as $k => $_) { $x = is_array($ck) && is_string($ck[$k] ?? null) ? $ck[$k] : ''; if ($x !== '' && isset(jk_marks()[$x])) $c[$k] = $x; $y = is_array($nt) && is_string($nt[$k] ?? null) ? mb_substr(trim(mb_scrub($nt[$k], 'UTF-8')), 0, 500) : ''; if ($y !== '') $n[$k] = $y; }
    return array('checks' => json_encode((object)$c, JSON_UNESCAPED_UNICODE), 'notes' => json_encode((object)$n, JSON_UNESCAPED_UNICODE));
}
/** 点検の中身を数える。押していない項目は「未確認」で、変わりなしに数えない。 */
function jk_result(array $v): array
{
    $ck = jk_json((string)$v['checks']); $n = array_fill_keys(array_keys(jk_marks()), 0); foreach (jk_points() as $k => $_) $n[$ck[$k] ?? '']++; $p = array(); foreach (array('some' => '気になる', 'adj' => '調整・掃除した', 'none' => '変わりなし', 'na' => '見られない', '' => '未確認') as $k => $l) if ($n[$k]) $p[] = $l . ' ' . $n[$k]; return array('n' => $n, 'text' => implode('・', $p));
}
/** 測った値と望ましい範囲。[見出し, 値と単位, 範囲の文, true=中・false=外・null=範囲なし] */
function jk_read_rows(array $v, array $t): array
{
    $o = array(); foreach (jk_reads() as $k => [$l, $u]) { $x = (string)($v['r_' . $k] ?? ''); if ($x === '') continue; $r = jk_range($k, (string)$t['kind'], (string)$t['bod']); $in = $r === null ? null : (($k === 'cl' ? (float)$x > 0 : (($r[0] === null || (float)$x >= $r[0]) && ($r[1] === null || (float)$x <= $r[1])))); $o[$k] = array($l, $x . $u, $r[2] ?? '', $in); } return $o;
}
/** 記録の確かめ。戻り値はエラーの言葉。 */
function jk_check_rec(string $kind, array $v, array $t, int $id = 0): string
{
    $lab = jk_rec_label($kind); $d = $v['done_on']; if ($d > jk_today()) return $lab . 'の日が、今日より先になっています。'; if ($d < '1985-10-01') return $lab . 'の日が、浄化槽法の施行（1985-10-01）より前です。日付を確かめてください。';
    if ($t['state'] === 'end' && $d > $t['end_on']) return '使うのをやめた日（' . $t['end_on'] . '）より後の日付です。';
    if ($kind !== 'extra' && jk_one("SELECT id FROM recs WHERE tank_id = ? AND kind = ? AND done_on = ? AND status = '' AND void_on = '' AND id <> ?", array((int)$t['id'], $kind, $d, $id))) return '同じ日の' . $lab . 'の記録が、もうあります。';
    $ck = jk_json((string)($v['checks'] ?? '{}')); $nt = jk_json((string)($v['notes'] ?? '{}'));
    if ($kind === 'mainte') {
        if (!$ck) return '見た項目がありません。見た所を選んでください（見ていない所は「未確認」のまま残します）。'; foreach (array('some' => '気になる', 'na' => '見られない') as $m => $l) foreach ($ck as $k => $x) if ($x === $m && !isset($nt[$k])) return '「' . jk_points()[$k]['t'] . '」を「' . $l . '」にしたときは、' . ($m === 'some' ? 'ようす' : '理由') . 'を書いてください。';
        if ($v['judge'] === 'keep' && in_array('some', $ck, true) && $v['why'] === '') return '「気になる」があるのに「いまの手入れを続ける」にするときは、理由を書いてください。';
    }
    if ($kind === 'mainte' || $kind === 'extra') { if ($v['judge'] === 'watch' && $v['next_on'] === '') return '「経過を見る」には、次に見る日を入れてください。'; if ($v['next_on'] !== '' && $v['next_on'] <= $d) return '次に見る日は、' . $lab . 'の日より後にしてください。'; if (in_array($v['judge'], array('fix', 'urgent', 'clean', 'ask'), true) && $v['findings'] === '') return '「' . jk_judges()[$v['judge']][0] . '」には、ようすと、すすめることを書いてください。'; }
    if ($kind === 'clean' && (int)$v['for_rest'] && $v['scope'] !== 'full') return '休止に当たっての清掃は、全部の槽を全量引き出します（施行規則 第3条第6号）。引き出しを確かめてください。';
    if ($kind === 'i7' || $kind === 'i11') { if (in_array($v['result'], array('mostly', 'bad'), true) && $v['points'] === '') return '「' . jk_results()[$v['result']][0] . '」には、結果書に書かれた指摘を入れてください。'; if ($v['result'] === 'wait' && $v['result_on'] !== '') return '結果書が届いているなら、結果を選んでください。'; if ($v['result_on'] !== '' && ($v['result_on'] < $d || $v['result_on'] > jk_today())) return '結果書が届いた日を確かめてください（検査の日から今日まで）。'; return ''; }
    if (($v['given_on'] === '') !== ($v['given_how'] === '')) return '記録を渡した日と渡し方は、両方を入れてください。';
    if ($v['given_on'] !== '') {
        if ($v['given_on'] < $d || $v['given_on'] > jk_today()) return '記録を渡した日を確かめてください（' . $lab . 'の日から今日まで）。'; if ($kind === 'mainte' && !(int)$v['explained']) return '保守点検の記録を渡すときは、中身を説明します（施行規則 第5条第3項）。説明した印を付けてください。';
        if ($v['given_how'] !== 'paper' && ($t['el_ok_on'] === '' || $t['el_ok_on'] > $v['given_on'])) return '電子で渡すには、先にお客様の承諾が要ります（施行規則 第5条第4項・第6項）。お客様の画面に、承諾を得た日を入れてください。'; if ($v['given_how'] !== 'paper' && $t['el_no_on'] !== '' && $t['el_no_on'] <= $v['given_on']) return 'お客様から、電子をやめてほしいと申し出があります（' . $t['el_no_on'] . '）。紙で渡してください。';
    }
    return jk_guard(array('「ようす・したこと」' => $v['findings'], '「見立ての理由」' => $v['why'] ?? '', '項目のようす' => implode('。', $nt)), (bool)(int)$v['open_ok']);
}
/** 記録から指摘の行を作る。同じ記録からは1つだけ。戻り値は知らせの言葉。 */
function jk_sync_rec(int $rid): string
{
    $v = jk_get('recs', $rid); if (!$v || $v['status'] !== '' || $v['void_on'] !== '' || jk_one('SELECT id FROM finds WHERE src = ?', array('rec:' . $rid))) return ''; $w = array(); $hi = false; $k = $v['kind']; $fix = '';
    if (in_array($k, array('mainte', 'extra'), true)) { if (!in_array($v['judge'], array('clean', 'fix', 'ask', 'urgent'), true)) return ''; $nt = jk_json($v['notes']); foreach (jk_json($v['checks']) as $c => $m) if ($m === 'some') $w[] = jk_points()[$c]['t'] . '：' . ($nt[$c] ?? ''); $w[] = $v['findings']; $hi = $v['judge'] === 'urgent'; $fix = $v['judge'] === 'clean' ? 'clean' : ''; }
    elseif (in_array($k, array('i7', 'i11'), true)) { if (!in_array($v['result'], array('mostly', 'bad'), true)) return ''; $w[] = jk_rec_label($k) . '「' . jk_results()[$v['result']][0] . '」：' . $v['points']; $hi = $v['result'] === 'bad'; } else return '';
    jk_insert('finds', array('tank_id' => (int)$v['tank_id'], 'found_on' => $v['done_on'], 'source' => in_array($k, array('i7', 'i11'), true) ? 'insp' : ($k === 'mainte' ? 'mainte' : 'call'), 'level' => $hi ? 'hi' : '', 'what' => mb_substr(implode("\n", array_filter($w, 'strlen')), 0, 4000), 'state' => 'plan', 'fix' => $fix, 'src' => 'rec:' . $rid, 'person' => $v['person'], 'open_ok' => 1)); return '「指摘と直し」に1件足しました。';
}
/** 直す前の中身を残す。 */
function jk_rev(array $old): void { jk_exec('INSERT INTO revs (rec_id, at, who, body) VALUES (?, ?, ?, ?)', array((int)$old['id'], jk_now(), (string)(jk_me()['name'] ?? ''), json_encode($old, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE))); }
/** 2つの記録の違う欄の見出し。 */
function jk_rev_diff(array $a, array $b): array { $o = array(); foreach (jk_rec_spec((string)$b['kind']) as $f) if ((string)($a[$f['k']] ?? '') !== (string)($b[$f['k']] ?? '')) $o[] = $f['l'] . '：' . (mb_strimwidth((string)($a[$f['k']] ?? ''), 0, 60, '…') ?: '（空）'); if (($a['checks'] ?? '') !== ($b['checks'] ?? '') || ($a['notes'] ?? '') !== ($b['notes'] ?? '')) $o[] = '点検の項目'; return $o; }
/** 記録を残しておく日（3年間）。作った日と、した日の遅いほうから数える。 */
function jk_keep_until(array $v): string { return jk_add_months(max($v['done_on'], substr((string)$v['created_at'], 0, 10)), 12 * JK_KEEP_YEARS); }
function jk_recs(string $w = '1=1', array $a = array(), int $lim = 0): array { return jk_all("SELECT v.*, t.no, t.sname, t.city, t.client_id, t.kind tkind, c.name cname, c.kind ckind, c.end_on cend FROM recs v JOIN tanks t ON t.id = v.tank_id JOIN clients c ON c.id = t.client_id WHERE $w ORDER BY v.done_on DESC, v.id DESC" . ($lim ? ' LIMIT ' . $lim : ''), $a); }
/** お客様に渡していない記録（自社がした保守点検・清掃）。 */
function jk_ungiven(): array { return jk_recs("v.status = '' AND v.void_on = '' AND v.kind IN ('mainte', 'clean') AND v.org = '' AND v.given_on = '' AND c.end_on = '' AND v.done_on <= ? AND v.done_on >= ?", array(jk_add_days(jk_today(), -jk_soon('give')), jk_add_months(jk_today(), -12 * JK_KEEP_YEARS))); }

/* ================= 指摘と直し ================= */
function jk_finds(int $tank = 0, bool $open = true, int $client = 0, bool $draft = false): array
{
    return jk_all("SELECT f.*, t.no, t.sname, t.city, t.client_id, c.name cname, c.kind ckind, c.end_on cend FROM finds f JOIN tanks t ON t.id = f.tank_id JOIN clients c ON c.id = t.client_id WHERE f.status = '" . ($draft ? 'draft' : '') . "'" . ($tank ? ' AND f.tank_id = ' . $tank : '') . ($client ? ' AND t.client_id = ' . $client : '') . ($open ? " AND f.state NOT IN ('done', 'no')" : '') . " ORDER BY CASE WHEN f.state IN ('done', 'no') THEN 1 ELSE 0 END, f.level DESC, f.found_on DESC, f.id DESC");
}
function jk_check_find(array $v): string
{
    if ($v['found_on'] > jk_today()) return '見つけた日が、今日より先になっています。'; if (in_array($v['state'], array('told', 'ok', 'no'), true) && $v['told_on'] === '') return '「' . jk_find_states()[$v['state']] . '」には、お客様に伝えた日が要ります。';
    if ($v['told_on'] !== '' && ($v['told_on'] < $v['found_on'] || $v['told_on'] > jk_today())) return 'お客様に伝えた日を確かめてください（見つけた日から今日まで）。'; if (in_array($v['state'], array('ok', 'no'), true) && $v['reply'] === '') return 'お客様の返事を書いてください。';
    if ($v['state'] === 'done') { if ($v['done_on'] === '' || $v['result'] === '') return '「済んだ」には、終わった日と、したことが要ります。'; if ($v['done_on'] < $v['found_on'] || $v['done_on'] > jk_today()) return '終わった日を確かめてください（見つけた日から今日まで）。'; } elseif ($v['done_on'] !== '') return '終わった日が入っています。進み具合を「済んだ」にしてください。';
    return jk_guard(array('「指摘の中身」' => $v['what'], '「したこと・結果」' => $v['result']), (bool)(int)$v['open_ok']);
}

/* ================= 報告書・集計 ================= */
/** 期間の報告の中身（お客様ごと）。期間の記録・いま残っている指摘・次の期限。 */
function jk_report_data(int $client, string $from, string $to): array
{
    $o = array('tanks' => array(), 'n' => array_fill_keys(array_keys(jk_rec_kinds()), 0), 'report' => jk_one('SELECT * FROM reports WHERE client_id = ? AND d_from = ? AND d_to = ?', array($client, $from, $to)));
    foreach (jk_tanks($client) as $t) { $rs = array_reverse(jk_recs("v.tank_id = ? AND v.status = '' AND v.void_on = '' AND v.done_on BETWEEN ? AND ?", array((int)$t['id'], $from, $to))); $fs = array_values(array_filter(jk_finds((int)$t['id'], false), fn($f) => $f['found_on'] <= $to && (!in_array($f['state'], array('done', 'no'), true) || ($f['done_on'] ?: $f['told_on'] ?: $f['found_on']) >= $from))); if ($t['state'] === 'end' && $t['end_on'] < $from && !$rs) continue; foreach ($rs as $r) $o['n'][$r['kind']]++; $o['tanks'][] = array('t' => $t, 'recs' => $rs, 'finds' => $fs, 'dues' => jk_dues($t), 'notices' => jk_notices_open($t)); }
    return $o;
}
function jk_report_save(int $client, string $from, string $to, array $v): void { $r = jk_one('SELECT id FROM reports WHERE client_id = ? AND d_from = ? AND d_to = ?', array($client, $from, $to)); $r ? jk_update('reports', (int)$r['id'], $v) : jk_insert('reports', $v + array('client_id' => $client, 'd_from' => $from, 'd_to' => $to)); }
/** 報告の期間。初めは、いちばん新しい記録の月の1日から末日まで。 */
function jk_report_range(int $client): array { $a = jk_date(jk_get_s('from')); $b = jk_date(jk_get_s('to')); if ($a !== '' && $b !== '' && $a <= $b) return array($a, $b); $l = jk_recs("t.client_id = ? AND v.status = '' AND v.void_on = ''", array($client), 1); $d = $l[0]['done_on'] ?? jk_today(); return array(substr($d, 0, 7) . '-01', jk_month_end($d)); }
/** 年度（4月〜3月）の始まりの年。 */
function jk_fy(string $d): int { return (int)substr($d, 0, 4) - ((int)substr($d, 5, 2) < 4 ? 1 : 0); }
/** 年度の集計。清掃と11条検査は「その年度に1回以上の記録がある数／受け持っている数」。受け持っている数は、いまの台帳の数。 */
function jk_stats(int $fy, int $client = 0): array
{
    $a = $fy . '-04-01'; $b = ($fy + 1) . '-03-31'; $w = "v.status = '' AND v.void_on = '' AND v.done_on BETWEEN ? AND ?" . ($client ? ' AND t.client_id = ' . $client : ''); $rs = jk_recs($w, array($a, $b)); $live = array_filter(jk_tanks($client, true), fn($t) => $t['state'] === 'use'); $o = array('tanks' => count($live), 'n' => array_fill_keys(array_keys(jk_rec_kinds()), 0), 'have' => array('mainte' => 0, 'clean' => 0, 'i11' => 0), 'res' => array_fill_keys(array_keys(jk_results()), 0), 'given' => 0, 'finds' => 0, 'fixed' => 0); $h = array();
    foreach ($rs as $r) { $o['n'][$r['kind']]++; $h[$r['kind']][(int)$r['tank_id']] = 1; if ($r['kind'] === 'i11' && isset($o['res'][$r['result']])) $o['res'][$r['result']]++; if (in_array($r['kind'], array('mainte', 'clean'), true) && $r['given_on'] !== '') $o['given']++; } foreach ($live as $t) foreach ($o['have'] as $k => $_) $o['have'][$k] += isset($h[$k][(int)$t['id']]) ? 1 : 0;
    foreach (jk_finds(0, false, $client) as $f) { if ($f['found_on'] >= $a && $f['found_on'] <= $b) $o['finds']++; if ($f['state'] === 'done' && $f['done_on'] >= $a && $f['done_on'] <= $b) $o['fixed']++; } return $o;
}

/* ================= CSV ================= */
function jk_csv_names(): array { return array('tanks' => '浄化槽の台帳', 'recs' => '点検・清掃・検査の記録', 'finds' => '指摘と直し', 'due' => '期限の一覧', 'book' => '清掃の帳簿', 'clients' => 'お客様', 'template' => '浄化槽の取り込みの見本'); }
function jk_import_cols(): array { return array('cname' => 'お客様', 'ckind' => 'お客様の種類', 'no' => '管理番号', 'sname' => '設置場所の名前', 'address' => '所在地', 'city' => '市町村', 'pref' => '届出・報告の先', 'kind' => '種類', 'method' => '処理方式', 'persons' => '処理対象人員', 'extra' => '付いている設備', 'bod' => '処理性能（BOD）', 'maker' => '製造者', 'model' => '型式・名称', 'filed_on' => '設置の届出の日', 'start_on' => '使用開始の日', 'every' => '会社で決めた点検の間隔', 'every_why' => '間隔の根拠', 'l_mainte' => '最後の保守点検の日', 'l_clean' => '最後の清掃の日', 'l_i11' => '最後の11条検査の日'); }
/** 取り込みで選べる言葉。 */
function jk_import_opts(): array { return array('ckind' => jk_client_kinds(), 'kind' => array('gappei' => '合併', 'minashi' => '単独'), 'method' => array_map(fn($m) => $m['t'], jk_methods()), 'extra' => array('suna' => '砂ろ過など', 'screen' => 'スクリーンと流量調整', 'none' => 'なし'), 'bod' => array('20' => '20', '30' => '30', '60' => '60', '90' => '90'), 'every' => array_map(fn($e) => $e[0], jk_every()), 'every_why' => array('contract' => '契約', 'pref' => '条例・指導', 'maker' => '維持管理要領書', 'kokuji' => '環境大臣の定め', 'other' => 'そのほか')); }
/** CSV の中身。社内のメモは読まない。廃止・終わった契約の記録も、消すまでは出る。$client でそのお客様の分だけにする。 */
function jk_csv_rows(string $t, callable $put, int $client = 0): void
{
    $st = fn($x) => array('over' => '過ぎた', 'near' => '近い', 'ok' => 'まだ先', 'unknown' => '未確認', 'na' => '対象外')[$x] ?? ''; $op = jk_import_opts(); $cw = $client ? ' AND t.client_id = ' . $client : '';
    if ($t === 'template') { $put(array_values(jk_import_cols())); $put(array('見本 花子', '個人の家', 'A-001', '自宅', '見本市中央1-2-3', '見本市', '見本県', '合併', '嫌気ろ床接触ばっ気方式', '5', '', '20', '見本製作所', 'M-5', '2015-03-01', '2015-04-10', '3月に1回', '契約', '2026-10-05', '2026-04-20', '2026-06-15')); }
    elseif ($t === 'clients') { $put(array('お客様', 'ふりがな', '種類', '窓口', '電話番号', 'メール', '住所', '契約の始まり', '契約の終わり', '受け持ちを終えた日', '電子で渡す承諾の日', '浄化槽の数')); foreach (jk_all('SELECT * FROM clients' . ($client ? ' WHERE id = ' . $client : '') . ' ORDER BY kana, name') as $c) $put(array($c['name'], $c['kana'], jk_client_kinds()[$c['kind']] ?? '未確認', $c['person'], $c['tel'], $c['email'], $c['address'], $c['contract_from'], $c['contract_to'], $c['end_on'], $c['el_ok_on'], jk_count("SELECT COUNT(*) FROM tanks WHERE client_id = ? AND state <> 'end'", array((int)$c['id'])))); }
    elseif ($t === 'tanks') {
        $put(array_merge(array_values(jk_import_cols()), array('状態', '休止した日', '再開した日', 'やめた日', '保守点検の期限', '清掃の期限', '7条検査', '11条検査の期限')));
        foreach (jk_tanks($client) as $x) { $id = (int)$x['id']; $d = jk_dues($x); $put(array_merge(array($x['cname'], $op['ckind'][$x['ckind']] ?? '', $x['no'], $x['sname'], $x['address'], $x['city'], $x['pref'], $op['kind'][$x['kind']] ?? '', $op['method'][$x['method']] ?? '', $x['persons'], $op['extra'][$x['extra']] ?? '', $x['bod'], $x['maker'], $x['model'], $x['filed_on'], $x['start_on'], $op['every'][$x['every']] ?? '', $op['every_why'][$x['every_why']] ?? '', jk_last($id, array('mainte'))['done_on'] ?? '', jk_last($id, array('clean'))['done_on'] ?? '', jk_last($id, array('i11'))['done_on'] ?? '', jk_tank_states()[$x['state']], $x['rest_on'], $x['restart_on'], $x['end_on']), array_values(array_map('jk_due_text', $d)))); }
    } elseif ($t === 'recs') {
        $put(array_merge(array('お客様', '管理番号', '設置場所', '種類', 'した日', '人', '資格・許可', '会社・検査機関', '結果'), array_column(jk_points(), 't'), array_map(fn($r) => $r[0], array_values(jk_reads())), array('項目のようす', '消毒剤', '見立て', '見立ての理由', '次に見る日', 'ようす・したこと', '引き出し', '引き出した量', '張り水', '搬入先', '結果書の指摘', '渡した日', '渡し方', '説明した', '状態')));
        foreach (array_reverse(jk_recs('1=1' . $cw)) as $v) { $ck = jk_json($v['checks']); $nt = jk_json($v['notes']); $m = array(); $n = array(); foreach (jk_points() as $k => $i) { $m[] = in_array($v['kind'], array('mainte', 'extra'), true) ? jk_marks()[$ck[$k] ?? ''][0] : ''; if (isset($nt[$k])) $n[] = $i['t'] . '：' . $nt[$k]; } $put(array_merge(array($v['cname'], $v['no'], $v['sname'], jk_rec_label($v['kind']), $v['done_on'], $v['person'], $v['qual'] ?: $v['permit_no'], $v['org'] ?: JK_ORG_NAME, jk_results()[$v['result']][0] ?? ''), $m, array_map(fn($k) => $v['r_' . $k], array_keys(jk_reads())), array(implode('／', $n), $v['chem'], jk_judges()[$v['judge']][0] ?? '', $v['why'], $v['next_on'], $v['findings'], jk_scopes()[$v['scope']] ?? '', $v['amount'], $v['water'], $v['dest'], $v['points'], $v['given_on'], jk_gives()[$v['given_how']] ?? '', (int)$v['explained'] ? 'はい' : '', $v['status'] === 'draft' ? 'AI の下書き' : ($v['void_on'] !== '' ? '取り消し（' . $v['void_on'] . '）' . $v['void_why'] : '')))); }
    } elseif ($t === 'finds') { $put(array('お客様', '管理番号', '設置場所', '見つけた日', 'どこから', '急ぎ', '指摘', '進み具合', '伝えた日', '返事', '直し方', '直す人・会社', '予定の日', '終わった日', 'したこと・結果')); foreach (jk_finds(0, false, $client) as $f) $put(array($f['cname'], $f['no'], $f['sname'], $f['found_on'], jk_find_from()[$f['source']] ?? '', $f['level'] === 'hi' ? '急ぐ' : '', $f['what'], jk_find_states()[$f['state']] ?? '', $f['told_on'], $f['reply'], jk_fix_kinds()[$f['fix']] ?? '', $f['doer'], $f['plan_on'], $f['done_on'], $f['result'])); }
    elseif ($t === 'due') { $put(array('お客様', '管理番号', '設置場所', '市町村', '仕事', '期限', '残りの日数', '状態', '理由')); foreach (jk_due_rows('', $client) as $r) $put(array($r['t']['cname'], $r['t']['no'], $r['t']['sname'], $r['t']['city'], jk_due_names()[$r['k']], $r['d']['date'], $r['d']['date'] !== '' ? jk_days(jk_today(), $r['d']['date']) : '', $st($r['d']['st']), $r['d']['why'])); }
    elseif ($t === 'book') { $put(array('清掃の年月日', '浄化槽管理者の氏名又は名称', '設置場所', '管理番号', '引き出した量（m³）', '搬入先')); foreach (jk_book(0, $client) as $r) $put(array($r['done_on'], $r['cname'], $r['address'] ?: $r['sname'], $r['no'], $r['amount'], $r['dest'])); }
}
/** 清掃の帳簿（自社がした清掃）。$y は暦年（0 は全部）。 */
function jk_book(int $y = 0, int $client = 0): array { $a = array_reverse(jk_recs("v.kind = 'clean' AND v.org = '' AND v.status = '' AND v.void_on = ''" . ($y ? " AND substr(v.done_on, 1, 4) = '" . $y . "'" : '') . ($client ? ' AND t.client_id = ' . $client : ''))); foreach ($a as &$r) $r['address'] = (string)(jk_get('tanks', (int)$r['tank_id'])['address'] ?? ''); return $a; }
/** 浄化槽の CSV を読む。1行でも読めなければ何も入れない。戻り値 [足した数, 直した数, エラーの配列, 読まなかった見出し]。空の欄は、前の値を消さない。 */
function jk_import(string $csv): array
{
    if (str_starts_with($csv, "\xEF\xBB\xBF")) $csv = substr($csv, 3); if (!mb_check_encoding($csv, 'UTF-8')) { if (!mb_check_encoding($csv, 'SJIS-win')) return array(0, 0, array('文字コードを読めません。UTF-8 か Shift_JIS で保存してください。'), array()); $csv = mb_convert_encoding($csv, 'UTF-8', 'SJIS-win'); }
    $f = fopen('php://temp', 'r+'); fwrite($f, $csv); rewind($f); $cols = jk_import_cols(); $head = array_map(fn($x) => trim((string)$x), fgetcsv($f, 0, ',', '"', '') ?: array()); $at = array(); foreach ($cols as $k => $l) { $i = array_search($l, $head, true); if ($i !== false) $at[$k] = $i; } $skip = array_values(array_filter(array_diff($head, $cols), 'strlen'));
    $must = array('cname', 'no', 'sname'); foreach ($must as $k) if (!isset($at[$k])) return array(0, 0, array('見出しの行に「' . $cols[$k] . '」がありません。'), $skip);
    $opt = jk_import_opts(); $err = array(); $add = 0; $upd = 0; $line = 1; $seen = array(); $db = jk_db(); $db->exec('BEGIN IMMEDIATE');
    try {
        while (($r = fgetcsv($f, 0, ',', '"', '')) !== false) {
            $line++; if (count($r) === 1 && trim((string)$r[0]) === '') continue; if ($line > 5001) { $err[] = '1度に入れられるのは 5,000 行までです。'; break; } $v = array(); $e = '';
            foreach ($at as $k => $i) { $x = trim((string)($r[$i] ?? '')); $v[$k] = mb_substr(preg_match("/^'[\s\x{3000}]*[=+\-@＝＋－＠|%]/u", $x) ? substr($x, 1) : $x, 0, 300); } foreach ($must as $k) if ($v[$k] === '' && !$e) $e = '「' . $cols[$k] . '」が空です';
            foreach ($opt as $k => $o) if (!$e && ($v[$k] ?? '') !== '') { $x = array_search($v[$k], $o, true); if ($x === false) $e = $cols[$k] . '「' . $v[$k] . '」は、' . implode('・', $o) . ' のどれかにしてください'; else $v[$k] = (string)$x; }
            if (!$e && ($v['persons'] ?? '') !== '') { $x = jk_int($v['persons']); if ($x === null || $x < 1) $e = $cols['persons'] . '「' . $v['persons'] . '」は、1 からの整数で入れてください'; else $v['persons'] = (string)$x; }
            foreach (array('filed_on', 'start_on', 'l_mainte', 'l_clean', 'l_i11') as $k) if (!$e && ($v[$k] ?? '') !== '') { $x = jk_date($v[$k]); if ($x === '' || ($x > jk_today() && $k !== 'start_on')) $e = $cols[$k] . '「' . $v[$k] . '」は、2026-04-01 のように、今日までの日付で入れてください'; else $v[$k] = $x; }
            if (!$e && isset($seen[$v['no']])) $e = $seen[$v['no']] . ' 行目と同じ管理番号です'; $seen[$v['no'] ?? ''] = $line;
            if (!$e) {
                $c = jk_all('SELECT * FROM clients WHERE name = ?', array($v['cname'])); $old = jk_one('SELECT * FROM tanks WHERE no = ?', array($v['no'])); if (count($c) > 1) $e = '同じ名前のお客様が2人います。画面から入れてください'; elseif ($c && $c[0]['end_on'] !== '') $e = 'このお客様の受け持ちは終わっています'; elseif ($old && (!$c || (int)$old['client_id'] !== (int)$c[0]['id'])) $e = 'この管理番号は、ほかのお客様の浄化槽で使っています';
                else {
                    $n = array_filter(array_intersect_key($v, array_flip(array('sname', 'address', 'city', 'pref', 'kind', 'method', 'persons', 'extra', 'bod', 'maker', 'model', 'filed_on', 'start_on', 'every', 'every_why'))), fn($x) => $x !== ''); $blank = array_fill_keys(array_column(jk_spec('tank'), 'k'), ''); $e = jk_check_tank($n + ($old ?? array('no' => $v['no'], 'state' => 'use') + $blank), (int)($old['id'] ?? 0));
                    if ($e === '') {
                        $cid = $c ? (int)$c[0]['id'] : jk_insert('clients', array('name' => $v['cname'], 'kind' => $v['ckind'] ?? '')); if ($old) { jk_update('tanks', (int)$old['id'], $n); $tid = (int)$old['id']; $upd++; } else { $tid = jk_insert('tanks', $n + array('client_id' => $cid, 'no' => $v['no'], 'state' => 'use')); $add++; }
                        foreach (array('mainte' => 'l_mainte', 'clean' => 'l_clean', 'i11' => 'l_i11') as $k => $x) if (($v[$x] ?? '') !== '' && !jk_one("SELECT id FROM recs WHERE tank_id = ? AND kind = ? AND done_on >= ? AND void_on = ''", array($tid, $k, $v[$x]))) jk_insert('recs', array('tank_id' => $tid, 'kind' => $k, 'done_on' => $v[$x], 'person' => '（前の台帳から）', 'org' => '（前の台帳から）', 'findings' => '前の台帳から日付だけを取り込んだ記録です。中身は元の記録を見てください。', 'result' => $k === 'i11' ? 'none' : ''));
                    }
                }
            }
            if ($e) { $err[] = $line . ' 行目：' . rtrim($e, '。'); if (count($err) >= 20) break; }
        }
        if ($line === 1) $err[] = '中身の行がありません。'; if ($err) { $db->exec('ROLLBACK'); return array(0, 0, $err, $skip); } $db->exec('COMMIT');
    } catch (Throwable $x) { $db->exec('ROLLBACK'); throw $x; }
    return array($add, $upd, array(), $skip);
}

/* ================= 契約が終わったお客様：その相手の分だけを書き出す・消す ================= */
function jk_client_size(int $c): array { $J = ' JOIN tanks t ON t.id = x.tank_id WHERE t.client_id = ?'; $n = fn(string $q) => jk_count($q, array($c)); return array('浄化槽' => $n('SELECT COUNT(*) FROM tanks WHERE client_id = ?'), '点検・清掃・検査の記録' => $n('SELECT COUNT(*) FROM recs x' . $J), '指摘と直し' => $n('SELECT COUNT(*) FROM finds x' . $J), '写真・書類' => $n('SELECT COUNT(*) FROM files WHERE client_id = ?')); }
/** まだ保存しておく期間の中にある記録。[件数, いちばん遅い日]。清掃は、清掃業者の帳簿（その年の終わりに閉じて5年間）の日も見る。 */
function jk_client_keep(int $c): array
{
    $n = 0; $m = ''; foreach (jk_recs("t.client_id = ? AND v.status = '' AND v.kind IN ('mainte', 'clean')", array($c)) as $v) { $d = jk_keep_until($v); if ($v['kind'] === 'clean' && $v['org'] === '') $d = max($d, ((int)substr($v['done_on'], 0, 4) + JK_BOOK_YEARS) . '-12-31'); if ($d >= jk_today()) { $n++; $m = max($m, $d); } } return array($n, $m);
}
/** そのお客様の分だけを消す。ほかのお客様には触れない。写真のファイルも消し、消した領域を上書きして詰める。 */
function jk_erase_client(int $c): void
{
    $db = jk_db(); $db->exec('PRAGMA secure_delete=ON'); $paths = array_column(jk_all('SELECT path FROM files WHERE client_id = ?', array($c)), 'path'); $T = 'SELECT id FROM tanks WHERE client_id = ?';
    jk_tx(function () use ($c, $T) { foreach (array("DELETE FROM revs WHERE rec_id IN (SELECT id FROM recs WHERE tank_id IN ($T))", "DELETE FROM recs WHERE tank_id IN ($T)", "DELETE FROM finds WHERE tank_id IN ($T)", 'DELETE FROM reports WHERE client_id = ?', 'DELETE FROM files WHERE client_id = ?', 'DELETE FROM tanks WHERE client_id = ?', 'DELETE FROM logs WHERE client_id = ?', 'DELETE FROM clients WHERE id = ?') as $q) jk_exec($q, array($c)); });
    foreach ($paths as $p) @unlink(jk_dir() . '/files/' . basename((string)$p)); try { $db->exec('VACUUM'); $db->query('PRAGMA wal_checkpoint(TRUNCATE)')->fetchAll(); } catch (PDOException $e) { /* ほかの人が使っているときは、次の消去で詰まる。行はもう消えている */ }
}
/** ZIP に1つ足す（縮めずに入れる。サーバーに ZIP の部品が無くても動く）。$z は array('f' => 書き先, 'c' => 目次, 'n' => 数)。 */
function jk_zip_add(array &$z, string $name, string $data): void
{
    $t = getdate(); $dt = pack('vv', $t['hours'] << 11 | $t['minutes'] << 5 | $t['seconds'] >> 1, ($t['year'] - 1980) << 9 | $t['mon'] << 5 | $t['mday']); $n = strlen($data); $h = pack('vvv', 20, 0x0800, 0) . $dt . pack('VVV', crc32($data), $n, $n) . pack('vv', strlen($name), 0); $at = ftell($z['f']);
    fwrite($z['f'], "PK\x03\x04" . $h . $name); fwrite($z['f'], $data); $z['c'] .= "PK\x01\x02" . pack('v', 20) . $h . pack('vvvVV', 0, 0, 0, 0, $at) . $name; $z['n']++;
}
/** そのお客様の分だけを ZIP にする（CSV・写真・書類）。戻り値はファイルの場所。 */
function jk_client_zip(int $c): string
{
    $f = (string)tempnam(sys_get_temp_dir(), 'jkz'); $z = array('f' => fopen($f, 'wb'), 'c' => '', 'n' => 0);
    foreach (jk_csv_names() as $t => $l) if (!in_array($t, array('template', 'due', 'book'), true)) { $o = fopen('php://temp', 'r+'); fwrite($o, "\xEF\xBB\xBF"); jk_csv_rows($t, function (array $r) use ($o) { jk_put($o, $r); }, $c); rewind($o); jk_zip_add($z, $l . '.csv', (string)stream_get_contents($o)); fclose($o); }
    $h = fopen('php://temp', 'r+'); fwrite($h, "\xEF\xBB\xBF"); jk_put($h, array('ファイル', '付いている記録', '番号', '説明'));
    foreach (jk_all('SELECT * FROM files WHERE client_id = ? ORDER BY id', array($c)) as $x) { $p = jk_dir() . '/files/' . basename($x['path']); if (!is_file($p)) continue; $n = '写真・書類/' . $x['id'] . (str_ends_with($p, '.pdf') ? '.pdf' : '.jpg'); jk_zip_add($z, $n, (string)file_get_contents($p)); jk_put($h, array($n, array('tank' => '浄化槽', 'rec' => '点検・清掃・検査の記録', 'find' => '指摘と直し')[$x['owner']] ?? '', $x['owner_id'], $x['caption'])); }
    rewind($h); jk_zip_add($z, '写真・書類の一覧.csv', (string)stream_get_contents($h)); fclose($h); $at = ftell($z['f']); fwrite($z['f'], $z['c'] . "PK\x05\x06" . pack('vvvvVVv', 0, 0, $z['n'], $z['n'], strlen($z['c']), $at, 0)); fclose($z['f']); return $f;
}

/* ================= AI（MCP）の窓口 ================= */
// 読むだけ＋下書きだけ。お客様の名前・連絡先・所在地・社内のメモ・写真・使う人の一覧は、ここから出さない（個人の家が多いため、管理番号と市町村で示す）。
function jk_api_mcp(): void
{
    define('JK_MCP', true); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
    $out = function (int $c, array $a): void { http_response_code($c); echo json_encode($a, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE); }; $tok = (string)JK_API_TOKEN;
    if ($tok === '' || JK_DEMO) { $out(404, array('ok' => false, 'error' => 'AI の窓口は閉じています（JK_API_TOKEN が空）')); return; } if (!jk_post()) { $out(405, array('ok' => false, 'error' => 'POST で呼んでください')); return; }
    if (!jk_gate('mcp_fail.json')) { $out(429, array('ok' => false, 'error' => '合言葉の間違いが続いたため、しばらく止めています')); return; } if (!hash_equals($tok, (string)($_SERVER['HTTP_X_KJOUKASOU_TOKEN'] ?? ''))) { usleep(300000); $out(401, array('ok' => false, 'error' => '合言葉（トークン）が違います')); return; }
    jk_gate('mcp_fail.json', '', true); $in = json_decode((string)file_get_contents('php://input'), true); if (!is_array($in)) { $out(400, array('ok' => false, 'error' => '本文は JSON で送ってください')); return; }
    $res = jk_mcp_cmd(is_string($in['cmd'] ?? null) ? $in['cmd'] : '', is_array($in['args'] ?? null) ? $in['args'] : array()); if (isset($res['_error'])) { $out($res['_code'], array('ok' => false, 'error' => $res['_error'])); return; } $out(200, array('ok' => true, 'result' => $res));
}
function jk_mcp_due(array $d): array { return array('text' => jk_due_text($d), 'state' => $d['st'], 'date' => $d['date'] ?: null, 'why' => $d['why']); }
function jk_mcp_tank(array $t): array { $d = array(); foreach (jk_dues($t) as $k => $x) $d[jk_due_names()[$k]] = jk_mcp_due($x); return array('id' => (int)$t['id'], 'no' => $t['no'], 'city' => $t['city'] ?: null, 'customer_kind' => jk_client_kinds()[$t['ckind']] ?? null, 'kind' => jk_kinds()[$t['kind']] ?? '未確認', 'method' => jk_methods()[$t['method']]['t'] ?? '未確認', 'persons' => $t['persons'] !== '' ? (int)$t['persons'] : null, 'state' => jk_tank_states()[$t['state']], 'started_on' => $t['start_on'] ?: null, 'interval' => jk_every()[jk_interval($t)[2]][0] ?? null, 'interval_from_law' => jk_interval($t)[1], 'due' => $d, 'notices_open' => array_map(fn($n) => $n['l'] . '（' . $n['by'] . ' まで）', jk_notices_open($t))); }
function jk_mcp_rec(array $v, array $t): array
{
    $o = array('id' => (int)$v['id'], 'tank_id' => (int)$v['tank_id'], 'kind' => jk_rec_label($v['kind']), 'done_on' => $v['done_on'], 'by_our_company' => $v['org'] === '', 'readings' => array_map(fn($r) => array('value' => $r[1], 'desirable_range' => $r[2] ?: null, 'in_range' => $r[3]), array_column(array_map(fn($r) => array('l' => $r[0], 'r' => $r), jk_read_rows($v, $t)), 'r', 'l')) ?: null, 'handed_on' => $v['given_on'] ?: null, 'is_ai_draft' => $v['status'] === 'draft', 'voided' => $v['void_on'] !== '');
    if (in_array($v['kind'], array('mainte', 'extra'), true)) { $nt = jk_json($v['notes']); $ck = jk_json($v['checks']); $c = array(); if ($v['kind'] === 'mainte' || $ck) foreach (jk_points() as $k => $x) $c[$x['t']] = jk_marks()[$ck[$k] ?? ''][0] . (isset($nt[$k]) ? '：' . $nt[$k] : ''); $o += array('checks' => $c, 'disinfectant' => $v['chem'], 'opinion' => jk_judges()[$v['judge']][0] ?? null, 'reason' => $v['why'], 'next_on' => $v['next_on'] ?: null, 'findings' => $v['findings']); }
    elseif ($v['kind'] === 'clean') $o += array('scope' => jk_scopes()[$v['scope']] ?? null, 'amount_m3' => $v['amount'] !== '' ? (float)$v['amount'] : null, 'findings' => $v['findings']); else $o += array('result' => jk_results()[$v['result']][0] ?? null, 'points' => $v['points']);
    return $o;
}
function jk_mcp_find(array $f): array { return array('id' => (int)$f['id'], 'tank_id' => (int)$f['tank_id'], 'tank_no' => $f['no'], 'found_on' => $f['found_on'], 'source' => jk_find_from()[$f['source']] ?? null, 'urgent' => $f['level'] === 'hi', 'what' => $f['what'], 'state' => jk_find_states()[$f['state']] ?? null, 'told_on' => $f['told_on'] ?: null, 'fix' => jk_fix_kinds()[$f['fix']] ?? null, 'planned_on' => $f['plan_on'] ?: null, 'done_on' => $f['done_on'] ?: null, 'result' => $f['result']); }
/** MCP の命令（試験から直接呼べるように分けてある）。 */
function jk_mcp_cmd(string $cmd, array $a): array
{
    $note = jk_disclaimer() . 'お客様の名前・住所・電話は、この窓口には出ません。'; $int = fn(string $k) => is_numeric($a[$k] ?? null) ? (int)$a[$k] : 0; $str = fn(string $k, int $n = 300) => is_scalar($a[$k] ?? null) ? mb_substr(trim(mb_scrub((string)$a[$k], 'UTF-8')), 0, $n) : ''; $bad = fn(string $e, int $c = 400) => array('_error' => $e, '_code' => $c); $by = $str('by', 60) ?: 'AI の窓口';
    if ($cmd === 'summary') { $n = array(); foreach (jk_due_names() as $k => $l) { $x = array('over' => 0, 'near' => 0, 'unknown' => 0, 'ok' => 0); foreach (jk_due_rows($k) as $r) $x[$r['d']['st']]++; $n[$l] = array('overdue' => $x['over'], 'soon' => $x['near'], 'unknown' => $x['unknown'], 'later' => $x['ok']); } $w = array_filter(jk_finds(), fn($f) => $f['cend'] === ''); return array('today' => jk_today(), 'org' => JK_ORG_NAME, 'tanks' => count(jk_tanks(0, true)), 'due' => $n, 'open_findings' => count($w), 'urgent_findings' => count(array_filter($w, fn($f) => $f['level'] === 'hi')), 'records_not_handed' => count(jk_ungiven()), 'notices_open' => array_sum(array_map(fn($t) => count(jk_notices_open($t)), jk_tanks())), 'ai_drafts_waiting' => jk_count("SELECT COUNT(*) FROM recs WHERE status = 'draft'") + jk_count("SELECT COUNT(*) FROM finds WHERE status = 'draft'") + jk_count("SELECT COUNT(*) FROM reports WHERE draft <> ''"), 'note' => $note); }
    if ($cmd === 'tanks') { $c = $str('city', 60); $no = $str('no', 60); return array('tanks' => array_values(array_map('jk_mcp_tank', array_slice(array_filter(jk_tanks(0, empty($a['include_ended'])), fn($t) => ($c === '' || $t['city'] === $c) && ($no === '' || $t['no'] === $no)), 0, 200))), 'note' => $note . '200 件まで。'); }
    if ($cmd === 'tank') { $t = jk_tank($int('tank_id')); return $t ? array('tank' => jk_mcp_tank($t), 'records' => array_map(fn($v) => jk_mcp_rec($v, $t), jk_recs('v.tank_id = ?', array((int)$t['id']), 40)), 'findings' => array_map('jk_mcp_find', jk_finds((int)$t['id'], false)), 'note' => $note) : $bad('tank_id の浄化槽が見つかりません', 404); }
    if ($cmd === 'due') { $k = $str('kind', 10); if ($k !== '' && !isset(jk_due_names()[$k])) return $bad('kind は ' . implode('・', array_keys(jk_due_names())) . ' のどれかです'); return array('today' => jk_today(), 'items' => array_map(fn($r) => array('tank_id' => (int)$r['t']['id'], 'no' => $r['t']['no'], 'city' => $r['t']['city'], 'work' => jk_due_names()[$r['k']]) + jk_mcp_due($r['d']), array_slice(array_values(array_filter(jk_due_rows($k), fn($r) => $r['o'] < 3)), 0, 300)), 'note' => $note); }
    if ($cmd === 'plan') { $m = jk_ym($str('month')); if ($m === '') return $bad('month は 2027-01 の形で入れてください'); return array('month' => $m, 'cities' => array_map(fn($l) => array_map(fn($x) => array('tank_id' => (int)$x['t']['id'], 'no' => $x['t']['no'], 'work' => array_combine(array_map(fn($k) => jk_due_names()[$k], array_keys($x['w'])), array_map(fn($w) => $w['days'] ?: array($w['d']['why']), array_values($x['w'])))), $l), jk_plan($m)), 'note' => $note); }
    if ($cmd === 'finds') return array('findings' => array_map('jk_mcp_find', jk_finds($int('tank_id'), empty($a['include_done']))), 'note' => $note);
    if ($cmd === 'report' || $cmd === 'draft_report') {
        $t = jk_tank($int('tank_id')); if (!$t) return $bad('tank_id の浄化槽が見つかりません', 404); $c = (int)$t['client_id']; $f = jk_date($str('from')); $z = jk_date($str('to')); if ($f === '' || $z === '' || $f > $z) return $bad('from と to は 2026-04-01 の形で、期間の始まりと終わりを入れてください');
        if ($cmd === 'report') { $m = jk_report_data($c, $f, $z); return array('from' => $f, 'to' => $z, 'counts' => array_combine(array_map('jk_rec_label', array_keys($m['n'])), array_values($m['n'])), 'tanks' => array_map(fn($x) => array('tank' => jk_mcp_tank($x['t']), 'records' => array_map(fn($v) => jk_mcp_rec($v, $x['t']), $x['recs']), 'findings' => array_map('jk_mcp_find', $x['finds'])), $m['tanks']), 'comment' => $m['report']['comment'] ?? '', 'note' => $note . '同じお客様の浄化槽を全部まとめて返す。'); }
        $s = $str('comment', 4000); if ($s === '') return $bad('comment を入れてください'); $e = jk_guard(array('まとめ' => $s), false); if ($e !== '') return $bad($e); jk_report_save($c, $f, $z, array('draft' => $s, 'draft_by' => $by)); return array('review' => '「報告書」で人が「確かめて報告書に入れる」を押すまで、報告書に入りません。', 'path' => '?p=report&client=' . $c . '&from=' . $f . '&to=' . $z);
    }
    if ($cmd === 'draft_record') {
        $t = jk_tank($int('tank_id')); $k = $str('kind', 10); if (!$t) return $bad('tank_id の浄化槽が見つかりません', 404); if (!isset(jk_rec_kinds()[$k])) return $bad('kind は ' . implode('・', array_keys(jk_rec_kinds())) . ' のどれかです'); if ($t['cend'] !== '' || $t['state'] === 'end') return $bad('この浄化槽は受け持ちが終わったか、使うのをやめています'); $sp = jk_rec_spec($k); $in = array(); foreach ($sp as $x) if (isset($a[$x['k']]) && !in_array($x['k'], array('open_ok', 'memo', 'given_on', 'given_how', 'explained'), true)) $in[$x['k']] = $a[$x['k']];
        [$v, $e] = jk_read($sp, $in); if ($e !== '') return $bad($e); $v += jk_read_checks($a['checks'] ?? null, $a['notes'] ?? null); $e = jk_check_rec($k, $v, $t); if ($e !== '') return $bad($e); $id = jk_insert('recs', $v + array('tank_id' => (int)$t['id'], 'kind' => $k, 'status' => 'draft', 'draft_by' => $by)); return array('draft_id' => $id, 'review' => '人が台帳の画面で「確かめて記録にする」を押すまで、記録・期限・報告に入りません。', 'path' => '?p=rec_edit&id=' . $id);
    }
    if ($cmd === 'draft_finding') { $t = jk_tank($int('tank_id')); if (!$t) return $bad('tank_id の浄化槽が見つかりません', 404); [$v, $e] = jk_read(jk_spec('find'), array('found_on' => $str('found_on'), 'source' => $str('source') ?: 'other', 'level' => empty($a['urgent']) ? '' : 'hi', 'what' => $str('what', 2000), 'state' => 'plan')); if ($e === '') $e = jk_check_find($v); if ($e !== '') return $bad($e); $id = jk_insert('finds', $v + array('tank_id' => (int)$t['id'], 'status' => 'draft', 'draft_by' => $by)); return array('draft_id' => $id, 'review' => '人が台帳の画面で「確かめて記録にする」を押すまで、指摘の一覧に入りません。', 'path' => '?p=find_edit&id=' . $id); }
    if ($cmd === 'rules') return array('checked_on' => JK_CHECKED_ON, 'rules' => array_map(fn($r) => array('title' => $r[0], 'text' => $r[1], 'basis' => $r[2]), jk_rule_rows()), 'ask' => array_map(fn($r) => array('what' => $r[0], 'where' => $r[1]), jk_ask_rows()), 'sources' => array_map(fn($s) => array('title' => $s[0], 'url' => $s[1]), jk_sources()), 'note' => $note);
    return $bad('その命令はありません', 404);
}
