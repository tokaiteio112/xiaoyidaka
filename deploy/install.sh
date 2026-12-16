#!/usr/bin/env bash
# =============================================================
# 小易打卡 · 宝塔一键部署脚本
#
# 在宝塔「终端」里以 root 执行：
#   cd /www/wwwroot/checkin.example.edu.cn
#   bash deploy/install.sh
#
# 脚本会交互式询问：域名、数据库、管理员账号。
# 可以重复执行（幂等）：已存在的 .env 会备份后重写，数据库导入前会确认。
# =============================================================
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
SERVER="$ROOT/server"
PHP_BIN="${PHP_BIN:-php}"

c() { printf '\033[%sm%s\033[0m\n' "$1" "$2"; }
info() { c '1;34' "==> $1"; }
ok()   { c '1;32' "  ✓ $1"; }
warn() { c '1;33' "  ! $1"; }
die()  { c '1;31' "  ✗ $1"; exit 1; }

ask() { # ask <变量名> <提示> <默认值>
  local __var=$1 __prompt=$2 __default=${3:-} __val
  if [ -n "$__default" ]; then
    read -rp "$__prompt [$__default]: " __val || true
    __val=${__val:-$__default}
  else
    read -rp "$__prompt: " __val || true
  fi
  printf -v "$__var" '%s' "$__val"
}

command -v "$PHP_BIN" >/dev/null 2>&1 || die "找不到 php 命令。宝塔默认在 /www/server/php/82/bin/php，可这样执行：
  PHP_BIN=/www/server/php/82/bin/php bash deploy/install.sh"

info "项目目录：$ROOT"
"$PHP_BIN" -r 'exit(version_compare(PHP_VERSION, "8.1.0", ">=") ? 0 : 1);' \
  || die "PHP 版本过低（当前 $("$PHP_BIN" -r 'echo PHP_VERSION;')），需要 8.1+"
ok "PHP $("$PHP_BIN" -r 'echo PHP_VERSION;')"

# ---------------------------------------------------------------
info "1/6 收集配置"
if [ -z "${SITE_DOMAIN:-}" ]; then
  ask SITE_DOMAIN "站点域名（不带协议，如 checkin.example.edu.cn）"
fi
ask DB_NAME    "数据库名" "yiban_checkin"
ask DB_USER    "数据库用户名" "$DB_NAME"
ask DB_PASS    "数据库密码"
ask DB_PORT    "数据库端口" "3306"
ask ADMIN_USER "后台管理员账号" "admin"
ask ADMIN_PASS "后台管理员密码（至少 6 位）"
ask ADMIN_NAME "管理员姓名" "系统管理员"

