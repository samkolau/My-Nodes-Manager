# 安装说明（初始开发版）

## 环境要求

- Ubuntu / Debian（其他 Linux 发行版需自行适配）
- Apache 或 Nginx，网站根目录已配置 PHP
- PHP 8.1+，启用 Session、JSON、proc_open
- Python 3.10+、venv
- HTTPS 证书（强烈建议）

Debian/Ubuntu 常见依赖示例：

```bash
sudo apt update
sudo apt install -y git apache2 php php-cli php-fpm php-mbstring python3 python3-venv
```

Nginx 用户请自行安装并配置 PHP-FPM，不需要同时安装 Apache。示例站点配置（将域名、根目录和 PHP-FPM socket 按实际环境调整）：

```nginx
server {
    listen 443 ssl;
    server_name example.com;
    root /var/www/html;
    index index.php;

    autoindex off;
    location ~ \\.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php-fpm.sock;
    }
}
```

Apache 请确保管理目录允许 PHP 执行，并关闭目录索引（例如在对应目录配置 `Options -Indexes`）。

## 安装

```bash
git clone https://github.com/samkolau/My-Nodes-Manager.git
cd My-Nodes-Manager
sudo bash install.sh
```

安装器会询问网站根目录、管理后台目录、节点文件相对目录、文件名、管理员用户名和密码。节点文件放在网站根目录内，下载不要求登录；后台和 API 要求登录。

例如设置网站根目录 `/var/www/html`、节点目录 `nodes10086`、文件名 `nodes`，最终文件为：

```
/var/www/html/nodes10086/nodes
```

公开下载 URL 为：

```
https://你的域名/nodes10086/nodes
```

管理后台则位于安装时指定的后台目录，例如 `https://你的域名/my-nodes-manager/`。

## 文件布局和安全

- 管理后台 PHP 入口安装到网站根目录下的管理目录。
- 内部 PHP 库、Python 转换程序和虚拟环境安装在 `/opt/my-nodes-manager/`，不在网站根目录内。
- 系统配置位于 `/etc/my-nodes-manager/config.json`。
- 节点文件迁移备份位于 `/var/backups/my-nodes-manager/`，不通过 HTTP 暴露。
- PHP 运行用户需要读取系统配置、运行 Python 转换程序、写入节点文件及配置目录。
- Apache 应关闭目录列表（`Options -Indexes`）；Nginx 使用 `autoindex off;`。
- 请为管理后台配置 HTTPS。节点文件是公开订阅文件，包含的 UUID、密码等凭据会被任何获得下载 URL 的人读取。

## 手动修改节点文件路径

如果通过 SSH 修改路径，编辑 `/etc/my-nodes-manager/config.json` 中的：

- `nodes_relative_dir`：相对于网站根目录的目录，例如 `nodes10086` 或 `feeds/clash`。
- `nodes_filename`：文件名，例如 `nodes` 或 `clash.yaml`。

确保目标目录已存在，并且 PHP 运行用户对目录有写权限。程序每次请求都会根据这两个字段重新计算绝对路径，因此不需要改 PHP/Python 源码。不要只修改旧的 `nodes_absolute_path` 字段。

## 更新

初始版暂不提供自动在线升级。建议先备份 `/etc/my-nodes-manager/`、`/var/backups/my-nodes-manager/` 和节点文件，再按后续发布的升级说明更新程序。不要直接覆盖配置或节点数据。

## 当前版本边界

当前为初始开发版，分享链接转换采用保守策略，已开始覆盖 VLESS、VMess、Trojan、Shadowsocks、Hysteria2、TUIC 和 AnyTLS 的常见 URI 形式，但并不代表兼容 sing-box 全部协议、传输和扩展参数。部分参数可能需要人工核对；不支持或无法无损转换的协议应报错，不应静默写入。请先用测试节点验证，再投入长期使用。
