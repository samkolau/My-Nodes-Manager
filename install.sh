#!/usr/bin/env bash
set -Eeuo pipefail

[[ $EUID -eq 0 ]] || { echo "请使用 sudo bash install.sh 运行"; exit 1; }

APP_DIR="/var/www/html/my-nodes-manager"
CODE_DIR="/opt/my-nodes-manager"
CONFIG_DIR="/etc/my-nodes-manager"
CONFIG_FILE="$CONFIG_DIR/config.json"

command -v php >/dev/null || { echo "缺少 PHP，请先安装 PHP 8.1+ 及 CLI"; exit 1; }
command -v python3 >/dev/null || { echo "缺少 Python 3"; exit 1; }
php -r 'exit(version_compare(PHP_VERSION, "8.1.0", ">=") ? 0 : 1);' || { echo "需要 PHP 8.1+"; exit 1; }

echo "=== My-Nodes-Manager 安装 ==="
read -r -p "网站根目录 [/var/www/html]: " WEB_ROOT
WEB_ROOT=${WEB_ROOT:-/var/www/html}
WEB_ROOT="$(realpath -m "$WEB_ROOT")"
[[ -d "$WEB_ROOT" ]] || { echo "网站根目录不存在：$WEB_ROOT"; exit 1; }

read -r -p "管理后台目录名 [my-nodes-manager]: " APP_WEB_DIR
APP_WEB_DIR=${APP_WEB_DIR:-my-nodes-manager}
read -r -p "节点文件相对目录 [nodes10086]: " NODE_DIR
NODE_DIR=${NODE_DIR:-nodes10086}
read -r -p "节点文件名 [nodes]: " NODE_FILE
NODE_FILE=${NODE_FILE:-nodes}
read -r -p "管理员用户名 [admin]: " ADMIN_USER
ADMIN_USER=${ADMIN_USER:-admin}
read -r -s -p "设置管理员密码（至少 12 位）: " ADMIN_PASS; echo
[[ ${#ADMIN_PASS} -ge 12 ]] || { echo "密码至少需要 12 位"; exit 1; }

valid_rel() { [[ "$1" != /* && "$1" != *".."* && "$1" =~ ^[A-Za-z0-9._/-]+$ ]]; }
valid_rel "$APP_WEB_DIR" && valid_rel "$NODE_DIR" && [[ "$NODE_FILE" =~ ^[A-Za-z0-9._-]+$ ]] || { echo "目录或文件名不合法"; exit 1; }

APP_DIR="$WEB_ROOT/$APP_WEB_DIR"
WEB_USER="www-data"
if ! id "$WEB_USER" >/dev/null 2>&1; then
  if id nginx >/dev/null 2>&1; then WEB_USER="nginx"; else WEB_USER="apache"; fi
fi
id "$WEB_USER" >/dev/null 2>&1 || { echo "无法识别 PHP-FPM/Apache 运行用户，请检查 www-data/nginx/apache"; exit 1; }
NODE_PATH="$WEB_ROOT/$NODE_DIR/$NODE_FILE"
[[ ! -e "$CONFIG_FILE" ]] || { echo "检测到已有配置：$CONFIG_FILE；为避免覆盖，请先备份或使用升级流程"; exit 1; }
[[ ! -e "$APP_DIR/index.php" ]] || { echo "管理目录已存在：$APP_DIR；请更换目录或先备份"; exit 1; }
mkdir -p "$APP_DIR" "$CODE_DIR" "$WEB_ROOT/$NODE_DIR" "$CONFIG_DIR" "$(dirname "$NODE_PATH")" /var/backups/my-nodes-manager
[[ ! -e "$NODE_PATH" ]] || { echo "目标节点文件已存在，安装中止以免覆盖：$NODE_PATH"; exit 1; }

echo "正在安装 Python 依赖..."
python3 -m venv "$CODE_DIR/venv"
"$CODE_DIR/venv/bin/pip" install --disable-pip-version-check -r "$(dirname "$0")/requirements.txt"

install -m 0644 "$(dirname "$0")/index.php" "$APP_DIR/index.php"
install -m 0644 "$(dirname "$0")/api.php" "$APP_DIR/api.php"
cp -a "$(dirname "$0")/app" "$CODE_DIR/"
cp -a "$(dirname "$0")/python" "$CODE_DIR/"
chown -R root:root "$CODE_DIR"
find "$CODE_DIR/app" "$CODE_DIR/python" -type d -exec chmod 0755 {} +
find "$CODE_DIR/app" "$CODE_DIR/python" -type f -exec chmod 0644 {} +
printf 'proxies: []\n' > "$NODE_PATH"

HASH="$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' "$ADMIN_PASS")"
export WEB_ROOT APP_WEB_DIR NODE_DIR NODE_FILE NODE_PATH ADMIN_USER HASH
python3 - <<'PY'
import json, os, secrets
cfg = {
  "web_root": os.environ["WEB_ROOT"],
  "app_web_dir": os.environ["APP_WEB_DIR"],
  "nodes_relative_dir": os.environ["NODE_DIR"],
  "nodes_filename": os.environ["NODE_FILE"],
  "nodes_absolute_path": os.environ["NODE_PATH"],
  "admin_username": os.environ["ADMIN_USER"],
  "admin_password_hash": os.environ["HASH"],
  "session_name": "MYNODESSESSID",
  "python": os.path.join("/opt/my-nodes-manager", "venv", "bin", "python"),
  "csrf_secret": secrets.token_urlsafe(48),
  "download_enabled": True
}
with open("/etc/my-nodes-manager/config.json", "w") as f:
    json.dump(cfg, f, ensure_ascii=False, indent=2)
    f.write("\n")
PY
chown -R "$WEB_USER":"$WEB_USER" "$APP_DIR" "$WEB_ROOT/$NODE_DIR"
chown root:"$WEB_USER" "$CONFIG_DIR" "$CONFIG_FILE"
chown root:"$WEB_USER" /var/backups/my-nodes-manager
chmod 0770 /var/backups/my-nodes-manager
chmod 0770 "$CONFIG_DIR"
chmod 0640 "$CONFIG_FILE"
chmod 0660 "$NODE_PATH"

echo
echo "安装完成。管理地址：/$APP_WEB_DIR/"
echo "节点下载地址：/$NODE_DIR/$NODE_FILE"
echo "内部程序：$CODE_DIR（不在网站根目录内）"
echo "配置文件：$CONFIG_FILE"
echo "请为 Apache/Nginx 配置 HTTPS。节点下载文件是公开的，任何获得 URL 的人均可读取。"