# .env 用 INI 语法解析：分号 ; 会被当成注释截断，所以密码统一用双引号包裹；
# 双引号本身无法安全转义，直接从密码里去掉
DB_PASS_ESC=${DB_PASS//\"/}
if [ "$DB_PASS_ESC" != "$DB_PASS" ]; then
  warn "数据库密码中的双引号已去除（.env 无法转义）"
fi

# ---------------------------------------------------------------
info "2/6 写入 server/.env"
ENV_FILE="$SERVER/.env"
if [ -f "$ENV_FILE" ]; then
  cp "$ENV_FILE" "$ENV_FILE.bak.$(date +%Y%m%d%H%M%S)"
  warn "已备份原 .env"
fi

cat > "$ENV_FILE" <<EOF
# 由 deploy/install.sh 生成于 $(date '+%Y-%m-%d %H:%M:%S')
APP_DEBUG = false
APP_TRACE = false
DEFAULT_LANG = zh-cn

DB_TYPE = mysql
DB_HOST = 127.0.0.1
DB_NAME = ${DB_NAME}
DB_USER = ${DB_USER}
DB_PASS = "${DB_PASS_ESC}"
DB_PORT = ${DB_PORT}
DB_CHARSET = utf8mb4

# 易班开放平台：留空则学生端显示「易班登录尚未开通」，
# 上线后也可在后台「打卡设置」里填写（数据库值优先）
YIBAN_APP_ID =
YIBAN_APP_SECRET =
YIBAN_CALLBACK = https://${SITE_DOMAIN}/api/auth/callback
YIBAN_STATION_URL =
YIBAN_SCHOOL_ID =
YIBAN_MOCK = false

UPLOAD_ROOT = uploads
EOF
# 属主给 www：PHP-FPM 以 www 运行，root 独占的 .env 它读不到（会 500）。
# 640 而不是 600：www 属于 www 组，可读；其他用户不可读，凭据不裸奔。
chown www:www "$ENV_FILE" 2>/dev/null || warn "chown .env 失败（非 root？），请手工 chown www:www $ENV_FILE"
chmod 640 "$ENV_FILE"
ok ".env 已写入（APP_DEBUG=false / YIBAN_MOCK=false）"

# ---------------------------------------------------------------
info "3/6 导入数据库结构"
SCHEMA="$ROOT/database/schema.sql"
[ -f "$SCHEMA" ] || die "找不到 $SCHEMA"

if ! command -v mysql >/dev/null 2>&1; then
  warn "找不到 mysql 命令，跳过导入。请在宝塔「数据库 → phpMyAdmin」中导入：$SCHEMA"
  warn "导入完成后再执行：cd $SERVER && $PHP_BIN think install:admin --password=... && $PHP_BIN think install:check"
else
  CREATED=$(mysql -h127.0.0.1 -P"$DB_PORT" -u"$DB_USER" -p"$DB_PASS" -N -e \
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB_NAME' AND table_name='sys_config';" 2>/dev/null || echo 0)

  if [ "$CREATED" = "1" ]; then
    warn "数据库 $DB_NAME 已存在 sys_config 表，跳过导入（如需重建请手工导入 $SCHEMA）"
  else
    # schema.sql 自带 CREATE DATABASE + USE，所以这里不指定库名
    mysql -h127.0.0.1 -P"$DB_PORT" -u"$DB_USER" -p"$DB_PASS" --default-character-set=utf8mb4 < "$SCHEMA" \
      || die "导入失败，请检查数据库账号权限（需要 CREATE DATABASE 权限）"
    ok "已导入 12 张表"
  fi
fi

# ---------------------------------------------------------------
info "4/6 目录权限"
mkdir -p "$SERVER/runtime" "$SERVER/public/uploads"
if chown -R www:www "$SERVER/runtime" "$SERVER/public/uploads" 2>/dev/null; then
  chmod -R 755 "$SERVER/runtime" "$SERVER/public/uploads"
  ok "runtime / public/uploads 已授权 www:www"
else
  warn "chown 失败（非 root？）。请手工执行："
  warn "  chown -R www:www $SERVER/runtime $SERVER/public/uploads"
fi

# ---------------------------------------------------------------
info "5/6 创建后台管理员"
cd "$SERVER"
# 注意：username 是位置参数，密码/姓名才是 --选项
"$PHP_BIN" think install:admin "$ADMIN_USER" \
  --password="$ADMIN_PASS" --name="$ADMIN_NAME" \
  || die "install:admin 执行失败"
ok "管理员 $ADMIN_USER 已就绪"

# ---------------------------------------------------------------
info "6/6 部署自检"
set +e
"$PHP_BIN" think install:check
CHECK=$?
set -e

echo
if [ $CHECK -eq 0 ]; then
  ok "部署完成"
else
  warn "自检存在失败项，请按上面提示处理后重跑：$PHP_BIN think install:check"
fi

cat <<EOF

  打卡端   https://${SITE_DOMAIN}/h5/
  管理后台 https://${SITE_DOMAIN}/manage/
  管理员   ${ADMIN_USER} / (你刚才设置的密码)

  还没做的两件事：
    1. 宝塔「网站 → 设置 → 配置文件」替换为 deploy/nginx.conf 的内容
    2. 宝塔「SSL」申请证书并开启「强制 HTTPS」

EOF
