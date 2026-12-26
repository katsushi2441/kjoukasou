#!/usr/bin/env python3
"""一次情報との突き合わせ：kjoukasou_seido.php の決まりの文・期間の表・水質の範囲を、e-Gov 法令API v2 の条文と版、環境省の告示・通知で確かめる。
  /usr/bin/python3 tests/verify_egov.py          （取り直して outputs/ に置く。pdftotext が要る）
  /usr/bin/python3 tests/verify_egov.py --cache  （手元に取ってあるものを使う）
版（law_revision_id）が kjoukasou_seido.php と違えば NG にする（条文を読み直して、seido と data/NOTICE.md を直す）。"""
import json
import pathlib
import re
import subprocess
import sys
import unicodedata
import urllib.request

ROOT = pathlib.Path(__file__).resolve().parent.parent
sys.path.insert(0, str(ROOT / "scripts"))
from egov_fetch import LAWS, fetch_all  # noqa: E402
from egov_text import article, load, txt  # noqa: E402

EG = ROOT / "outputs" / "egov"; GOV = ROOT / "outputs" / "gov"; GOV.mkdir(parents=True, exist_ok=True)
CODE = """echo json_encode(array('laws' => jk_laws(), 'src' => jk_sources(), 'rules' => jk_rule_rows(), 'm' => jk_methods(), 'n' => array(JK_I7_FROM_M, JK_I7_LEN_M, JK_NOTICE_DAYS, JK_KEEP_YEARS, JK_BOOK_YEARS, JK_MANAGER_N),
 'e' => array_map(fn($k) => array_map(fn($a) => jk_table_every($k, $a[0], $a[1])[0], array(array(20, ''), array(21, ''), array(50, ''), array(51, ''), array(300, ''), array(301, ''), array(60, 'suna'), array(60, 'screen'), array(60, 'none'))), array_combine(array_keys(jk_methods()), array_keys(jk_methods()))),
 'c' => array(jk_clean_months('t_zen')[0], jk_clean_months('g_kenki')[0]), 'r' => array('ph' => jk_range('ph', '', ''), 'sv1' => jk_range('sv', 'minashi', ''), 'sv2' => jk_range('sv', 'gappei', ''), 'do1' => jk_range('do', 'minashi', ''), 'do2' => jk_range('do', 'gappei', ''), 'ion' => jk_range('ion', 'minashi', ''), 't90' => jk_range('tr', '', '90'), 't60' => jk_range('tr', '', '60'), 't30' => jk_range('tr', '', '30'), 't20' => jk_range('tr', '', '20'))), JSON_UNESCAPED_UNICODE);"""
S = json.loads(subprocess.run(["php", "-r", "require '" + str(ROOT / "public" / "kjoukasou_seido.php") + "'; " + CODE], capture_output=True, text=True, check=True).stdout)
bad, n = [], [0]
FILES = {"r080108_1_tsuuchi": 1, "r080108_kokuji": 2, "20210930_kokuji_enkaku": 3, "r030930_tsuuchi": 4, "r020305_tsuuchi": 5, "r050906_tsuuchi": 6}   # sources() の並び

if "--cache" not in sys.argv:
    fetch_all(LAWS)
    for f, i in FILES.items():
        (GOV / f"{f}.pdf").write_bytes(urllib.request.urlopen(urllib.request.Request(S["src"][i][1], headers={"User-Agent": "Mozilla/5.0 (law verify)"}), timeout=120).read())
        subprocess.run(["pdftotext", "-layout", str(GOV / f"{f}.pdf"), str(GOV / f"{f}.txt")], check=True)


def check(what, ok):
    n[0] += 1; print(f"  {'OK' if ok else 'NG'}  {what}")
    if not ok:
        bad.append(what)


def has(what, text, *words):
    miss = [w for w in words if unicodedata.normalize("NFKC", w) not in text]
    check(what + (f"（無い: {miss}）" if miss else ""), not miss)


def flat(f):
    s = unicodedata.normalize("NFKC", (GOV / f"{f}.txt").read_text(encoding="utf-8", errors="replace"))
    return re.sub(r"\s+", "", re.sub(r"\n\s*-?\s*\d+\s*-?\s*\n", "\n", s.replace("\f", "\n")))


