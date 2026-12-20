#!/usr/bin/env bash
set -Eeuo pipefail

[[ $EUID -eq 0 ]] || { echo "请使用 sudo bash update.sh 运行" >&2; exit 1; }
ROOT="$(cd "$(dirname "$0")" && pwd)"
CODE=/opt/my-nodes-manager
PUB=$CODE/public
CFG=/etc/my-nodes-manager/config.json
BACKUP_ROOT=/var/backups/my-nodes-manager/updates
fail(){ echo "更新失败：$*" >&2; exit 1; }

[[ -f "$ROOT/index.php" && -f "$ROOT/api.php" && -d "$ROOT/app" && -d "$ROOT/python" ]] || fail "当前目录不是完整的 My-Nodes-Manager Git 工作目录。"
[[ -d "$CODE" && -d "$PUB" && -r "$CFG" ]] || fail "未检测到完整安装；请先确认 /opt/my-nodes-manager 和配置文件。"
[[ -x "$CODE/venv/bin/python" ]] || fail "项目 Python 虚拟环境不存在：$CODE/venv/bin/python"
command -v php >/dev/null 2>&1 || fail "未找到 PHP CLI。"

STAMP="$(date +%Y%m%d-%H%M%S)"
BACKUP="$BACKUP_ROOT/$STAMP"
install -d -m 0700 "$BACKUP"
cp -a "$CODE/app" "$BACKUP/app"
cp -a "$CODE/python" "$BACKUP/python"
cp -a "$PUB/index.php" "$BACKUP/index.php"
cp -a "$PUB/api.php" "$BACKUP/api.php"

rollback(){
  status=$?
  if [[ $status -ne 0 ]]; then
    echo "检测到更新或检查失败，正在恢复更新前程序文件……" >&2
    rm -rf "$CODE/app" "$CODE/python"
    cp -a "$BACKUP/app" "$CODE/app"
    cp -a "$BACKUP/python" "$CODE/python"
    install -m 0644 "$BACKUP/index.php" "$PUB/index.php"
    install -m 0644 "$BACKUP/api.php" "$PUB/api.php"
    chown -R root:root "$CODE/app" "$CODE/python" "$PUB/index.php" "$PUB/api.php"
    echo "已恢复旧程序；配置、节点文件和虚拟环境未被修改。备份：$BACKUP" >&2
  fi
  exit "$status"
}
trap rollback ERR

rm -rf "$CODE/app" "$CODE/python"
install -d -m 0755 "$CODE/app" "$CODE/python"
cp -a "$ROOT/app/." "$CODE/app/"
cp -a "$ROOT/python/." "$CODE/python/"
install -m 0644 "$ROOT/index.php" "$PUB/index.php"
install -m 0644 "$ROOT/api.php" "$PUB/api.php"
chown -R root:root "$CODE/app" "$CODE/python" "$PUB/index.php" "$PUB/api.php"
find "$CODE/app" "$CODE/python" -type d -exec chmod 0755 {} +
find "$CODE/app" "$CODE/python" -type f -exec chmod 0644 {} +

php -l "$PUB/index.php"
php -l "$PUB/api.php"
"$CODE/venv/bin/python" -m py_compile "$CODE/python/converter.py"
"$CODE/venv/bin/python" -m unittest discover -s "$ROOT/tests" -v

trap - ERR
echo "更新成功。"
echo "Git 工作目录：$ROOT"
echo "部署目录：$CODE"
echo "备份目录：$BACKUP"
echo "配置、节点文件和 Python 虚拟环境均已保留；无需重启 Apache。"
