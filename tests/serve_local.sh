#!/usr/bin/env bash
# 手元で画面を試す: tests/serve_local.sh ポート [demo]
# ポートは決める前に ss -ltn で空きを確かめる。常駐させない。試験が終わったら止める。
# outputs/local/（demo は outputs/local_demo/）に public の写し（リンク）と試験用の設定を置いて php -S で開く。
# 普通のほうは a/・b/・c/・d/ の4つを同じホストに置き、2社分を置いてもログインが混ざらないこと、試す回数の上限、停止した人が止まることを並べて試せるようにする。
set -euo pipefail
cd "$(dirname "$0")/.."
port=${1:?ポート}; base=outputs/local${2:+_$2}; rm -rf "$base"
put() { mkdir -p "$1"; for f in kjoukasou.php kjoukasou_lib.php kjoukasou_core.php kjoukasou_rec.php kjoukasou_seido.php kjoukasou_print.php kjoukasou-mascot.png; do ln -sf "$PWD/public/$f" "$1/$f"; done; }
if [ "${2:-}" = demo ] && [ -d demo ]; then   # 配布の zip には demo/ が無い
  put "$base"; ln -sfn "$PWD/demo/demo_seed" "$base/demo_seed"; ln -sf "$PWD/demo/index.php" "$base/index.php"; ln -sf "$PWD/demo/kjoukasou_config.php" "$base/kjoukasou_config.php"
  [ -f outputs/kjoukasou-ogp.png ] && ln -sf "$PWD/outputs/kjoukasou-ogp.png" "$base/kjoukasou-ogp.png"
else
  for x in a b c d; do put "$base/$x"; printf "<?php\ndefine('JK_API_TOKEN', 'testtoken-$x');\ndefine('JK_SETUP_PASS', 'setup-$x');\ndefine('JK_ORG_NAME', '試験浄化槽株式会社 $x');\ndefine('JK_ORG_NOTE', '保守点検業の登録 見本第1号');\n" > "$base/$x/kjoukasou_config.php"; done
fi
PHP_CLI_SERVER_WORKERS=8 exec php -d upload_max_filesize=16M -d post_max_size=40M -S 127.0.0.1:$port -t "$base"
