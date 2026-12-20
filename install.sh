#!/usr/bin/env bash
set -Eeuo pipefail
[[ $EUID -eq 0 ]] || { echo "请使用 sudo bash install.sh 运行"; exit 1; }
CODE_DIR="/opt/my-nodes-manager"
PUBLIC_DIR="$CODE_DIR/public"
CONFIG_DIR="/etc/my-nodes-manager"
CONFIG_FILE="$CONFIG_DIR/config.json"
BACKUP_DIR="/var/backups/my-nodes-manager"
command -v php >/dev/null || { echo "缺少 PHP CLI"; exit 1; }
command -v python3 >/dev/null || { echo "缺少 Python 3"; exit 1; }
php -r 'exit(version_compare(PHP_VERSION, "8.1.0", ">=") ? 0 : 1);' || { echo "需要 PHP 8.1+"; exit 1; }

echo "=== My-Nodes-Manager 安装（网站根目录只放节点文件）==="
read -r -p "网站根目录 [/var/www/html]: " WEB_ROOT
WEB_ROOT="$(realpath -m "${WEB_ROOT:-/var/www/html}")"
[[ -d "$WEB_ROOT" ]] || { echo "网站根目录不存在：$WEB_ROOT"; exit 1; }
read -r -p "管理后台 URL 路径名 [nodes-admin-10086]: " ADMIN_URL
ADMIN_URL="${ADMIN_URL:-nodes-admin-10086}"
read -r -p "节点文件相对目录 [nodes10086]: " NODE_DIR
NODE_DIR="${NODE_DIR:-nodes10086}"
read -r -p "节点文件名 [nodes]: " NODE_FILE
NODE_FILE="${NODE_FILE:-nodes}"
read -r -p "管理员用户名 [admin]: " ADMIN_USER
ADMIN_USER="${ADMIN_USER:-admin}"
read -r -s -p "设置管理员密码（至少 12 位）: " ADMIN_PASS; echo
[[ ${#ADMIN_PASS} -ge 12 ]] || { echo "密码至少需要 12 位"; exit 1; }
valid_rel() { [[ "$1" != /* && ! "$1" =~ (^|/)\.\.(/|$) && "$1" =~ ^[A-Za-z0-9._/-]+$ ]]; }
valid_rel "$ADMIN_URL" && valid_rel "$NODE_DIR" && [[ "$NODE_FILE" =~ ^[A-Za-z0-9._-]+$ ]] || { echo "路径或文件名不合法"; exit 1; }
[[ ! -e "$CONFIG_FILE" ]] || { echo "已有配置，拒绝覆盖：$CONFIG_FILE"; exit 1; }
[[ ! -e "$CODE_DIR" ]] || { echo "程序目录已存在，拒绝覆盖：$CODE_DIR"; exit 1; }
NODE_PATH="$WEB_ROOT/$NODE_DIR/$NODE_FILE"
[[ ! -e "$NODE_PATH" ]] || { echo "节点文件已存在，拒绝覆盖：$NODE_PATH"; exit 1; }
WEB_USER="www-data"
if ! id "$WEB_USER" >/dev/null 2>&1; then
  if id nginx >/dev/null 2>&1; then WEB_USER="nginx"; else WEB_USER="apache"; fi
fi
id "$WEB_USER" >/dev/null 2>&1 || { echo "无法识别 Web 运行用户"; exit 1; }

install -d -o root -g root -m 0755 "$CODE_DIR" "$PUBLIC_DIR" "$CODE_DIR/app" "$CODE_DIR/python"
install -d -o root -g "$WEB_USER" -m 0750 "$CONFIG_DIR"
install -d -o root -g "$WEB_USER" -m 0770 "$BACKUP_DIR"
install -d -o "$WEB_USER" -g "$WEB_USER" -m 0750 "$(dirname "$NODE_PATH")"
python3 -m venv "$CODE_DIR/venv"
"$CODE_DIR/venv/bin/pip" install --disable-pip-version-check -r "$(dirname "$0")/requirements.txt"
install -m 0644 "$(dirname "$0")/index.php" "$PUBLIC_DIR/index.php"
install -m 0644 "$(dirname "$0")/api.php" "$PUBLIC_DIR/api.php"
cp -a "$(dirname "$0")/app/." "$CODE_DIR/app/"
cp -a "$(dirname "$0")/python/." "$CODE_DIR/python/"
chown -R root:root "$CODE_DIR"
find "$CODE_DIR" -type d -exec chmod 0755 {} +
find "$CODE_DIR" -type f -exec chmod 0644 {} +
find "$CODE_DIR/venv/bin" -type f -exec chmod 0755 {} +
printf 'proxies: []\n' > "$NODE_PATH"
chown "$WEB_USER":"$WEB_USER" "$NODE_PATH"
chmod 0640 "$NODE_PATH"

HASH="$(php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT);' "$ADMIN_PASS")"
export WEB_ROOT ADMIN_URL NODE_DIR NODE_FILE ADMIN_USER HASH WEB_USER
python3 - <<'PY'
import json, os, secrets
cfg = {
 "web_root": os.environ["WEB_ROOT"],
 "admin_url": "/" + os.environ["ADMIN_URL"].strip("/") + "/",
 "nodes_relative_dir": os.environ["NODE_DIR"],
 "nodes_filename": os.environ["NODE_FILE"],
 "admin_username": os.environ["ADMIN_USER"],
 "admin_password_hash": os.environ["HASH"],
 "session_name": "MYNODESSESSID",
 "python": "/opt/my-nodes-manager/venv/bin/python",
 "csrf_secret": secrets.token_urlsafe(48)
}
with open("/etc/my-nodes-manager/config.json", "w") as f:
 json.dump(cfg, f, ensure_ascii=False, indent=2); f.write("\n")
PY
chown root:"$WEB_USER" "$CONFIG_FILE"
chmod 0640 "$CONFIG_FILE"
echo
echo "安装完成。"
echo "管理后台 URL：/$ADMIN_URL/"
echo "节点下载 URL：/$NODE_DIR/$NODE_FILE"
echo "程序和依赖：$CODE_DIR（网站根目录之外）"
echo "配置：$CONFIG_FILE（网站根目录之外）"
echo "备份：$BACKUP_DIR（网站根目录之外）"
echo "请按 docs/INSTALL.md 配置 Apache Alias 或 Nginx location，再重载 Web 服务。"
echo "注意：订阅文件是公开可读的，请使用 HTTPS。"
