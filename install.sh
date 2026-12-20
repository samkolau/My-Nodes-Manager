#!/usr/bin/env bash
set -Eeuo pipefail
[[ $EUID -eq 0 ]] || { echo "请使用 sudo bash install.sh 运行"; exit 1; }
ROOT="$(cd "$(dirname "$0")" && pwd)"
CODE=/opt/my-nodes-manager; PUB=$CODE/public; CFGDIR=/etc/my-nodes-manager; CFG=$CFGDIR/config.json
fail(){ echo "错误：$*" >&2; exit 1; }
APACHE_PRESENT=0; NGINX_PRESENT=0
command -v apache2ctl >/dev/null 2>&1 && APACHE_PRESENT=1
command -v nginx >/dev/null 2>&1 && NGINX_PRESENT=1
if [[ $APACHE_PRESENT -eq 1 && $NGINX_PRESENT -eq 1 ]]; then
 echo "检测到 Apache 和 Nginx。"
 echo "1=Apache，2=Nginx"
 read -r -p "请选择用于本项目的 Web 服务 [1]: " WEB
 [[ -n "$WEB" ]] || WEB=1
elif [[ $APACHE_PRESENT -eq 1 ]]; then WEB=1
elif [[ $NGINX_PRESENT -eq 1 ]]; then WEB=2
else
 echo "未检测到 Apache 或 Nginx。"
 echo "1=安装 Apache，2=安装 Nginx"
 read -r -p "请选择 [1]: " WEB
 [[ -n "$WEB" ]] || WEB=1
fi
[[ "$WEB" == 1 || "$WEB" == 2 ]] || fail "Web 服务选项无效。"
if [[ "$WEB" == 1 ]]; then
 SITE=/etc/apache2/sites-available/my-nodes-manager.conf
 ACMECONF=/etc/apache2/conf-available/my-nodes-manager-acme.conf
else
 SITE=/etc/nginx/sites-available/my-nodes-manager
 ACMECONF=/etc/nginx/snippets/my-nodes-manager-acme.conf
