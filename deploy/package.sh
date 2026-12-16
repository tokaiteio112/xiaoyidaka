#!/usr/bin/env bash
# =============================================================
# 打包部署文件（在本地开发机上跑）
#
#   bash deploy/package.sh            # 输出 deploy/dist/checkin-YYYYmmdd-HHMM.tar.gz
#
# 产物结构：
#   checkin-*/
#   ├── server/      后端 + 已构建的 public/h5、public/manage（不含 runtime 缓存、不含本地上传测试文件）
#   ├── database/    schema.sql
#   ├── deploy/      nginx.conf / install.sh / .env.production.example
#   └── docs/        宝塔部署指南
# =============================================================
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

STAMP="$(date +%Y%m%d-%H%M)"
NAME="checkin-$STAMP"
OUT="deploy/dist"
mkdir -p "$OUT"

echo "==> 检查前端构建产物"
for app in h5 manage; do
  [ -f "server/public/$app/index.html" ] || {
    echo "  ✗ 缺少 server/public/$app/index.html"
    echo "    请先在 web/$app 下执行 npm run build"
    exit 1
  }
done
echo "  ✓ h5 / manage 构建产物存在"

# Windows 上编辑过的脚本会带 CRLF，Linux 的 bash 会把 \r 当成命令的一部分，
# 报「无效的选项名」直接跑不起来。打包前统一转成 LF。
echo "==> 统一换行符为 LF"
for f in deploy/*.sh deploy/*.conf deploy/*.md deploy/*.example; do
  [ -f "$f" ] || continue
  if [ "$(tr -d -c '\r' < "$f" | wc -c)" != "0" ]; then
    sed -i 's/\r$//' "$f"
    echo "  · 已修正 $(basename "$f")"
  fi
done

echo "==> 打包 $NAME.tar.gz"
tar czf "$OUT/$NAME.tar.gz" \
  --transform "s,^,$NAME/," \
  --exclude='server/runtime/*' \
  --exclude='server/public/uploads/*' \
  --exclude='server/.env' \
  --exclude='server/.phpunit.cache' \
  --exclude='*.log' \
  server/app \
  server/config \
  server/route \
  server/extend \
  server/vendor \
  server/view \
  server/public/index.php \
  server/public/router.php \
  server/public/h5 \
  server/public/manage \
  server/think \
  server/composer.json \
  server/composer.lock \
  database \
  docs/04-宝塔部署指南.md \
  deploy/README.md \
  deploy/nginx.conf \
  deploy/install.sh \
  deploy/.env.production.example

SIZE=$(du -h "$OUT/$NAME.tar.gz" | cut -f1)
echo "  ✓ $OUT/$NAME.tar.gz  ($SIZE)"
echo
echo "  上传到服务器后："
echo "    tar xzf $NAME.tar.gz -C /www/wwwroot/"
echo "    mv /www/wwwroot/$NAME /www/wwwroot/你的域名"
