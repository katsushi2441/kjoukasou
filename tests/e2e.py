#!/usr/bin/env python3
"""画面を通しで確かめる（playwright・Pillow・/usr/bin/python3）。どちらか片方だけでもよい。関係しない部分は並べて流す（合わせて1分ほど）。
  tests/serve_local.sh 18410          （普通の置き場。同じホストに a/・b/・c/・d/ の4つ。最初の登録の合言葉 setup-a、AI の窓口 testtoken-a）
  tests/serve_local.sh 18412 demo     （デモの置き場。見本が入る。リポジトリだけ）
  /usr/bin/python3 tests/e2e.py --plain http://127.0.0.1:18410 --demo http://127.0.0.1:18412
撮影は outputs/shots/、印刷は outputs/print/（PNG と PDF）。もう一度流すときは serve_local.sh からやり直す（入れたデータと、間違いの数えが残るため）。"""
import argparse
import concurrent.futures as cf
import datetime
import io
import json
import os
import pathlib
import re
import subprocess
import sys
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
import zipfile

from PIL import Image
from playwright.sync_api import sync_playwright

ROOT = pathlib.Path(__file__).resolve().parent.parent
ap = argparse.ArgumentParser(); ap.add_argument("--plain"); ap.add_argument("--demo"); ap.add_argument("--part"); A = ap.parse_args()
SHOTS = ROOT / "outputs" / "shots"; PRINT = ROOT / "outputs" / "print"; TMP = ROOT / "outputs" / "e2e_tmp"
for d in (SHOTS, PRINT, TMP):
    d.mkdir(parents=True, exist_ok=True)
errors, n = [], [0]
UA = "Mozilla/5.0 (X11; Linux x86_64) Chrome/130 e2e-browser"
TODAY = datetime.date.today(); D = lambda k: (TODAY + datetime.timedelta(days=k)).isoformat()


def check(what, got, want=True):
    n[0] += 1; ok = got == want
    print(f"  {'OK' if ok else 'NG'}  {what}" + ("" if ok else f": {got!r}（答え {want!r}）"))
    if not ok:
        errors.append(what)


def no_overflow(page):
    return page.evaluate("""() => { const w = window.innerWidth; if (document.scrollingElement.scrollWidth > w + 1 || document.body.scrollWidth > w + 1) return false;
        return ![...document.querySelectorAll('body *')].some(e => !e.closest('.scroll-x,.scroll') && e.getBoundingClientRect().right > w + 2); }""")


def whole(page):
    b = page.content(); return "</html>" in b and not re.search(r"(Warning|Notice|Deprecated|Fatal error)</b>|Uncaught", b)


def mcp(url, token, cmd, args=None):
    req = urllib.request.Request(url + "?api=mcp", data=json.dumps({"cmd": cmd, "args": args or {}}).encode(), headers={"Content-Type": "application/json", **({"X-KJOUKASOU-Token": token} if token else {})})
    try:
        with urllib.request.urlopen(req, timeout=30) as r:
            return r.status, json.loads(r.read())["result"]
    except urllib.error.HTTPError as e:
        return e.code, json.loads(e.read() or b"{}")


def raw(url, data=None, headers=None):
    class NoRedir(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *a, **k):
            return None
    try:
        r = urllib.request.build_opener(NoRedir).open(urllib.request.Request(url, data=urllib.parse.urlencode(data).encode() if data is not None else None, headers=headers or {}), timeout=60)
    except urllib.error.HTTPError as e:
        r = e
    return r.status, r.headers, r.read().decode("utf-8", "replace")


def at_once(png, jobs):
    """同時に送る。"""
    go = threading.Event(); poke = threading.Thread(target=lambda: [raw(png) for _ in iter(lambda: go.wait(0.2), True)], daemon=True); poke.start()
    with cf.ThreadPoolExecutor(12) as ex:
        res = list(ex.map(lambda f: f(), jobs))
    go.set(); poke.join(); return res


def photo(name, size=(2000, 1000)):
    """場所の情報（GPS）入りの JPEG を作る。"""
    im = Image.new("RGB", size, "#9fc4d6"); ex = Image.Exif(); ex[0x010E] = "GPS-SECRET-PLACE"; ex.get_ifd(0x8825).update({1: "N", 2: (35.0, 10.0, 30.0), 3: "E", 4: (136.0, 54.0, 20.0)}); f = TMP / name; im.save(f, exif=ex, quality=85); return f


class Run:
    def __init__(self, p):
        self.br = p.chromium.launch()

    def ctx(self, w=1280, h=900, **k):
        c = self.br.new_context(viewport={"width": w, "height": h}, locale="ja-JP", accept_downloads=True, user_agent=UA, **k); g = c.new_page()
        g.on("pageerror", lambda e: errors.append(f"JS: {e}")); g.on("dialog", lambda d: d.accept()); return c, g


