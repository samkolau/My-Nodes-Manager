#!/usr/bin/env bash
set -Eeuo pipefail
[[ $EUID -eq 0 ]] || { echo "请使用 sudo bash install.sh 运行"; exit 1; }
ROOT="$(cd "$(dirname "$0")" && pwd)"
CODE=/opt/my-nodes-manager; PUB=$CODE/public; CFGDIR=/etc/my-nodes-manager; CFG=$CFGDIR/config.json
SITE=/etc/apache2/sites-available/my-nodes-manager.conf
ACMECONF=/etc/apache2/conf-available/my-nodes-manager-acme.conf
fail(){ echo "错误：$*" >&2; exit 1; }
valid_rel(){ [[ "$1" != /* && ! "$1" =~ (^|/)\.\.(/|$) && "$1" =~ ^[A-Za-z0-9._/-]+$ && "$1" != "." ]]; }
pubip(){ curl -4fsS --max-time 8 https://api.ipify.org 2>/dev/null || true; }
. /etc/os-release
[[ "$ID" == ubuntu || "$ID" == debian ]] || fail "仅支持 Ubuntu/Debian。"
export DEBIAN_FRONTEND=noninteractive
apt-get update
apt-get install -y apache2 libapache2-mod-php php-cli php-mbstring php-xml python3 python3-venv git curl ca-certificates openssl certbot
php -r 'exit(version_compare(PHP_VERSION,"8.1.0",">=")?0:1);' || fail "需要 PHP 8.1+。"
a2enmod alias rewrite ssl >/dev/null
systemctl enable --now apache2
echo "访问方式：1=域名 HTTPS，2=公网 IP + HTTP"
read -r -p "请选择 [1]: " MODE
[[ -n "$MODE" ]] || MODE=1
[[ "$MODE" == 1 || "$MODE" == 2 ]] || fail "选项无效。"
if [[ "$MODE" == 1 ]]; then
 read -r -p "访问域名: " DOMAIN
 [[ "$DOMAIN" =~ ^([A-Za-z0-9-]+\.)+[A-Za-z]{2,}$ ]] || fail "域名格式无效。"
else
 IP=$(pubip); [[ -n "$IP" ]] || IP=$(hostname -I | awk '{print $1}')
 echo "检测到 IPv4：$IP"
fi
read -r -p "Web 端口 [6661]: " PORT
[[ -n "$PORT" ]] || PORT=6661
[[ "$PORT" =~ ^[0-9]+$ ]] && ((PORT>0 && PORT<65536)) || fail "端口无效。"
[[ "$PORT" != 80 && "$PORT" != 443 ]] || fail "请使用独立端口。"
ss -H -ltn | awk '{print $4}' | grep -Eq "(:|\\])$PORT$" && fail "TCP $PORT 已被占用。"
read -r -p "网站根目录 [/var/www/html]: " WEBROOT
[[ -n "$WEBROOT" ]] || WEBROOT=/var/www/html
WEBROOT=$(realpath -m "$WEBROOT"); [[ -d "$WEBROOT" ]] || fail "网站根目录不存在。"
read -r -p "节点相对目录 [nodes]: " NODEDIR; [[ -n "$NODEDIR" ]] || NODEDIR=nodes
read -r -p "节点文件名 [nodes]: " NODEFILE; [[ -n "$NODEFILE" ]] || NODEFILE=nodes
valid_rel "$NODEDIR" && [[ "$NODEFILE" =~ ^[A-Za-z0-9._-]+$ ]] || fail "节点路径不合法。"
NODEPATH=$WEBROOT/$NODEDIR/$NODEFILE
[[ ! -e "$NODEPATH" ]] || fail "节点文件已存在，拒绝覆盖。"
[[ ! -e "$CFG" && ! -e "$CODE" && ! -e "$SITE" ]] || fail "已有安装或配置，拒绝覆盖。"
read -r -p "管理员用户名 [admin]: " USERNAME; [[ -n "$USERNAME" ]] || USERNAME=admin
read -r -s -p "管理员密码（至少 12 位）: " PASSWORD; echo
[[ $(printf %s "$PASSWORD" | wc -c) -ge 12 ]] || fail "密码至少 12 位。"
if [[ "$MODE" == 1 ]]; then
 SERVERIP=$(pubip); [[ -n "$SERVERIP" ]] || fail "无法检测本机公网 IPv4。"
 getent ahostsv4 "$DOMAIN" | awk '{print $1}' | grep -Fxq "$SERVERIP" || fail "域名 A 记录未指向本机公网 IPv4 $SERVERIP。"
fi
WEBUSER=www-data
install -d -o root -g root -m 0755 "$CODE" "$PUB" "$CODE/app" "$CODE/python"
install -d -o root -g "$WEBUSER" -m 0770 "$CFGDIR" /var/backups/my-nodes-manager
install -d -o "$WEBUSER" -g "$WEBUSER" -m 0750 "$(dirname "$NODEPATH")"
python3 -m venv "$CODE/venv"
"$CODE/venv/bin/pip" install --disable-pip-version-check -r "$ROOT/requirements.txt"
install -m 0644 "$ROOT/index.php" "$PUB/index.php"
install -m 0644 "$ROOT/api.php" "$PUB/api.php"
cp -a "$ROOT/app/." "$CODE/app/"; cp -a "$ROOT/python/." "$CODE/python/"
chown -R root:root "$CODE"; find "$CODE" -type d -exec chmod 0755 {} +; find "$CODE" -type f -exec chmod 0644 {} +; find "$CODE/venv/bin" -type f -exec chmod 0755 {} +
printf 'proxies: []\n' > "$NODEPATH"; chown "$WEBUSER:$WEBUSER" "$NODEPATH"; chmod 0640 "$NODEPATH"
HASH=$(php -r 'echo password_hash($argv[1],PASSWORD_DEFAULT);' "$PASSWORD")
INTERNAL=$(python3 -c 'import secrets; print("m"+secrets.token_urlsafe(24))')
export WEBROOT NODEDIR NODEFILE USERNAME HASH INTERNAL MODE PORT
python3 - <<'PY'
import json,os,secrets
c={"web_root":os.environ["WEBROOT"],"admin_url":"/_"+os.environ["INTERNAL"]+"/","admin_internal_id":os.environ["INTERNAL"],"nodes_relative_dir":os.environ["NODEDIR"],"nodes_filename":os.environ["NODEFILE"],"admin_username":os.environ["USERNAME"],"admin_password_hash":os.environ["HASH"],"session_name":"MYNODESSESSID","python":"/opt/my-nodes-manager/venv/bin/python","csrf_secret":secrets.token_urlsafe(48),"access_mode":"domain" if os.environ["MODE"]=="1" else "ip","web_port":int(os.environ["PORT"])}
with open("/etc/my-nodes-manager/config.json","w") as f: json.dump(c,f,ensure_ascii=False,indent=2); f.write("\n")
PY
chown root:$WEBUSER "$CFG"; chmod 0640 "$CFG"
CERT=""; KEY=""; CERTINFO=""
if [[ "$MODE" == 1 ]]; then
 for d in /etc/letsencrypt/live/*; do
  [[ -r "$d/fullchain.pem" && -r "$d/privkey.pem" ]] || continue
  if openssl x509 -in "$d/fullchain.pem" -noout -checkhost "$DOMAIN" >/dev/null 2>&1 && openssl x509 -in "$d/fullchain.pem" -noout -checkend 86400 >/dev/null 2>&1 && [[ "$(openssl x509 -in "$d/fullchain.pem" -pubkey -noout | openssl pkey -pubin -outform DER 2>/dev/null | sha256sum)" == "$(openssl pkey -in "$d/privkey.pem" -pubout -outform DER 2>/dev/null | sha256sum)" ]]; then CERT="$d/fullchain.pem"; KEY="$d/privkey.pem"; CERTINFO="复用 $d"; break; fi
 done
 if [[ -z "$CERT" ]]; then
  read -r -p "已有自定义证书 fullchain 路径（没有则回车自动申请）: " CERT
  if [[ -n "$CERT" ]]; then
   read -r -p "对应私钥路径: " KEY
   [[ -r "$CERT" && -r "$KEY" ]] || fail "证书或私钥不可读。"
   openssl x509 -in "$CERT" -noout -checkhost "$DOMAIN" >/dev/null 2>&1 || fail "证书不包含当前域名。"
   openssl x509 -in "$CERT" -noout -checkend 86400 >/dev/null 2>&1 || fail "现有证书已过期或即将过期。"
   [[ "$(openssl x509 -in "$CERT" -pubkey -noout | openssl pkey -pubin -outform DER 2>/dev/null | sha256sum)" == "$(openssl pkey -in "$KEY" -pubout -outform DER 2>/dev/null | sha256sum)" ]] || fail "证书与私钥不匹配。"
   CERTINFO="复用用户指定证书"
  else
   ACMEWEBROOT=/var/lib/my-nodes-manager-acme
   ALIASLINE=$(grep -RhsE '^[[:space:]]*Alias[[:space:]]+/.well-known/acme-challenge/' /etc/apache2/conf-enabled /etc/apache2/sites-enabled 2>/dev/null | head -n1 || true)
   if [[ -n "$ALIASLINE" ]]; then
    TARGET=$(sed -nE 's#^[[:space:]]*Alias[[:space:]]+/.well-known/acme-challenge/[[:space:]]+"?([^"]+)"?.*#\1#p' <<<"$ALIASLINE")
    if [[ "$TARGET" == */.well-known/acme-challenge/* ]]; then ACMEWEBROOT=$(sed 's#/.well-known/acme-challenge/.*##' <<<"$TARGET"); fi
   else
    install -d -o www-data -g www-data -m 0755 "$ACMEWEBROOT/.well-known/acme-challenge"
    cat > "$ACMECONF" <<EOF
Alias /.well-known/acme-challenge/ "$ACMEWEBROOT/.well-known/acme-challenge/"
<Directory "$ACMEWEBROOT/.well-known/acme-challenge/">
 Options None
 AllowOverride None
 Require all granted
</Directory>
EOF
    a2enconf my-nodes-manager-acme >/dev/null
   fi
   install -d -o www-data -g www-data -m 0755 "$ACMEWEBROOT/.well-known/acme-challenge"
   apache2ctl configtest; systemctl reload apache2
   certbot certonly --webroot -w "$ACMEWEBROOT" -d "$DOMAIN" --non-interactive --agree-tos --register-unsafely-without-email || fail "证书申请失败：检查 DNS、云安全组 TCP 80 和 ACME Webroot。"
   for d in /etc/letsencrypt/live/*; do if [[ -r "$d/fullchain.pem" ]] && openssl x509 -in "$d/fullchain.pem" -noout -checkhost "$DOMAIN" >/dev/null 2>&1; then CERT="$d/fullchain.pem"; KEY="$d/privkey.pem"; break; fi; done
   [[ -n "$CERT" && -r "$KEY" ]] || fail "证书申请后无法定位证书文件。"
   CERTINFO="新申请 Let's Encrypt 证书"
  fi
 fi
 cat > "$SITE" <<EOF
Listen $PORT
<VirtualHost *:$PORT>
 ServerName $DOMAIN
 DocumentRoot "$WEBROOT"
 SSLEngine on
 <Directory "$WEBROOT/">
  Options -Indexes
  AllowOverride None
  Require all granted
 </Directory>
 SSLCertificateFile "$CERT"
 SSLCertificateKeyFile "$KEY"
 Alias /_$INTERNAL/ "$PUB/"
 Alias /api.php "$PUB/api.php"
 RewriteEngine On
 RewriteRule ^/?$ /_$INTERNAL/ [PT,L]
 <Directory "$PUB/">
  Options -Indexes
  AllowOverride None
  Require all granted
  DirectoryIndex index.php
 </Directory>
 <FilesMatch "\\.php$">
  SetHandler application/x-httpd-php
 </FilesMatch>
 ErrorLog \${APACHE_LOG_DIR}/my-nodes-manager-error.log
 CustomLog \${APACHE_LOG_DIR}/my-nodes-manager-access.log combined
</VirtualHost>
<VirtualHost *:80>
 ServerName $DOMAIN
 RewriteEngine On
 RewriteCond %{REQUEST_URI} !^/\\.well-known/acme-challenge/
 RewriteRule ^ https://$DOMAIN:$PORT%{REQUEST_URI} [R=301,L,NE]
</VirtualHost>
EOF
 URL=https://$DOMAIN:$PORT/
else
 cat > "$SITE" <<EOF
Listen $PORT
<VirtualHost *:$PORT>
 ServerName $IP
 DocumentRoot "$WEBROOT"
 Alias /_$INTERNAL/ "$PUB/"
 Alias /api.php "$PUB/api.php"
 RewriteEngine On
 RewriteRule ^/?$ /_$INTERNAL/ [PT,L]
 <Directory "$PUB/">
  Options -Indexes
  AllowOverride None
  Require all granted
  DirectoryIndex index.php
 </Directory>
 <FilesMatch "\\.php$">
  SetHandler application/x-httpd-php
 </FilesMatch>
 ErrorLog \${APACHE_LOG_DIR}/my-nodes-manager-error.log
 CustomLog \${APACHE_LOG_DIR}/my-nodes-manager-access.log combined
</VirtualHost>
EOF
 URL=http://$IP:$PORT/
fi
a2ensite my-nodes-manager >/dev/null
apache2ctl configtest || fail "Apache 配置检查失败。"
systemctl reload apache2
if [[ "$MODE" == 1 ]]; then systemctl enable --now certbot.timer >/dev/null 2>&1 || true; fi
if command -v ufw >/dev/null 2>&1 && ufw status 2>/dev/null | grep -q 'Status: active'; then ufw allow "$PORT/tcp" >/dev/null; [[ "$MODE" != 1 ]] || ufw allow 80/tcp >/dev/null; fi
echo "安装完成：$URL"
echo "节点订阅路径：/$NODEDIR/$NODEFILE"
echo "证书处理：\${CERTINFO:-IP 模式不使用证书}"
echo "程序目录：$CODE"
echo "配置文件：$CFG"
echo "请在云安全组放行 TCP $PORT；域名模式还需 TCP 80。"
echo "订阅文件公开可读，请妥善保管地址。"