fi
valid_rel(){ [[ "$1" != /* && ! "$1" =~ (^|/)\.\.(/|$) && "$1" =~ ^[A-Za-z0-9._/-]+$ && "$1" != "." ]]; }
pubip(){ curl -4fsS --max-time 8 https://api.ipify.org 2>/dev/null || true; }
. /etc/os-release
[[ "$ID" == ubuntu || "$ID" == debian ]] || fail "仅支持 Ubuntu/Debian。"
export DEBIAN_FRONTEND=noninteractive
apt-get update
if [[ "$WEB" == 1 ]]; then
 apt-get install -y apache2 libapache2-mod-php php-cli php-mbstring php-xml python3 python3-venv git curl ca-certificates openssl certbot
 a2enmod alias rewrite ssl >/dev/null
 systemctl enable --now apache2
else
 apt-get install -y nginx php-fpm php-cli php-mbstring php-xml python3 python3-venv git curl ca-certificates openssl certbot
 systemctl enable --now nginx
 FPM_UNIT=$(systemctl list-unit-files 'php*-fpm.service' --no-legend | awk 'END {print $1}')
 [[ -n "$FPM_UNIT" ]] || fail "未找到 PHP-FPM 服务。"
 systemctl enable --now "$FPM_UNIT"
 FPM_SOCK=$(find /run/php -maxdepth 1 -type s -name 'php*-fpm.sock' -print -quit)
 [[ -S "$FPM_SOCK" ]] || fail "未找到 PHP-FPM Socket。"
fi
php -r 'exit(version_compare(PHP_VERSION,"8.1.0",">=")?0:1);' || fail "需要 PHP 8.1+。"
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
AUTO_ROOT=""
if [[ "$WEB" == 1 ]]; then
 AUTO_ROOT=$(grep -RhsE '^[[:space:]]*DocumentRoot[[:space:]]+' /etc/apache2/sites-enabled 2>/dev/null | head -n1 | awk '{gsub(/["\\047]/,"",$2); print $2}')
else
 AUTO_ROOT=$(nginx -T 2>/dev/null | awk '
  /^[[:space:]]*server[[:space:]]*[{]/ {inside=1}
  inside && /^[[:space:]]*root[[:space:]]+/ {gsub(/[";]/,"",$2); print $2; exit}
  inside && /^[[:space:]]*[}]/ {inside=0}
 ')
fi
[[ -n "$AUTO_ROOT" && -d "$AUTO_ROOT" ]] || AUTO_ROOT=/var/www/html
echo "自动识别的网站根目录：$AUTO_ROOT"
read -r -p "网站根目录 [$AUTO_ROOT]: " WEBROOT
[[ -n "$WEBROOT" ]] || WEBROOT=$AUTO_ROOT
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
   if [[ "$WEB" == 2 ]]; then
    systemctl stop nginx
    if ! certbot certonly --standalone -d "$DOMAIN" --non-interactive --agree-tos --register-unsafely-without-email; then
     systemctl start nginx
     fail "证书申请失败：检查 DNS 和云安全组 TCP 80。"
    fi
    systemctl start nginx
    install -d /etc/letsencrypt/renewal-hooks/pre /etc/letsencrypt/renewal-hooks/post
    printf '#!/bin/sh\\nsystemctl stop nginx\\n' > /etc/letsencrypt/renewal-hooks/pre/stop-nginx
    printf '#!/bin/sh\\nsystemctl start nginx\\n' > /etc/letsencrypt/renewal-hooks/post/start-nginx
    chmod 0755 /etc/letsencrypt/renewal-hooks/pre/stop-nginx /etc/letsencrypt/renewal-hooks/post/start-nginx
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
 fi
 if [[ "$WEB" == 1 ]]; then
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

 else
 cat > "$SITE" <<EOF
server {
 listen $PORT ssl;
 server_name $DOMAIN;
 root "$WEBROOT";
 index index.php;
 ssl_certificate "$CERT";
 ssl_certificate_key "$KEY";
 location = / { rewrite ^ /_$INTERNAL/index.php last; }
 location ~ ^/_$INTERNAL/(.+\.php)$ {
  alias "$PUB/\$1";
  include fastcgi_params;
  fastcgi_param SCRIPT_FILENAME \$request_filename;
  fastcgi_pass unix:$FPM_SOCK;
 }
 location /_$INTERNAL/ { alias "$PUB/"; }
 location = /api.php {
  include fastcgi_params;
  fastcgi_param SCRIPT_FILENAME "$PUB/api.php";
  fastcgi_pass unix:$FPM_SOCK;
 }
 location ~ \.php$ { return 404; }
 location / { try_files \$uri =404; }
 location ~* /\. { deny all; }
}
EOF
 URL=https://$DOMAIN:$PORT/
 fi
else
 if [[ "$WEB" == 1 ]]; then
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
 else
 cat > "$SITE" <<EOF
server {
 listen $PORT;
 server_name _;
 root "$WEBROOT";
 index index.php;
 location = / { rewrite ^ /_$INTERNAL/index.php last; }
 location ~ ^/_$INTERNAL/(.+\\.php)$ {
  alias "$PUB/\$1";
  include fastcgi_params;
  fastcgi_param SCRIPT_FILENAME \$request_filename;
  fastcgi_pass unix:$FPM_SOCK;
 }
 location /_$INTERNAL/ { alias "$PUB/"; }
 location = /api.php {
  include fastcgi_params;
  fastcgi_param SCRIPT_FILENAME "$PUB/api.php";
  fastcgi_pass unix:$FPM_SOCK;
 }
 location ~ \\.php$ { return 404; }
 location / { try_files \$uri =404; }
 location ~* /\. { deny all; }
}
EOF
 URL=http://$IP:$PORT/
 fi
fi
if [[ "$MODE" == 1 ]]; then URL="https://$DOMAIN:$PORT/"; fi
if [[ "$WEB" == 1 ]]; then
 a2ensite my-nodes-manager >/dev/null
 apache2ctl configtest || fail "Apache 配置检查失败。"
 systemctl reload apache2
else
 ln -sfn "$SITE" /etc/nginx/sites-enabled/my-nodes-manager
 nginx -t || fail "Nginx 配置检查失败。"
 systemctl reload nginx
fi
if [[ "$MODE" == 1 ]]; then systemctl enable --now certbot.timer >/dev/null 2>&1 || true; fi
if command -v ufw >/dev/null 2>&1 && ufw status 2>/dev/null | grep -q 'Status: active'; then ufw allow "$PORT/tcp" >/dev/null; [[ "$MODE" != 1 ]] || ufw allow 80/tcp >/dev/null; fi
echo "安装完成：$URL"
echo "节点订阅路径：/$NODEDIR/$NODEFILE"
echo "证书处理：${CERTINFO:-IP 模式不使用证书}"
echo "Web 服务：$([[ "$WEB" == 1 ]] && echo Apache || echo Nginx)"
echo "程序目录：$CODE"
echo "配置文件：$CFG"
echo "请在云安全组放行 TCP $PORT；域名模式还需 TCP 80。"
echo "订阅文件公开可读，请妥善保管地址。"