def press(loc):
    """押して、次の画面が開くまで待つ（前の画面を読んでしまわないように）。"""
    with loc.page.expect_navigation():
        loc.click()


def login(page, u, name, pw):
    page.goto(u); page.fill("#login", name); page.fill("#pass", pw); press(page.locator("button[name=enter]"))


def first_user(page, u, setup, name, pw):
    page.goto(u); page.fill("#setup", setup); page.fill("#name", "試験 " + name); page.fill("#login", name); page.fill("#pass", pw); press(page.locator("button[name=enter]"))


def add_user(page, u, name, pw, role="tech"):
    page.goto(u + "?p=user_edit"); page.fill("#name", "担当 " + name); page.fill("#login", name); page.select_option("#role", role); page.fill("#pass", pw); press(page.locator("form button.btn", has_text="保存する"))


def csv(page, url):
    with page.expect_download() as d:
        page.evaluate("u => { const a = document.createElement('a'); a.href = u; document.body.appendChild(a); a.click(); a.remove(); }", url)
    return pathlib.Path(d.value.path()).read_text(encoding="utf-8-sig")


def save(page):
    press(page.locator("button[name=save]").first)


def mark(page, item, m):
    page.locator(f"input[name='ck[{item}]'][value='{m}']").check(force=True)


def tid(page):
    return re.search(r"id=(\d+)", page.url)[1]


def make_client(page, u, name):
    page.goto(u + "?p=client_edit"); page.fill("#f_name", name); save(page); return tid(page)


def make_tank(page, u, client, no, **v):
    page.goto(u + f"?p=tank_edit&client={client}"); page.fill("#f_no", no); page.fill("#f_sname", "自宅"); page.fill("#f_city", "試験市"); page.select_option("#f_kind", "gappei"); page.select_option("#f_method", "g_kenki"); page.fill("#f_persons", "5")
    for k, x in v.items():
        page.fill("#f_" + k, x)
    save(page); return tid(page)


def cookies(ctx, path):
    return "; ".join(f"{c['name']}={c['value']}" for c in ctx.cookies() if c["path"] == path)


def hidden(page, sel):
    return {x.get_attribute("name"): x.get_attribute("value") for x in page.locator(sel + " input[type=hidden]").all()}


PW = "joukasou-mawari-1"


