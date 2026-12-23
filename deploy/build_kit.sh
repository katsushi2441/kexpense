#!/usr/bin/env bash
# 配布用の zip（kappstore で売るもの）を作る（2026-12-10）。
#   outputs/kexpense-kit-YYYYMMDD.zip  … app/（vendor は本番用だけ・画面の css と js 入り）・INSTALL.md・LICENSE
# .env・データベース・ログ・テストは入れない。composer は Docker の composer:2 で動かす（PHP 8.3 に固定した platform のまま）。
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
STAMP=$(date +%Y%m%d)
WORK=$(mktemp -d)
KIT="$WORK/kexpense"
mkdir -p "$KIT" "$ROOT/outputs"
rsync -a --exclude '.env' --exclude 'vendor' --exclude 'node_modules' --exclude 'tests' --exclude '.git' \
  --exclude 'storage/app/private/*' --exclude 'storage/logs/*' --exclude 'storage/framework/sessions/*' --exclude 'storage/framework/cache/data/*' \
  --exclude 'storage/framework/views/*' --exclude 'database/*.sqlite' --exclude 'database/*.sqlite.new' \
  --exclude 'bootstrap/cache/*.php' --exclude 'CLAUDE.md' --exclude 'AGENTS.md' --exclude '.phpunit*' --exclude 'phpunit.xml' \
  "$ROOT/app/" "$KIT/app/"
docker run --rm -u "$(id -u)" -e HOME=/tmp -e COMPOSER_HOME=/tmp/composer -v "$KIT/app:/app" -w /app composer:2 \
  composer install --no-dev --optimize-autoloader --no-interaction --no-progress --quiet --no-scripts
docker run --rm -u "$(id -u)" -e HOME=/tmp -v "$KIT/app:/app" -w /app composer:2 php artisan package:discover --ansi >/dev/null
rm -f "$KIT/app/bootstrap/cache/"*.php
cp "$ROOT/INSTALL.md" "$ROOT/LICENSE" "$KIT/"; mkdir -p "$KIT/mcp"
# AI の入口の SSH の中継は当社の置き場所を外して入れる（接続先は同じフォルダの kexpense_mcp.env から読む）
sed -e "s#'/home/kojima/work/aixec/.env'#__DIR__ . '/kexpense_mcp.env'#" -e "s#'/home/users/1/exbridge/bin/php'#'php'#" -e "s#aixec/.env#kexpense_mcp.env#g" \
  -e "s#/home/kojima/work/kexpense/mcp/#/path/to/#" "$ROOT/mcp/kexpense_mcp_ssh.php" > "$KIT/mcp/kexpense_mcp_ssh.php"
printf '# kexpense_mcp_ssh.php が読む接続先（このファイルは 600 にする）\nHETEML_SSH_HOST=server.example.co.jp\nHETEML_SSH_PORT=22\nHETEML_SSH_USER=user\nHETEML_SSH_PASS=\n' > "$KIT/mcp/kexpense_mcp.env.example"
! grep -n -E 'kojima|exbridge/bin' "$KIT/mcp/kexpense_mcp_ssh.php"
OUT="$ROOT/outputs/kexpense-kit-$STAMP.zip"
rm -f "$OUT"; (cd "$WORK" && zip -qr "$OUT" kexpense)
rm -rf "$WORK"
ls -la "$OUT"; unzip -l "$OUT" | tail -1