print("■ 出どころの並び"); [check(f"{f} の URL", S["src"][i][1].endswith(f + ".pdf")) for f, i in FILES.items()]
print("■ 法令の版（e-Gov）"); R = {}
for x in S["laws"]:
    d, r = load(EG / f"{x['id']}.json"); R[x["id"]] = r; i = d["revision_info"]
    check(f"{x['name']} の版が {x['ver']}・いま施行されている", i["law_revision_id"] == x["ver"] and i.get("current_revision_status") == "CurrentEnforced")


def art(law, num):
    a = article(R[law], num); return unicodedata.normalize("NFKC", re.sub(r"\s+", "", txt(a))) if a is not None else ""


J, JR, JK, HH = (x["id"] for x in S["laws"]); N = S["n"]
print("■ 条文")
has("法 第7条 7条検査・浄化槽管理者", art(J, "7"), "所有者、占有者その他の者で当該浄化槽の管理について権原を有するもの", "指定検査機関", "構造若しくは規模の変更")
has("法 第10条 毎年1回・技術管理者・委託先", art(J, "10"), "毎年一回", "浄化槽の保守点検及び浄化槽の清掃をしなければならない", "使用の休止の届出に係る浄化槽", "当該登録を受けた者", "浄化槽管理士に", "浄化槽清掃業者に委託")
has("法 第10条の2 使用開始・管理者の変更の報告", art(J, "10_2"), "使用開始の日", "三十日以内", "浄化槽管理者に変更があつたとき"); check("30日", N[2] == 30)
has("法 第11条 定期検査", art(J, "11"), "毎年一回", "指定検査機関の行う水質に関する検査", "使用の休止の届出")
has("法 第11条の2・第11条の3 休止・再開・廃止", art(J, "11_2") + art(J, "11_3"), "清掃をしたとき", "届け出ることができる", "使用を再開した日", "三十日以内", "使用を廃止したとき")
has("法 第35条 清掃業の許可", art(J, "35"), "業を行おうとする区域を管轄する市町村長の許可", "期限を付し")
has("法 第40条 帳簿", art(J, "40"), "営業所ごとに帳簿を備え")
has("法 第48条 保守点検業の登録は条例", art(J, "48"), "条例で", "制度を設けることができる", "五年以内の登録の有効期間", "保健所を設置する市又は特別区", "浄化槽管理士の資格を有する者を浄化槽の保守点検の業務に従事させ")
has("令 第1条 501人以上", art(JR, "1"), "五百一人以上"); check("501人", N[5] == 501)
has("規則 第4条 使用開始後3月から5月間", art(JK, "4"), "使用開始後三月を経過した日から五月間"); check("3月と5月", N[:2] == [3, 5])
g5 = art(JK, "5"); has("規則 第5条 記録・交付・説明・承諾・申出・保存", g5, "使用開始の直前", "記録を作成し、浄化槽管理者に交付", "その内容を説明しなければならない", "書面又は電磁的方法による承諾", "提供を受けない旨の申出", "記録の写し")
check("3年間が2か所（管理者と受託者）", g5.count("三年間保存しなければならない") == 2 and N[3] == 3)
g7 = art(JK, "7"); has("規則 第7条 全ばっ気は6月", g7, "全ばつ気方式", "おおむね六月ごとに一回以上"); check("清掃 6月と12月", S["c"] == [6, 12])
has("規則 第9条第2項 手続きの委託", art(JK, "9"), "保守点検又は清掃を行う者に委託")
g14 = art(JK, "14"); has("規則 第14条 帳簿", g14, "清掃年月日", "氏名又は名称及び当該浄化槽の設置場所", "毎月末までに、前月中", "一年ごとに閉鎖", "閉鎖後五年間"); check("5年", N[4] == 5)
has("規則 第3条第6号 休止の清掃は全量", art(JK, "3"), "使用の休止"); has("規則 第2条 保守点検の基準（項目のもと）", art(JK, "2"), "流入管きよと槽の接続", "槽の水平の保持", "スカムの生成", "消毒", "悪臭", "蚊、はえ")
has("廃棄物処理法 第7条 一般廃棄物の許可", art(HH, "7"), "一般廃棄物の収集又は運搬を業として行おうとする者", "市町村長の許可")