# ---------------------------------------------------------------- 普通の置き場 a：入れて、直して、出す
def part_work(r, P):
    U = P + "/a/kjoukasou.php"; ctx, page = r.ctx(); T = lambda: page.inner_text("body"); print("■ 最初の登録")
    page.goto(U); check("初めは、最初の人の登録が出る", "最初の人を登録する" in T()); first_user(page, U, "wrong", "ichiko", PW); check("登録の合言葉が違えば登録できない", "最初の登録の合言葉が違います" in T())
    page.fill("#setup", "setup-a"); page.fill("#pass", "short"); press(page.locator("button[name=enter]")); check("短い合言葉を断る", "10文字以上" in T().replace(" ", "")); page.fill("#setup", "setup-a"); page.fill("#pass", PW); press(page.locator("button[name=enter]")); check("事務の人で入れる", "ホーム" in T() and "試験 ichiko" in T())
    print("■ お客様 → 浄化槽"); page.goto(U + "?p=client_edit"); page.fill("#f_name", '<b>試験</b> 太郎"\''); page.select_option("#f_kind", "home"); page.fill("#f_tel", "090-SECRET-TEL"); page.fill("#f_note", "社内だけのメモ"); page.fill("#f_el_ok_on", D(-1)); save(page); check("電子の承諾には、示した方法が要る", "示した方法" in page.inner_text(".err")); page.fill("#f_el_ok_on", ""); save(page); check("タグが効かない（XSS）", "<b>試験</b> 太郎" in T() and page.locator("h1 b").count() == 0); c = tid(page)
    page.goto(U + f"?p=tank_edit&client={c}"); check("個人の家は、設置場所が「自宅」から始まる", page.input_value("#f_sname"), "自宅"); page.fill("#f_no", "A-1"); page.fill("#f_city", "試験市"); page.select_option("#f_kind", "minashi"); page.select_option("#f_method", "g_kenki"); page.fill("#f_persons", "5"); page.fill("#f_start_on", "2026-02-30"); save(page); check("無い日付を断る・入れた値は残る", "暦に無いか読めない日付" in T() and page.input_value("#f_start_on") == "2026-02-30"); page.fill("#f_start_on", "令和2年4月10日"); page.fill("#f_note", "社内だけの連絡"); save(page); check("種類と方式の食い違いを断る", "合いません" in page.inner_text(".err")); page.select_option("#f_kind", "gappei"); page.fill("#f_change_on", D(-3)); save(page); t1 = tid(page); check("浄化槽を足せる・期間と根拠が出る", "4月に1回" in T() and "第6条第2項の表" in T() and "2020-04-10" in T()); check("管理者の変更の報告を知らせる", "管理者の変更の報告" in T() and D(27) in T()); check("古い浄化槽で記録が無ければ、未確認", page.locator(".stat .lv.unknown").count(), 4)
    t2 = make_tank(page, U, c, "A-2"); page.goto(U + f"?p=tank_edit&client={c}"); page.fill("#f_no", "A-2"); page.fill("#f_sname", "x"); save(page); check("同じ管理番号を断る", "同じ管理番号" in T())
    print("■ 保守点検の記録"); page.goto(U + f"?p=rec_edit&tank={t1}&k=mainte"); check("初めは、どの項目も未確認", page.locator(".seg input:checked").evaluate_all("a => a.length === 14 && a.every(x => x.value === '')")); page.fill("#f_done_on", D(1)); mark(page, "kan", "none"); page.select_option("#f_judge", "keep"); save(page); check("先の日付を断る・印は残る", "今日より先" in T() and page.locator("input[name='ck[kan]'][value=none]").is_checked())
    page.fill("#f_done_on", D(-2)); mark(page, "blower", "some"); check("気になるを押すと、ようすの欄が出る", page.locator("textarea[name='nt[blower]']").is_visible()); page.select_option("#f_judge", "fix"); page.fill("#f_findings", "交換をお勧めします"); save(page); check("ようすが無いと断る", "ようすを書いて" in T()); page.fill("textarea[name='nt[blower]']", "音が大きい（試験）"); page.fill("#f_findings", "ほかは問題ありません"); save(page); check("約束になる言葉を断る", "約束や" in page.inner_text(".err")); page.fill("#f_r_ph", "7.x"); save(page); check("読めない値を断る", "7.x" in page.inner_text(".err")); page.fill("#f_r_ph", "５．５")
    page.fill("#f_findings", "ダイヤフラムの交換をお勧めします"); page.fill("#f_qual", "浄化槽管理士 第9号"); page.fill("#f_memo", "社内だけのメモ"); page.set_input_files("input[name='photo[]']", [str(photo("a.jpg"))]); page.wait_for_timeout(600); save(page); t = T(); check("保存できる・指摘が1件できる・期限が進む", "保守点検を保存しました" in t and "「指摘と直し」に1件足しました" in t); check("望ましい範囲の外を知らせる", "pH（水素イオン濃度指数） 5.5 は、望ましい範囲" in t); check("人が写っていない印が無い写真は、保存しない", "表札" in page.inner_text(".ok-msg")); check("記録票を渡すよう知らせる", "お客様に渡してください" in t)
    press(page.locator("a[href*='p=rec_edit&id=']").first); iu = page.url; check("写真は付いていない", page.locator(".photos img").count(), 0); page.set_input_files("input[name='photo[]']", [str(photo("a.jpg")), str(photo("b.jpg", (800, 600))), str(PRINT / "dummy.pdf")]); page.check("input[name=noface]"); page.fill("input[name=cap]", "送風機"); page.wait_for_timeout(800); save(page); page.goto(iu); check("印を付けると、写真と PDF が付く", (page.locator(".photos img").count(), page.locator(".photos a.pdf").count()), (2, 1)); page.fill("#f_given_on", D(-1)); page.select_option("#f_given_how", "mail"); save(page); check("説明した印が要る", "説明した印" in page.inner_text(".err")); page.check("#f_explained"); save(page); check("承諾が無いと、電子で渡したと記録できない", "承諾が要ります" in page.inner_text(".err")); page.select_option("#f_given_how", "paper"); save(page); check("紙で渡した記録", "保存しました" in T()); page.goto(iu); check("直す前の中身が残る", "直した履歴（1回" in T()); page.goto(U + "?p=finds"); check("直しても、指摘は増えない", page.locator("a", has_text="開く").count(), 1); page.goto(iu)
    src = urllib.parse.urljoin(page.url, page.locator(".photos img").first.get_attribute("src")); b = page.request.get(src).body(); im = Image.open(io.BytesIO(b)); check("写真の場所の情報（GPS）が落ちている", b"GPS-SECRET" not in b and not im.getexif()); check("小さくしてある", max(im.size) <= 1600); check("写真は、入らないと見られない", "ログイン" in raw(src)[2])
    fake = TMP / "fake.png"; fake.write_text("<?php echo 1;"); page.goto(U + f"?p=tank&id={t1}"); page.set_input_files("input[name='photo[]']", str(fake)); page.check("input[name=noface]"); page.wait_for_timeout(300); press(page.locator("button", has_text="ファイルを足す")); check("中身が画像でないファイルを断る", "選んで" in T())
    page.goto(U + f"?p=rec_edit&tank={t2}&k=mainte"); f = {**hidden(page, "form[data-once]"), "done_on": D(-2), "judge": "keep", "person": "一子", "ck[kan]": "none"}; ck = cookies(ctx, "/a/"); res = at_once(P + "/a/kjoukasou-mascot.png", [lambda: raw(U + f"?p=rec_edit&tank={t2}&k=mainte", f, {"Cookie": ck})[0]] * 6); page.goto(U + f"?p=tank&id={t2}"); check("同じ画面から6回同時に送っても、記録は1つ", (set(res), page.locator("a[href*='p=rec_edit&id=']").count()), ({302}, 1)); check("一部しか見ていないと分かる", "変わりなし 1・未確認 13" in T())
    print("■ 清掃・検査・取り消し"); page.goto(U + f"?p=rec_edit&tank={t2}&k=clean"); check("許可の一覧に無いことを知らせる", "登録と許可の一覧にありません" in T()); page.fill("#f_done_on", D(-10)); page.select_option("#f_scope", "part"); page.fill("#f_amount", "2.1"); page.fill("#f_findings", "槽ごとに引き出した"); save(page); check("清掃を入れると、期限が1年先になる", "清掃を保存しました" in T() and f"{TODAY.year + 1 if D(-10)[:4] == str(TODAY.year) else TODAY.year}" in page.locator(".stat").nth(1).inner_text())
    page.goto(U + f"?p=rec_edit&tank={t2}&k=i11"); page.fill("#f_done_on", D(-9)); page.fill("#f_org", "試験検査機関"); page.select_option("#f_result", "bad"); save(page); check("不適正には、指摘が要る", "指摘を入れて" in page.inner_text(".err")); page.fill("#f_points", "消毒剤が無い"); save(page); check("急ぐ指摘になる", "急ぐ" in T() and "不適正" in T())
    page.goto(U + "?p=recs&k=mainte"); press(page.locator("tr", has_text="A-2").locator("a", has_text="開く")); page.locator("summary", has_text="この記録を取り消す").click(); press(page.locator("button[name=void]")); check("取り消しには理由が要る", "取り消す理由" in page.inner_text(".err")); vu = page.url; page.locator("summary", has_text="この記録を取り消す").click(); page.fill("input[name=void_why]", "別の浄化槽だった"); press(page.locator("button[name=void]")); check("取り消しても行が残り、期限は未確認に戻る", "取り消し" in T() and "未確認" in page.locator(".stat").first.inner_text()); check("取り消した記録は直せない", page.goto(vu).status, 409)
    print("■ 指摘・報告書・印刷"); page.goto(U + "?p=finds"); press(page.locator("tr", has_text="A-1").locator("a", has_text="開く")); page.select_option("#f_state", "done"); save(page); check("済んだには、日と中身", "終わった日と、したこと" in page.inner_text(".err")); page.select_option("#f_state", "told"); page.fill("#f_told_on", D(0)); save(page); check("伝えた日を残せる", "お客様の返事待ち" in T())
    page.goto(U + f"?p=report&client={c}&from={D(-30)}&to={D(0)}"); page.fill("#cm", "検査は不要です"); save(page); check("まとめの約束の言葉を断る", "読み直した印" in page.inner_text(".err") and page.input_value("#cm") == "検査は不要です"); page.fill("#cm", "保守点検を1回しました。"); save(page); page.goto(U + f"?p=print&f=report&client={c}&from={D(-30)}&to={D(0)}"); t = T(); check("報告書", "浄化槽の管理の報告書" in t and "保守点検を1回しました" in t and "別の検査" in t); check("報告書に、社内のメモと電話が出ない・取り消した記録が出ない", ("社内だけ" in t, "SECRET" in t, "保守点検 1回" in t), (False, False, True)); check("報告書に写真が載る", page.locator(".ph img").count() >= 2 and page.locator(".ph img").first.evaluate("e => e.naturalWidth > 0"))
    page.goto(U + "?p=plan"); check("月の予定に出る", "試験市" in T() and "A-1" in T()); page.goto(U + "?p=due"); check("期限の一覧", "A-2" in T()); page.goto(U + "?p=stats"); check("集計", "11条検査の記録がある" in T() and "1 ／ 2 基" in T())
    print("■ CSV と AI の窓口"); d = csv(page, U + "?p=csv&t=recs"); check("記録の CSV", "音が大きい（試験）" in d and "社内だけ" not in d); f = TMP / "in.csv"; f.write_text("お客様,管理番号,設置場所の名前,種類,処理方式,処理対象人員,最後の保守点検の日\n取込 一郎,IMP-1,自宅,合併,嫌気ろ床接触ばっ気方式,5," + D(-20) + "\n取込 一郎,IMP-2,離れ,なにか,,,\n", encoding="utf-8"); page.goto(U + "?p=import"); page.set_input_files("input[name=csv]", str(f)); press(page.locator("button", has_text="読み込む")); check("読めない行の番号を出し、何も入れない", "3 行目" in T() and "IMP-1" not in (page.goto(U + "?p=tanks") and T())); f.write_text(f.read_text(encoding="utf-8").replace("なにか", "合併"), encoding="cp932"); page.goto(U + "?p=import"); page.set_input_files("input[name=csv]", str(f)); press(page.locator("button", has_text="読み込む")); check("Shift_JIS の CSV を入れられる", "2 基足し" in T())
    s, q = mcp(U, "testtoken-a", "tank", {"tank_id": int(t1)}); j = json.dumps(q, ensure_ascii=False); check("AI が読める・名前と電話は出ない", (s, "音が大きい（試験）" in j, "太郎" in j, "SECRET" in j, "社内だけ" in j), (200, True, False, False, False)); s, q = mcp(U, "testtoken-a", "draft_record", {"tank_id": int(t1), "kind": "extra", "done_on": D(0), "person": "二郎", "judge": "keep", "findings": "においの連絡で伺った"}); check("AI の下書き", s, 200); page.goto(U); check("下書きがホームに出る", "AI の下書き" in T()); page.goto(U + f"?p=rec_edit&id={q['draft_id']}"); press(page.locator("button", has_text="確かめて記録にする")); check("確かめると記録になる", "臨時を保存しました" in T() and "AI の下書き" not in T()); check("違う合言葉", mcp(U, "bad", "summary")[0], 401)
    env = {**os.environ, "KJOUKASOU_URL": U, "KJOUKASOU_TOKEN": "testtoken-a"}; msg = "\n".join(json.dumps(x) for x in ({"jsonrpc": "2.0", "id": 1, "method": "initialize", "params": {}}, {"jsonrpc": "2.0", "id": 2, "method": "tools/list"}, {"jsonrpc": "2.0", "id": 3, "method": "tools/call", "params": {"name": "jk_summary", "arguments": {}}}, {"jsonrpc": "2.0", "id": 4, "method": "tools/call", "params": {"name": "jk_delete", "arguments": {}}})) + "\n"
    o = [json.loads(x) for x in subprocess.run(["php", str(ROOT / "public/kjoukasou_mcp.php")], input=msg, capture_output=True, text=True, env=env, timeout=60).stdout.splitlines()]; check("MCP のブリッジ", (o[0]["result"]["serverInfo"]["name"], len(o[1]["result"]["tools"]), '"tanks": 4' in o[2]["result"]["content"][0]["text"], o[3]["result"]["isError"]), ("kjoukasou", 11, True, True))


