# 安装说明（初始版本）

## 环境要求

- Ubuntu / Debian
- Apache 或 Nginx，网站根目录可写
- PHP 8.1+（CLI、Session、JSON）
- Python 3.10+、venv
- HTTPS 证书（强烈建议）

## 安装

将仓库克隆到服务器临时目录：

```bash
git clone https://github.com/samkolau/My-Nodes-Manager.git
cd My-Nodes-Manager
sudo bash install.sh
```

安装器会询问网站根目录、后台目录、节点文件相对目录、文件名、管理员用户名和密码。节点文件放在网站根目录内，下载不要求登录；后台和 API 要求登录。

配置保存在 `/etc/my-nodes-manager/config.json`，不在仓库中。Python 虚拟环境也位于该目录下。

## Web 服务注意事项

- 将 PHP 文件所在目录配置为可执行 PHP 的目录。
- 确保 PHP-FPM/Apache 用户可读取 `/etc/my-nodes-manager/config.json`，并能写入节点文件目录。
- 不要将 `/etc/my-nodes-manager` 暴露到网站根目录。
- 节点文件是公开订阅文件，包含的 UUID、密码等凭据会被任何持有下载 URL 的人读取。
- 为管理后台配置 HTTPS。
- Apache 应关闭目录索引（Options -Indexes）；Nginx 使用 `autoindex off;`。

## 当前版本边界

当前为初始开发版，分享链接转换采用保守策略，暂不承诺完整覆盖 sing-box 全部协议和传输参数。导入前请检查解析结果；Reality、VMess、SS 等链接格式存在不同实现变体，后续会持续补充兼容性测试。正式长期使用前应在测试节点文件上验证。