print("■ 保守点検の期間の表（規則 第6条）"); g6 = art(JK, "6")
has("第1項の表（みなし浄化槽）", g6, "全ばつ気方式一処理対象人員が二〇人以下の浄化槽三月二処理対象人員が二一人以上三〇〇人以下の浄化槽二月三処理対象人員が三〇一人以上の浄化槽一月", "分離接触ばつ気方式、分離ばつ気方式又は単純ばつ気方式一処理対象人員が二〇人以下の浄化槽四月二処理対象人員が二一人以上三〇〇人以下の浄化槽三月三処理対象人員が三〇一人以上の浄化槽二月", "散水ろ床方式、平面酸化床方式又は地下砂ろ過方式六月")
has("第2項の表（合併）", g6, "分離接触ばつ気方式、嫌気ろ床接触ばつ気方式又は脱窒ろ床接触ばつ気方式一処理対象人員が二〇人以下の浄化槽四月二処理対象人員が二一人以上五〇人以下の浄化槽三月", "活性汚泥方式一週", "回転板接触方式、接触ばつ気方式又は散水ろ床方式一砂ろ過装置、活性炭吸着装置又は凝集槽を有する浄化槽一週二スクリーン及び流量調整タンク又は流量調整槽を有する浄化槽(一に掲げるものを除く。)二週三一及び二に掲げる浄化槽以外の浄化槽三月")
has("第3項・第5項", g6, "環境大臣が定める回数とする", "必要に応じて行う")
A = ["m4", "m3", "m3", "", "", "", "", "", ""]; Z = ["m3", "m2", "m2", "m2", "m2", "m1", "m2", "m2", "m2"]; Q = ["m4", "m3", "m3", "m3", "m3", "m2", "m3", "m3", "m3"]; C = [""] * 6 + ["w1", "w2", "m3"]
W = {**dict.fromkeys(["g_bunri", "g_kenki", "g_datsu"], A), "g_kassei": ["w1"] * 9, **dict.fromkeys(["g_kaiten", "g_sesshoku", "g_sansui"], C), **dict.fromkeys(["g_maku", "g_seinou", "t_other"], [""] * 9), "t_zen": Z, **dict.fromkeys(["t_bunri", "t_bunriba", "t_tanjun"], Q), **dict.fromkeys(["t_sansui", "t_heimen", "t_chika"], ["m6"] * 9)}
for k, m in S["m"].items():
    check(f"台帳の計算：{m['t']}", S["e"][k] == W.get(k))

print("■ 告示・通知"); a = flat("r080108_1_tsuuchi")
has("望ましい範囲の表", a, "pH5.8~8.6", "単独処理浄化槽10%以上60%以下", "合併処理浄化槽10%以上", "単独処理浄化槽0.3mg/L以上", "合併処理浄化槽1.0mg/L以上", "90mg/L以下7度以上", "60mg/L以下10度以上", "30mg/L以下15度以上", "20mg/L以下20度以上", "単独処理浄化槽90mg/L以上140mg/L以下", "残留塩素検出されること")
r = S["r"]; check("台帳の範囲が表と同じ", [r[k][:2] for k in ("ph", "sv1", "sv2", "do1", "do2", "ion", "t90", "t60", "t30", "t20")] == [[5.8, 8.6], [10, 60], [10, None], [0.3, None], [1, None], [90, 140], [7, None], [10, None], [15, None], [20, None]])
has("範囲の外だけで不適正としない・判定の3つ", a, "該当しないことのみをもって、直ちに当該浄化槽の設置及び維持管理が不適正であると判断されるものではない", "おおむね適正", "不適正")
has("遠隔監視の告示（縦書き）", re.sub(r"\s+", "", flat("20210930_kokuji_enkaku")), "遠", "隔")
e = flat("r030930_tsuuchi"); has("遠隔監視の通知・性能評価型", e, "環境省告示第59号", "処理対象人員が51人以上である浄化槽を対象", "構造例示型の浄化槽に準じた回数を適用してきた", "生物ろ過法や担体流動法", "接触ばつ気方式に準じて扱う")
has("休止の通知", flat("r020305_tsuuchi"), "清掃を要件として浄化槽使用者の任意の届出"); has("電子データの通知", flat("r050906_tsuuchi"), "あらかじめ、浄化槽管理者に対して承諾を得なければならない")
print("■ 書き出し"); doc = (ROOT / "docs" / "03_sources.md").read_text(encoding="utf-8")
check("docs/03_sources.md が画面の決まり・版・出どころと同じ", all(w in doc for w in [x[1] for x in S["rules"]] + [x["ver"] for x in S["laws"]] + [x[1] for x in S["src"]]))
print(f"\n{'NG ' + str(len(bad)) if bad else 'OK'}（{n[0]} 件）")
for b in bad:
    print("  NG:", b)
sys.exit(1 if bad else 0)