# ---------------------------------------------------------------- 普通の置き場 b・c・d：役割・入り直し・契約の終わり・上限
def part_role(r, P):
    B, C = P + "/b/kjoukasou.php", P + "/c/kjoukasou.php"; ctx, page = r.ctx(); T = lambda: page.inner_text("body"); first_user(page, B, "setup-b", "boss", PW); print("■ 役割")
    k1, k2 = make_client(page, B, "Bのお客様"), make_client(page, B, "残るお客様"); t1, t2 = make_tank(page, B, k1, "B-1", start_on=D(-20)), make_tank(page, B, k2, "B-2"); add_user(page, B, "jiro", PW); add_user(page, B, "saburo", PW); page.goto(B + f"?p=rec_edit&tank={t2}&k=mainte"); page.fill("#f_done_on", D(-1)); mark(page, "kan", "none"); page.select_option("#f_judge", "keep"); save(page)
    c2, q = r.ctx(390, 844, is_mobile=True, has_touch=True); Q = lambda: q.inner_text("body"); login(q, B, "jiro", PW); check("担当のホーム", "きょう" in q.inner_text("h1") and "お客様" not in q.inner_text("nav.tabs")); check("担当が開けない画面は 403", [p for p in ("clients", "client&id=" + k1, "report", "csv&t=recs", "import", "users", "settings", "stats", "permits", "tank_edit&id=" + t1, "client_end&id=" + k1, "export&id=" + k1, f"rec_edit&tank={t1}&k=i11", "print&f=book") if q.goto(B + "?p=" + p).status != 403], []); q.goto(B + f"?p=tank&id={t2}"); own = page.goto(B + "?p=recs") and re.search(r"p=rec_edit&amp;id=(\d+)", page.content())[1]; check("事務が入れた記録は直せない", q.goto(B + f"?p=rec_edit&id={own}").status, 403)
    q.goto(B + f"?p=rec_edit&tank={t1}&k=mainte"); mark(q, "shoudoku", "adj"); q.select_option("#f_judge", "keep"); save(q); check("担当が記録を入れられる", "保守点検を保存しました" in Q()); q.goto(B + f"?p=tank&id={t1}"); mine = re.search(r"p=rec_edit&amp;id=(\d+)", q.content())[1]; q.goto(B + f"?p=rec_edit&id={mine}"); check("担当には取り消しが出ない・送っても断る", (q.locator("button[name=void]").count(), raw(B + f"?p=rec_edit&id={mine}", {**hidden(q, "form[data-once]"), "void": "1", "void_why": "x"}, {"Cookie": cookies(c2, "/b/")})[0]), (0, 403)); check("スマホ幅 記録", no_overflow(q))
    print("■ 入り直し・停止"); q.goto(B + f"?p=rec_edit&tank={t1}&k=extra"); q.fill("#f_findings", "書きかけの文"); q.select_option("#f_judge", "keep"); page.goto(B + "?p=users"); press(page.locator("tr", has_text="担当 jiro").locator("a")); page.fill("#pass", PW + "-new"); press(page.locator("form button.btn", has_text="保存する")); save(q); check("合言葉を変えると、開いたままの画面は入り直しになる", q.locator("#pass").count(), 1); q.fill("#login", "jiro"); q.fill("#pass", PW + "-new"); press(q.locator("button[name=enter]")); check("書きかけが戻る・まだ保存していない", (q.input_value("#f_findings"), "まだ保存していません" in Q()), ("書きかけの文", True)); save(q); check("戻した内容を保存できる", "保存しました" in Q())
    c3, s = r.ctx(); login(s, B, "saburo", PW); page.goto(B + "?p=users"); press(page.locator("tr", has_text="担当 saburo").locator("a")); page.uncheck("input[name=active]"); press(page.locator("form button.btn", has_text="保存する")); s.goto(B + "?p=tanks"); check("停止した人は、次の操作から入れない", s.locator("#pass").count(), 1); page.goto(B + "?p=users"); press(page.locator("tr", has_text="試験 boss").locator("a")); page.select_option("#role", "tech"); press(page.locator("form button.btn", has_text="保存する")); check("最後の事務の人は外せない", "ほかにいません" in T())
    p2 = ctx.new_page(); first_user(p2, C, "setup-c", "boss", PW); make_client(p2, C, "Cのお客様"); page.goto(B + "?p=clients"); check("同じサーバーの2社が混ざらない", ("Cのお客様" in T(), "Bのお客様" in T()), (False, True)); cb = cookies(ctx, "/b/"); check("別の会社の印では入れない", "ログイン" in raw(C + "?p=clients", None, {"Cookie": cb})[2])
    print("■ 契約の終わり"); keep = {k: csv(page, B + f"?p=csv&t={k}&client={k2}") for k in ("tanks", "recs", "clients")}; page.goto(B + f"?p=client_end&id={k1}"); check("先に受け持ちを終える", page.locator("button[name=erase]").count(), 0); press(page.locator("button[name=end]")); check("保存の期間の中の記録を知らせる", "保存しておく期間の中の記録" in T())
    with page.expect_download() as d:
        page.locator("a", has_text="まとめて ZIP").click()
    z = zipfile.ZipFile(d.value.path()); check("ZIP が開ける・その相手の分だけ", (z.testzip(), "Bのお客様" in z.read("お客様.csv").decode("utf-8-sig"), "残る" in "".join(z.read(x).decode("utf-8-sig") for x in z.namelist() if x.endswith(".csv"))), (None, True, False)); page.fill("#nm", "Bのお客様"); page.check("input[name=sure]"); press(page.locator("button[name=erase]")); check("保存の印が無ければ消さない", "何も消していません" in T()); page.fill("#nm", "Bのお客様"); page.check("input[name=sure]"); page.check("input[name=kept]"); press(page.locator("button[name=erase]")); check("その相手の分だけを消せる", "消しました" in T() and page.goto(B + f"?p=tank&id={t1}").status == 404); check("ほかのお客様の記録は変わらない", {k: csv(page, B + f"?p=csv&t={k}&client={k2}") for k in keep}, keep)
    print("■ 偽の送信・回数の上限"); check("印の無い送信を断る", raw(B + "?p=settings", {"mainte": "5"}, {"Cookie": cookies(ctx, "/b/")})[0], 400); check("外から設定とデータが読めない作り（.htaccess）", "Require all denied" in (ROOT / "public/.htaccess").read_text() and (ROOT / "outputs/local/b/kjoukasou_data/.htaccess").is_file())
    res = at_once(P + "/c/kjoukasou-mascot.png", [lambda: raw(C + "?p=login", {"login": "boss", "pass": "bad", "enter": "1"})[0]] * 40); check("ログインの間違いは、40本を同時に送っても10回まで", (res.count(200), res.count(429)), (10, 30)); check("止まっているあいだは、正しい合言葉でも入れない", raw(C + "?p=login", {"login": "boss", "pass": PW, "enter": "1"})[0], 429); check("もう入っている人は、そのまま使える", "Cのお客様" in (p2.goto(C + "?p=clients") and p2.inner_text("body"))); res = at_once(P + "/c/kjoukasou-mascot.png", [lambda: mcp(C, "bad", "summary")[0]] * 20); check("AI の窓口も10回まで", (res.count(401), res.count(429)), (10, 10))
    D3 = P + "/d/kjoukasou.php"; res = at_once(P + "/d/kjoukasou-mascot.png", [lambda: raw(D3)[0]] * 12); check("初めての日に、12人が同時に開いても壊れない", set(res), {200}); res = at_once(P + "/d/kjoukasou-mascot.png", [(lambda i: lambda: raw(D3 + "?p=login", {"setup": "setup-d", "name": "人", "login": f"hito{i}", "pass": PW, "enter": "1"})[0])(i) for i in range(6)]); check("最初の人の登録を同時に送っても、1人だけ", (res.count(302), 500 in res), (1, False))


