# My-Nodes-Manager

面向 Padavan / Clash / Mihomo 固定订阅地址的轻量级节点管理器。

## 核心目录安全原则

**网站 DocumentRoot 内只允许存放公开下载的节点文件。** 管理后台 PHP、API、业务代码、Python 转换器、虚拟环境、配置、备份和日志全部放在网站根目录之外。

默认目录：
- 公开节点文件：`/var/www/html/nodes10086/nodes`（可自定义）
- 程序及依赖：`/opt/my-nodes-manager/`
- 系统配置：`/etc/my-nodes-manager/config.json`
- 备份及写入锁：`/var/backups/my-nodes-manager/`

管理页面通过 Apache 内部重写和 Alias 映射到 `/opt` 中的 PHP 文件，不在网站目录创建管理程序副本。网站根目录内不会创建管理后台子目录。

## 功能

- 登录认证、Session、CSRF 校验
- 节点列表、手动创建、编辑、删除（VLESS、VMess、Trojan、SS、Hysteria2、AnyTLS、TUIC）
- YAML 与常见 sing-box 分享链接导入
- 默认追加、配置指纹去重
- 节点下载路径自定义及迁移
- 节点文件原子写入和并发写锁
- Python 转换器与 PHP 程序分离

## 安装

查看 [安装说明](docs/INSTALL.md)。Ubuntu/Debian 环境下，安装器会自动识别或安装 Apache / Nginx，尝试识别现有网站根目录，并配置独立 Web 访问入口、端口和 HTTPS；域名模式会检查并复用现有证书，或自动申请证书。详见 [安装说明](docs/INSTALL.md)。

## 更新

在 Git 工作目录拉取最新代码后，运行更新脚本。更新脚本会先备份当前 PHP 页面、API、业务代码和 Python 转换器，再更新 `/opt/my-nodes-manager` 与网站公开入口；不会覆盖 `/etc/my-nodes-manager/config.json`、节点订阅文件或 Python 虚拟环境。更新后会执行 PHP 语法检查、Python 编译检查和单元测试。

```bash
cd ~/My-Nodes-Manager
git pull
sudo bash update.sh
```


## 重要安全说明

节点订阅文件为了 Padavan 免登录更新而公开可读，任何获得固定 URL 的人都能读取其中的 UUID、密码等凭据。请启用 HTTPS 并妥善保管订阅 URL。

早期开发版，分享链接只覆盖常见协议和参数，尚不能保证 sing-box 全量兼容。正式使用前应先在测试服务器验证。
