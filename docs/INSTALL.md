# 安装说明

## 目录隔离原则

安装器严格按以下方式部署：

| 内容 | 位置 | 是否可通过 HTTP 直接下载 |
|---|---|---|
| 节点订阅文件 | 网站根目录内自定义子目录 | **是，公开订阅** |
| PHP 前端入口/API | `/opt/my-nodes-manager/public/` | 否，必须由 Web Server 映射并交给 PHP 执行 |
| PHP 业务代码 | `/opt/my-nodes-manager/app/` | 否 |
| Python 转换器 | `/opt/my-nodes-manager/python/` | 否 |
| Python 虚拟环境及依赖 | `/opt/my-nodes-manager/venv/` | 否 |
| 配置 | `/etc/my-nodes-manager/` | 否 |
| 备份及写锁 | `/var/backups/my-nodes-manager/` | 否 |

**网站 DocumentRoot 内不会安装 PHP、Python、配置、依赖或备份，也不会创建管理后台目录。** 管理后台 URL 只是 Web Server 的映射路径，不是网站根目录中的真实目录。

## 环境要求

- Ubuntu / Debian
- Apache 或 Nginx
- PHP 8.1+（CLI 与 Web SAPI 均可用），启用 Session、JSON、proc_open
- Python 3.10+、venv
- 建议 HTTPS

安装依赖示例：

```bash
sudo apt update
sudo apt install -y git apache2 php php-cli php-fpm php-mbstring python3 python3-venv
```

如果使用 Nginx，不需要安装 Apache；确保 PHP-FPM 已正确配置。

## 安装

```bash
git clone https://github.com/samkolau/My-Nodes-Manager.git
cd My-Nodes-Manager
sudo bash install.sh
```

安装器会询问：
- 网站根目录（例如 `/var/www/html`）
- 管理后台 URL 路径名（例如 `nodes-admin-10086`，只决定访问 URL）
- 节点文件相对目录（例如 `nodes10086`）
- 节点文件名（例如 `nodes`）
- 管理员用户名和密码

例如节点目录填写 `nodes10086`，文件名填写 `nodes`，公开订阅地址就是：

```
https://你的域名/nodes10086/nodes
```

管理后台 URL 例如：

```
https://你的域名/nodes-admin-10086/
```

相对目录支持多级子目录，例如 `nodes/samko/1`，安装器会自动创建目录。注意不要让节点目录与管理后台 URL 路径重叠：例如管理后台映射为 `/samko/` 时，节点目录填写 `samko/nodes/1` 会被 Apache 的宽泛 `Alias /samko/` 优先映射到后台程序目录，导致订阅文件无法按预期访问。此时建议使用 `nodes/samko/1`；若必须使用 `samko/nodes/1`，需要在 Apache 中先为该订阅路径配置更具体的 Alias，再配置后台 Alias。

## Web Server 映射配置

安装器不会擅自修改现有虚拟主机。请按实际 PHP 版本和 PHP-FPM socket 选择一种配置。

### Nginx + PHP-FPM

将以下 location 加入对应的 HTTPS server 块。把 PHP-FPM socket 按服务器实际版本调整（例如 `/run/php/php8.2-fpm.sock`），并把管理 URL 改成安装时输入的路径：

```nginx
location = /nodes-admin-10086 {
    return 301 /nodes-admin-10086/;
}
location /nodes-admin-10086/ {
    alias /opt/my-nodes-manager/public/;
    index index.php;
    try_files $uri $uri/ /nodes-admin-10086/index.php?$query_string;
}
location = /nodes-admin-10086/index.php {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME /opt/my-nodes-manager/public/index.php;
    fastcgi_pass unix:/run/php/php8.2-fpm.sock;
}
location = /nodes-admin-10086/api.php {
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME /opt/my-nodes-manager/public/api.php;
    fastcgi_pass unix:/run/php/php8.2-fpm.sock;
}
location ~ ^/nodes-admin-10086/.*\.php$ {
    return 404;
}
autoindex off;
```

### Apache

启用 `mod_alias` 和 PHP 处理模块（mod_php 或 PHP-FPM 配置）。在对应 VirtualHost 中添加 Alias，将管理 URL 映射到网站根目录外：

```apache
RedirectMatch 301 ^/nodes-admin-10086$ /nodes-admin-10086/
Alias /nodes-admin-10086/ /opt/my-nodes-manager/public/
<Directory /opt/my-nodes-manager/public/>
    Options -Indexes
    AllowOverride None
    Require all granted
</Directory>
```

Apache 必须已配置 PHP 文件处理器，使 Alias 目标中的 `index.php` 和 `api.php` 由 PHP 执行，不能作为源码下载。若使用 PHP-FPM，请在 VirtualHost 中为该 Alias 目录配置对应的 proxy_fcgi handler。完成后检查配置并重载服务。

## 安装后检查

确认网站根目录内只有节点订阅目录由本项目创建：

```bash
find /var/www/html -maxdepth 2 -type f -printf '%p\n'
```

确认程序和依赖均在网站根目录之外：

```bash
sudo ls -la /opt/my-nodes-manager/
sudo ls -la /etc/my-nodes-manager/
sudo ls -la /var/backups/my-nodes-manager/
```

确认节点 URL 可下载，而管理后台 URL 先显示登录页。不要尝试通过 URL 访问 `/opt`、`/etc` 或备份路径；这些目录没有映射到 Web。

## 修改节点下载路径

可在管理后台修改目录和文件名；程序会先备份旧文件，再迁移并更新配置。也可通过 SSH 修改：

`/etc/my-nodes-manager/config.json` 中的 `nodes_relative_dir` 和 `nodes_filename`。

SSH 修改时，请先创建目标目录并授予 Web 运行用户写权限。不要只修改旧版本遗留的 `nodes_absolute_path` 字段（新版本不再使用该字段）。

## 说明

节点文件为了 Padavan 自动更新而免登录公开下载，其中包含 UUID、密码等节点凭据。任何知道订阅 URL 的人都能读取，请使用 HTTPS 并妥善保管地址。