# ---------------------------------------------------------------- デモ
def part_demo_pc(r, P):
    U = P + "/kjoukasou.php"; ctx, page = r.ctx(); T = lambda: page.inner_text("body"); print("■ デモ（PC の画面）")
    for name, q in {"home": "", "clients": "?p=clients", "client": "?p=client&id=1", "client_end": "?p=client_end&id=5", "tanks": "?p=tanks", "tank": "?p=tank&id=1", "tank_edit": "?p=tank_edit&id=1", "mainte": "?p=rec_edit&tank=1&k=mainte", "clean": "?p=rec_edit&tank=1&k=clean", "i11": "?p=rec_edit&tank=1&k=i11", "plan": "?p=plan", "due": "?p=due", "recs": "?p=recs", "finds": "?p=finds&all=1", "find": "?p=find_edit&id=1", "stats": "?p=stats", "report": "?p=report&client=1", "permits": "?p=permits", "users": "?p=users", "import": "?p=import", "settings": "?p=settings", "rules": "?p=rules"}.items():
        s = page.goto(U + q); check(f"開く {name}", s.status == 200 and whole(page)); page.screenshot(path=str(SHOTS / f"{name}.png"), full_page=True)
    check("デモは noindex を付けない", (page.locator("meta[name=robots]").count(), page.goto(U).headers.get("x-robots-tag")), (0, None)); t = T() + (page.goto(U + "?p=due") and T()) + (page.goto(U + "?p=finds") and T()); check("見本に、過ぎた・近い・未確認・返事待ち・届出・下書きの例がある", [w for w in ("過ぎた", "あと", "未確認", "返事待ち", "届出・報告", "AI の下書き", "渡していない") if w not in t], []); check("デモでは AI の窓口は閉じている", mcp(U, "x", "summary")[0], 404); check("デモでは人を足せない", page.goto(U + "?p=user_edit").status, 404)
    page.goto(U); press(page.locator("a", has_text="報告書のまとめ")); press(page.locator("button[name=adopt]")); check("AI の下書きを、確かめて報告書に入れられる", "下書きを確かめて" in T() and "送風機" in page.input_value("#cm")); page.goto(U + "?p=rec_edit&tank=2&k=mainte"); mark(page, "kan", "none"); page.select_option("#f_judge", "keep"); save(page); check("デモで記録を保存できる", "保守点検を保存しました" in T())
    page.goto(U); press(page.locator("button[value=tech]")); check("担当の画面に切り替えられる", "きょう" in page.inner_text("h1") and page.goto(U + "?p=clients").status == 403); page.goto(U); page.screenshot(path=str(SHOTS / "home_tech.png"), full_page=True)


