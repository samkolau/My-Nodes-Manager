# 安装说明

## 一条龙安装（Ubuntu / Debian + Apache / Nginx）

安装器先检测现有 Apache / Nginx：只检测到一种时自动复用；两种都存在时让你选择；都不存在时让你选择安装 Apache 或 Nginx。随后尝试从所选 Web 服务的站点配置中识别网站根目录，无法识别时回退到 `/var/www/html`，并允许手动修改。安装器会补齐 PHP（Apache 使用 mod_php，Nginx 使用 PHP-FPM）、Python venv、Certbot 等依赖，并配置独立站点入口。网站根目录只存放公开节点订阅文件；后台 PHP、API、业务代码、Python 转换器、虚拟环境、配置和备份均位于网站根目录之外。

执行：

    git clone https://github.com/samkolau/My-Nodes-Manager.git
    cd My-Nodes-Manager
    sudo bash install.sh

安装时选择访问方式：

- 域名 + HTTPS：输入域名和端口（默认 6661）。域名 A 记录必须指向本机公网 IPv4，公网 TCP 80 必须可达。安装器检测并复用有效的 Let's Encrypt 证书；找不到时先识别 Apache 已有 ACME challenge Alias，再使用对应 Webroot 申请；没有自定义 Alias 时创建项目专用 Webroot Alias。也可以手动指定已有证书和私钥。
- 公网 IPv4 + HTTP：无域名时使用，自动检测公网 IPv4 并配置所选端口。IP 模式默认不申请证书。

后台只需访问域名/IP 根地址，例如：

    https://nodes.example.com:6661/
    http://203.0.113.10:6661/

随机内部路由保存在 /etc/my-nodes-manager/config.json，只供所选 Web 服务内部映射使用，不会要求用户记忆，也不会显示在浏览器地址栏。

## 安装参数

安装器还会询问：

- 网站根目录（默认 /var/www/html）
- 节点文件相对目录（默认 nodes，可使用多级子目录）
- 节点文件名（默认 nodes）
- 管理员用户名和密码

节点订阅地址示例：

    https://nodes.example.com:6661/nodes/nodes

订阅文件公开可读，以便 Padavan 等设备免登录拉取；其中可能包含 UUID、密码等凭据，请妥善保管订阅 URL。

## 证书策略

1. 自动扫描 /etc/letsencrypt/live/ 下的证书，按 SAN 域名匹配，并检查有效期及证书/私钥是否匹配。
2. 如果没有可复用的 Let's Encrypt 证书，可指定其他来源的证书链和私钥。
3. 如果仍未提供证书，安装器使用 Certbot Webroot 申请证书。
4. Apache 中已存在 /.well-known/acme-challenge/ Alias 时，安装器尝试沿用该 Alias 对应的 Webroot；否则创建 /var/lib/my-nodes-manager-acme 专用验证目录和 Apache Alias。
5. Apache 模式配置 HTTP 到 HTTPS 跳转；Nginx 模式申请新证书时会短暂停止 Nginx，以 standalone 模式占用 TCP 80，随后立即恢复。Nginx standalone 续期会通过 Certbot pre/post hooks 短暂停止并恢复 Nginx。域名模式均依赖公网 TCP 80 可达。

若服务器使用了非常规 ACME 配置（例如 Alias 写在仅对某个旧 VirtualHost 生效的上下文中），自动识别可能无法判断其作用范围。此时可先检查 Apache 的 Alias 配置，或在安装器询问时提供现有证书路径。

## 防火墙与云安全组

安装器会在 UFW 已启用时添加所需端口规则。Oracle Cloud 安全列表/网络安全组、腾讯云安全组等云侧规则无法由通用安装器可靠修改，需在云控制台放行：

- 所选 Web 端口 TCP
- 域名模式额外放行 TCP 80（签发及续期证书）

## 目录布局与安全

| 内容 | 位置 |
|---|---|
| 公开节点订阅文件 | 网站根目录下自定义目录 |
| PHP 前端和 API | /opt/my-nodes-manager/public/ |
| PHP 业务代码 | /opt/my-nodes-manager/app/ |
| Python 转换器 | /opt/my-nodes-manager/python/ |
| Python 虚拟环境 | /opt/my-nodes-manager/venv/ |
| 配置 | /etc/my-nodes-manager/config.json |
| 备份及写锁 | /var/backups/my-nodes-manager/ |
| Apache VirtualHost | /etc/apache2/sites-available/my-nodes-manager.conf（选择 Apache 时） |

Apache 使用内部重写和 Alias 将根地址映射到后台入口；Nginx 使用内部 rewrite、alias 和 PHP-FPM 映射。API 通过独立入口映射。内部随机 ID 不会成为公开访问地址。

## 安装后检查

    apache2ctl configtest
    systemctl status apache2 --no-pager
    curl -kI https://你的域名:6661/
    cat /etc/my-nodes-manager/config.json
    ls -l /var/www/html/nodes/nodes

域名模式可检查 Certbot 续期定时器：

    systemctl status certbot.timer --no-pager
    certbot renew --dry-run

## 限制和注意事项

- 当前一条龙安装器支持 Ubuntu/Debian + Apache/mod_php 或 Nginx/PHP-FPM。不会自动迁移或重写你现有站点；会新增独立监听端口的项目站点配置。
- 安装器检测到程序目录、配置文件或项目 Apache VirtualHost 已存在时会拒绝覆盖，避免破坏已有安装。
- 不会自动修改云厂商安全组。
- IP 模式使用 HTTP；需要 HTTPS 时应配置域名。
- 不要把网站根目录设置为 /opt/my-nodes-manager 或 /etc/my-nodes-manager。
