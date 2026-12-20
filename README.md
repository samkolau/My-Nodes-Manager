# My-Nodes-Manager

一个轻量级 Clash / Mihomo 节点 Web 管理器，面向 Padavan 路由器的固定订阅地址场景。

## 主要目标

- 在浏览器中登录管理节点，避免日常通过 SSH 编辑 YAML。
- 节点文件存放在安装时指定的网站根目录下，可通过固定 HTTP/HTTPS URL 公开下载。
- 节点目录和文件名由安装时配置，后续可在后台迁移，也可通过 SSH 修改配置文件。
- 导入默认采用追加模式，按节点配置指纹去重，不覆盖已有节点。
- 支持粘贴 Clash YAML 和常见 sing-box 分享链接。
- 管理后台必须登录；订阅文件本身公开可读。

## 当前实现

- PHP 8.1+ 管理页面、Session 登录、CSRF 校验。
- Python + PyYAML 负责分享链接解析和 YAML 序列化。
- 节点写入采用临时文件 + 原子替换，并使用文件锁串行化修改。
- 内部代码和 Python 虚拟环境放在 `/opt/my-nodes-manager/`，不暴露在网站根目录。
- 系统配置放在 `/etc/my-nodes-manager/config.json`。
- 节点迁移备份放在 `/var/backups/my-nodes-manager/`。
- GitHub Actions 执行 PHP 语法和 Python 转换测试。

## 安装

查看 [安装文档](docs/INSTALL.md)。

## 分享链接支持范围

当前版本开始支持 VLESS、VMess、Trojan、Shadowsocks、Hysteria2、TUIC、AnyTLS 的常见 URI 格式。不同客户端的扩展参数可能存在差异，尚不能保证覆盖 sing-box 的所有协议、传输方式及参数。转换失败会报告原因；请先在测试环境验证节点。

## 安全提示

订阅文件包含节点 UUID、密码等凭据。由于 Padavan 需要免登录拉取，文件 URL 是公开的：任何获得 URL 的人都可以读取文件。请使用 HTTPS，并避免在公开渠道传播订阅地址。随机 URL 不作为默认安全机制。

## 项目状态

早期开发版（0.1.0-dev）。安装器和后台功能仍需在实际 Apache/Nginx + PHP-FPM 环境中完成部署验证，暂不建议未经测试直接用于生产环境。