def part_demo_paper(r, P):
    U = P + "/kjoukasou.php"; ctx, page = r.ctx(); T = lambda: page.inner_text("body"); print("■ デモ（説明のページ・印刷・スマホ）"); page.goto(P + "/"); ld = json.loads(page.locator('script[type="application/ld+json"]').inner_text()); check("JSON-LD", sorted(x["@type"] for x in ld["@graph"]), ["BreadcrumbList", "FAQPage", "SoftwareApplication", "WebPage"])
    check("説明のページ", "浄化槽管理台帳" in page.title() and "無料" not in T() and not re.search(r"\d円", T()) and "証明でもありません" in T()); page.screenshot(path=str(SHOTS / "lp.png"), full_page=True); page.goto(U + "?p=recs&k=clean"); kc = re.search(r"f=rec&amp;id=(\d+)", page.content())[1]; page.goto(U + "?p=tank&id=1"); ks = re.findall(r"f=rec&amp;id=(\d+)", page.content()); page.goto(U + "?p=report&client=1"); q = page.locator("a[href*='f=report']").get_attribute("href").split("?p=print&")[1]
    for name, q in {"kiroku": f"f=rec&id={ks[0]}", "seisou": f"f=rec&id={kc}", "houkoku": re.sub(r"from=[\d-]+", f"from={D(-400)}", q), "rireki": "f=tank&id=1", "youshi": "f=sheet&id=1", "yotei": "f=plan", "chobo": "f=book&y=" + D(-365)[:4]}.items():
        s = page.goto(U + "?p=print&" + q); t = T(); check(f"印刷 {name}（断りが付き、お客様の電話と社内のメモが出ない）", s.status == 200 and whole(page) and "証明でも" in t and "000-1111" not in t and "鍵は" not in t); page.screenshot(path=str(PRINT / f"{name}.png"), full_page=True); page.pdf(path=str(PRINT / f"{name}.pdf"), prefer_css_page_size=True)
    c2, p2 = r.ctx(); p2.goto(U + "?p=client_edit"); p2.fill("#f_name", "ほかの訪問者"); save(p2); page.goto(U + "?p=clients"); check("訪問者ごとに別のデータ", "ほかの訪問者" in T(), False)
    c3, m = r.ctx(390, 844, is_mobile=True, has_touch=True, device_scale_factor=2)
    for name, q in {"home": "", "tanks": "?p=tanks", "tank": "?p=tank&id=1", "mainte": "?p=rec_edit&tank=1&k=mainte", "clean": "?p=rec_edit&tank=1&k=clean", "i11": "?p=rec_edit&tank=1&k=i11", "plan": "?p=plan", "recs": "?p=recs", "finds": "?p=finds", "find": "?p=find_edit&id=1", "report": "?p=report&client=1", "due": "?p=due", "stats": "?p=stats", "client_end": "?p=client_end&id=5", "tank_edit": "?p=tank_edit&id=1", "permits": "?p=permits", "rules": "?p=rules"}.items():
        m.goto(U + q); check(f"スマホ幅 {name}", no_overflow(m)); m.screenshot(path=str(SHOTS / f"mobile_{name}.png"), full_page=True)
    check("選ぶボタンは、指で押せる大きさ", m.goto(U + "?p=rec_edit&tank=1&k=mainte") and min(m.locator(".seg label span").evaluate_all("a => a.map(x => x.getBoundingClientRect().height)")) >= 40); m.goto(P + "/"); check("スマホ幅 説明のページ", no_overflow(m))


