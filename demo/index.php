<?php
// デモのトップ：Kurage 浄化槽管理台帳 の説明。台帳の画面は kjoukasou.php
$base = is_file(__DIR__ . '/kjoukasou_seido.php') ? __DIR__ : dirname((string)$_SERVER['SCRIPT_FILENAME']);
require $base . '/kjoukasou_seido.php';
$url = 'https://proto.exbridge.jp/kjoukasou/';
$kapp = '1d73d3617f931c7d';   // Kurage App Store の商品の番号
$book = 'https://www.exdirect.net/mind/joukasou-kigen-kanri-shinjigyou';   // 本のページ（公開したら入れる）
$title = '浄化槽の管理システム｜保守点検・清掃・法定検査（7条・11条）の期限と記録票・顧客台帳（Kurage 浄化槽管理台帳）';
$desc = '浄化槽の保守点検・清掃の会社のための、浄化槽の管理システムのデモです。浄化槽を1基ずつ台帳にし、処理方式と人槽ごとの保守点検の期限、年1回の清掃、7条検査・11条検査の期限、点検の記録票、指摘と直し、月の予定、お客様への報告書とCSVまで。スマホで記録できます。';
$share = '【Kurage 浄化槽管理台帳】浄化槽を1基ずつ台帳にし、保守点検・清掃・法定検査（7条・11条）の期限を並べ、点検の記録票とお客様への報告書まで作るシステムのデモ。';
$faq = array(
    array('浄化槽の保守点検は、何か月に1回ですか？', '処理方式と処理対象人員で変わります。家庭用に多い嫌気ろ床接触ばっ気方式などの20人以下は、通常の使用状態で4月に1回以上、21人以上50人以下は3月に1回以上です（環境省関係浄化槽法施行規則 第6条）。台帳は、方式と人数から表の期間を出し、表に名前が無い方式は「未確認」にして、維持管理要領書と都道府県・市に確かめるよう出します。'),
    array('保守点検をしていれば、11条検査は受けなくてもよいですか？', 'いいえ。11条検査は、都道府県知事が指定した指定検査機関の検査を毎年1回受けるもので、保守点検や清掃とは別です（浄化槽法 第11条第1項）。台帳では期限を4つに分けて並べます。'),
    array('7条検査は、いつ受けますか？', '使用開始後3月を経過した日から5月間のあいだです（施行規則 第4条第1項）。使用開始の日を入れると、受ける期間を計算します。'),
    array('保守点検の記録は、どのくらい保存しますか？', '渡された記録は浄化槽管理者（お客様）が、写しは委託を受けた会社が、どちらも3年間保存します（施行規則 第5条）。清掃業者の帳簿は、閉鎖後5年間です。台帳は記録を消さず、間違えたときは取り消しの印と理由を残します。'),
    array('記録票をメールで渡せますか？', '方法とファイルの形式をお客様に示し、先に書面か電磁的方法で承諾を得ることが要ります（施行規則 第5条）。台帳は、承諾の日が無いと「メールで送った」と記録できないようにしています。このシステムがメールを送ることはありません。'),
    array('都道府県の記録票の様式で印刷できますか？', '印刷は独自の書式です。条例などで様式が決まっている所では、その様式に合わせて直すか、指定の様式を使ってください。'),
    array('浄化槽が使われていないときの点検は、どうなりますか？', '休止に当たって清掃をして届け出ると、休止のあいだ保守点検・清掃・11条検査は不要になります。届け出ていないあいだは期限が続くので、台帳も届出の日が入るまで期限を止めません。'),
    array('契約が終わったお客様の記録は、渡せますか？', 'そのお客様の分だけを CSV と写真の ZIP にまとめて書き出し、そのお客様の分だけを消せます。保存しておく期間の中の記録があるときは、写しをほかに保存した印を付けるまで消えません。'),
);
$lp = 'この台帳は、点検した人が見た範囲と、測った値の記録です。法定検査の代わりにはならず、法令に合っていることの証明でもありません。';
$ld = array('@context' => 'https://schema.org', '@graph' => array(
    array('@type' => 'WebPage', 'name' => $title, 'url' => $url, 'description' => $desc, 'inLanguage' => 'ja'),
    array('@type' => 'SoftwareApplication', 'name' => 'Kurage 浄化槽管理台帳', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web（PHP）', 'url' => $url, 'image' => $url . 'kjoukasou-ogp.png', 'description' => $desc, 'publisher' => array('@type' => 'Organization', 'name' => '株式会社エクスブリッジ', 'url' => 'https://exbridge.jp/')),
    array('@type' => 'FAQPage', 'mainEntity' => array_map(fn($q) => array('@type' => 'Question', 'name' => $q[0], 'acceptedAnswer' => array('@type' => 'Answer', 'text' => $q[1])), $faq)),
    array('@type' => 'BreadcrumbList', 'itemListElement' => array(array('@type' => 'ListItem', 'position' => 1, 'name' => 'デモ一覧', 'item' => 'https://proto.exbridge.jp/'), array('@type' => 'ListItem', 'position' => 2, 'name' => 'Kurage 浄化槽管理台帳', 'item' => $url))),
));
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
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
<meta property="og:url" content="<?= e($url) ?>"><meta property="og:image" content="<?= e($url) ?>kjoukasou-ogp.png"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:locale" content="ja_JP">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:image" content="<?= e($url) ?>kjoukasou-ogp.png">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<style>
:root{--b:#17688f;--bd:#0d4f70;--ink:#1b2329;--mut:#55626c;--line:#d2e1ea;--paper:#f3f8fb}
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
.eyebrow{display:inline-block;background:#e1eef6;color:var(--bd);border-radius:99px;padding:4px 12px;font-size:12.5px;font-weight:900}
h1{font-size:clamp(25px,5.4vw,40px);line-height:1.35;margin:12px 0}
.lead{color:var(--mut);font-size:16.5px;margin:0 0 14px}
.mascot{width:240px;height:auto;object-fit:contain;justify-self:center}
.btns{display:flex;gap:10px;flex-wrap:wrap}
.btn{display:inline-flex;align-items:center;gap:6px;background:var(--b);color:#fff;font-weight:900;text-decoration:none;padding:13px 24px;border-radius:999px;border:0;font-size:16px;font-family:inherit;cursor:pointer}
.btn.ghost{background:#fff;color:var(--bd);border:1.5px solid var(--b)}
.pshare{display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin:0 0 18px}
.pshare .btn{padding:7px 15px;font-size:13.5px;background:#fff;color:var(--ink);border:1.5px solid #a9c9da}
.pshare .btn.xb{background:#1b2329;color:#fff;border-color:#1b2329}.pshare .ok{font-size:13px;color:var(--bd);font-weight:800}
.hint{font-size:13px;color:var(--mut);margin-top:8px}
section{padding:22px 0}
h2{font-size:23px;margin:0 0 12px}
h3{font-size:17px;margin:0 0 6px}
.grid3{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.grid2{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.card{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px 20px;box-shadow:0 1px 2px rgba(20,40,25,.04);min-width:0}
.card p{margin:0;font-size:15px;color:#2c373f}
.tag{display:inline-block;font-size:12px;font-weight:900;color:var(--bd);background:#e1eef6;border-radius:99px;padding:2px 10px;margin-bottom:8px}
.rule{border-left:6px solid var(--b)}
.scroll-x{overflow-x:auto;-webkit-overflow-scrolling:touch}
table{border-collapse:collapse;width:100%;font-size:14.5px;background:#fff}th,td{border:1px solid var(--line);padding:8px 10px;text-align:left;vertical-align:top}th{background:#e2eef5}
.steps{counter-reset:s;display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.steps .card::before{counter-increment:s;content:counter(s);display:inline-flex;width:30px;height:30px;border-radius:50%;background:var(--b);color:#fff;font-weight:900;align-items:center;justify-content:center;margin-bottom:8px}
details{background:#fff;border:1px solid var(--line);border-radius:12px;padding:12px 16px;margin:0 0 10px}
summary{font-weight:800;cursor:pointer}details p{margin:8px 0 0;color:#2c373f}
footer{padding:26px 0 36px;text-align:center;font-size:13px;color:var(--mut)}footer a{color:var(--mut)}
@media(max-width:820px){.hero,.grid3,.grid2,.steps{grid-template-columns:minmax(0,1fr)}.mascot{width:150px}}</style><?php if (($_SERVER['HTTP_HOST'] ?? '') === 'proto.exbridge.jp'): ?><script>(function(){var s=document.createElement("script");s.src="https://kurage.exbridge.jp/simpletrack.php?url="+encodeURIComponent(location.href)+"&ref="+encodeURIComponent(document.referrer);s.async=true;document.head.appendChild(s)})();</script><?php endif; ?></head><body>
<header><div class="wrap"><a class="brand" href="./"><img class="brand-mark" src="https://exbridge.jp/images/logo-mark-128.png" width="32" height="32" alt="株式会社エクスブリッジ">Kurage 浄化槽管理台帳</a></div></header>
<main class="wrap">
<div class="hero">
  <div>
    <span class="eyebrow">浄化槽の保守点検・清掃をする会社の方へ</span>
    <h1>浄化槽の保守点検・清掃・法定検査の期限を、1基ずつ。</h1>
    <p class="lead">処理方式と人数を入れると、施行規則の表から保守点検の期間が出ます。清掃、7条検査、11条検査の期限も並び、月の予定を市町村ごとに印刷できます。現場ではスマホで項目と測った値を入れ、記録票を印刷。指摘と直し、お客様への報告書までつながります。</p>
    <div class="pshare">
      <a class="btn xb" target="_blank" rel="noopener" href="https://x.com/intent/post?<?= e(http_build_query(array('text' => $share, 'url' => $url . '#ref=x-share-kjoukasou'))) ?>">𝕏 Xで共有</a>
      <button class="btn cp" type="button" data-copy="<?= e($share . "\n" . $url . '#ref=copy-kjoukasou') ?>">紹介文とURLをコピー</button>
      <span class="ok" hidden>コピーしました</span>
    </div>
    <div class="btns"><a class="btn" href="kjoukasou.php">デモを開く</a> <?php if ($kapp !== ''): ?><a class="btn xb" href="https://kappstore.exbridge.jp/app.php?id=<?= e($kapp) ?>#ref=kjoukasou-demo">導入版を見る</a><?php endif; ?><?php if ($book !== ''): ?> <a class="btn ghost" href="<?= e($book) ?>#ref=kjoukasou-demo-book">この仕事を始める本</a><?php endif; ?></div>
    <p class="hint">架空の管理会社と、個人の家・共同住宅・福祉施設の浄化槽の見本が入っています。あなた専用で、2日で消えます。点検の担当の画面にも切り替えられます。</p>
  </div>
  <img class="mascot" src="kjoukasou-mascot.png" width="240" height="240" alt="Kurage のマスコット">
</div>
<section><h2>できること</h2><div class="grid3">
  <div class="card"><span class="tag">台帳</span><h3>浄化槽ごとの台帳</h3><p>種類・処理方式・人員・処理性能・製造者・使用開始の日・入り方の目印を残します。いまの一覧は CSV でまとめて入れられます。</p></div>
  <div class="card"><span class="tag">期限</span><h3>4つの期限を分けて並べる</h3><p>保守点検・清掃・7条検査・11条検査。どの条文の表から出した日かも、日付の横に出ます。</p></div>
  <div class="card"><span class="tag">月の予定</span><h3>市町村ごとの回り先</h3><p>その月に期限が来る仕事を市町村ごとに並べ、所在地と目印を付けて印刷します。</p></div>
  <div class="card"><span class="tag">記録</span><h3>スマホで入れて記録票に</h3><p>14の項目、測った値、消毒剤、見立て、写真。押していない項目は「未確認」と残ります。渡した日と渡し方も記録します。</p></div>
  <div class="card"><span class="tag">指摘と直し</span><h3>見つけてから直るまで</h3><p>点検の見立てと検査の結果から自動で一覧に入り、伝えた日・返事・直した中身を追います。</p></div>
  <div class="card"><span class="tag">報告と書き出し</span><h3>お客様への報告書</h3><p>期間の記録・指摘・写真・次の期限を1つに印刷します。清掃の帳簿と、年度の集計も出せます。</p></div>
</div></section>
<section><h2>使い方の流れ</h2><div class="steps">
  <div class="card"><h3>台帳に入れる</h3><p>お客様と浄化槽を入れます。最後の点検・清掃・検査の日を入れると、次の期限が出ます。</p></div>
  <div class="card"><h3>月の予定で回る</h3><p>担当はスマホで記録し、記録票を渡して説明します。</p></div>
  <div class="card"><h3>指摘と検査を追う</h3><p>事務は、返事待ちの指摘、検査の期限と結果、届出、まだ渡していない記録をホームで見ます。</p></div>
</div></section>
<section><h2>決まりと出どころ</h2><div class="scroll-x"><table><tr><th>決まり</th><th>中身</th><th>出どころ</th></tr><?php foreach (jk_rule_rows() as $r): ?><tr><td><b><?= e($r[0]) ?></b></td><td><?= e($r[1]) ?></td><td><?= e($r[2]) ?></td></tr><?php endforeach; ?></table></div>
<p class="hint">確かめた日 <?= e(JK_CHECKED_ON) ?>。<?= e($lp) ?></p></section>
<section><h2>よくある質問</h2><?php foreach ($faq as $q): ?><details><summary><?= e($q[0]) ?></summary><p><?= e($q[1]) ?></p></details><?php endforeach; ?></section>
</main>
<footer>株式会社エクスブリッジ　<a href="https://exbridge.jp/">exbridge.jp</a></footer>
<script>document.querySelectorAll('.cp').forEach(function(b){b.addEventListener('click',function(){navigator.clipboard.writeText(b.dataset.copy).then(function(){var o=b.parentNode.querySelector('.ok');o.hidden=false;setTimeout(function(){o.hidden=true},2000)})})})</script>
</body></html>