(PRINT / "dummy.pdf").write_bytes(b"%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n")
PARTS = {"work": (part_work, "plain"), "role": (part_role, "plain"), "demo_pc": (part_demo_pc, "demo"), "demo_paper": (part_demo_paper, "demo")}
if A.part:
    f, k = PARTS[A.part]; png = getattr(A, k).rstrip("/") + ("/a" if k == "plain" else "") + "/kjoukasou-mascot.png"
    # php -S は、接続の取り合いに負けた働き手が次の接続まで待つことがある（製品ではなく試験用サーバーの癖）。画像を取り続けて起こす
    threading.Thread(target=lambda: [raw(png) for _ in iter(lambda: time.sleep(0.4), 1)], daemon=True).start()
    with sync_playwright() as p:
        run = Run(p)
        try:
            f(run, getattr(A, k).rstrip("/"))
        except Exception as e:  # noqa: BLE001 途中で止まったら NG に数える
            errors.append(f"途中で止まった：{type(e).__name__} {str(e)[:600]}")
        run.br.close()
    print(f"@@{n[0]} {json.dumps(errors, ensure_ascii=False)}", flush=True); os._exit(1 if errors else 0)
t0 = time.time(); go = [k for k, v in PARTS.items() if getattr(A, v[1])]; url = [x for k in ("plain", "demo") if getattr(A, k) for x in (f"--{k}", getattr(A, k))]
ps = {k: subprocess.Popen([sys.executable, __file__, "--part", k, *url], stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True) for k in go}; total, bad = 0, []
for k, x in ps.items():
    o = x.communicate()[0]; m = re.search(r"^@@(\d+) (.*)$", o, re.M); print(f"===== {k}\n" + re.sub(r"^@@.*\n?", "", o, flags=re.M))
    if m:
        total += int(m[1]); bad += [f"{k}: {e}" for e in json.loads(m[2])]
    else:
        bad.append(f"{k}: 結果が出なかった")
print(f"{'NG ' + str(len(bad)) if bad else 'OK'}（{total} 件・{time.time() - t0:.0f}秒）")
for e in bad:
    print("  NG:", e)
sys.exit(1 if bad else 0)
