# 🗂️ LightFile

> **轻文件管理器** — 一个极简、安全、无需数据库的单文件 PHP 文件管理器，专为 Termux 等轻量环境设计。

[![PHP](https://img.shields.io/badge/PHP-8.0+-777bb4?logo=php)](https://www.php.net/)
[![License](https://img.shields.io/badge/License-MIT-green.svg)](LICENSE)
[![Lines](https://img.shields.io/badge/单文件-~900行-blue)](index.php)

---

## ✨ 为什么选择 LightFile？

- 🪶 **真的只有一个文件** — 下载 `index.php` 放到服务器，完事
- 🔐 **安全第一** — bcrypt 密码保护、CSRF 令牌、路径穿越防护
- 🗄️ **零数据库** — 纯文件系统，不依赖 MySQL/SQLite/Redis
- 📱 **手机 & 电脑都好看** — Google 风格的响应式界面
- 📦 **零依赖** — 只有一个 Google Material Icons 的 CDN 引用
- ⚡ **专为轻量环境设计** — Termux / 树莓派 / VPS 都能跑

---

## 📸 界面预览

<!-- 请替换为实际截图链接 -->
| 登录页 | 文件浏览 |
|--------|----------|
| ![登录](screenshots/login.png) | ![浏览](screenshots/browser.png) |

| 上传文件 | 移动端 |
|----------|--------|
| ![上传](screenshots/upload.png) | ![手机](screenshots/mobile.png) |

---

## 🚀 功能列表

| 功能 | 说明 |
|------|------|
| 🔐 **密码登录** | bcrypt 加密，支持用户名+密码 |
| 📁 **文件浏览** | 图标+颜色区分文件类型，面包屑导航 |
| ⬆️ **文件上传** | 多文件、拖拽上传，可配置大小限制 |
| ⬇️ **文件下载** | 流式输出，正确处理中文文件名 |
| 🗑️ **删除** | 确认弹窗，支持递归删除文件夹 |
| ✏️ **重命名** | 弹窗操作，支持中文名 |
| 📂 **新建文件夹** | 一键创建子目录 |
| 🔍 **搜索过滤** | 实时过滤当前目录文件 |
| 📊 **排序** | 按名称/大小/日期，升序/降序 |
| 📱 **响应式** | 桌面 + 平板 + 手机三档自适应 |
| ⌨️ **快捷键** | <kbd>Esc</kbd> 关闭弹窗，<kbd>Enter</kbd> 确认 |

---

## 📋 环境要求

| 组件 | 版本 |
|------|------|
| PHP | **8.0+**（FPM 模式） |
| Web Server | Nginx / Apache / Caddy |
| 数据库 | **不需要** |
| PHP 扩展 | `mbstring`（必需）、`session`、`json` |

---

## 🔧 部署步骤（Termux）

### 1. 安装环境

```bash
pkg update && pkg upgrade
pkg install nginx php php-fpm
```

### 2. 克隆项目

```bash
cd /data/data/com.termux/files/usr/share/nginx/html
# 下载 index.php
curl -O https://raw.githubusercontent.com/ashaode123/LightFile/main/index.php
```

### 3. 创建存储目录

```bash
mkdir -p files
chmod 755 files
```

### 4. 生成密码

```bash
# ⚠️ 请将 '我的密码' 替换为你的实际密码
php -r "echo password_hash('我的密码', PASSWORD_BCRYPT) . PHP_EOL;"
```

### 5. 配置 index.php

编辑文件顶部的配置区（第 17–21 行），将上一步生成的哈希填入：

```php
$USERNAME      = 'admin';
$PASSWORD_HASH = '$2y$10$xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx';  // ← 这里
$BASE_DIR      = '/data/data/com.termux/files/usr/share/nginx/html/files';
$SITE_NAME     = 'LightFile';
$MAX_UPLOAD_MB = 100;
```

> 💡 如果 `$PASSWORD_HASH` 留空，首次访问会自动进入密码设置向导。

### 6. 配置 Nginx

编辑 `/data/data/com.termux/files/usr/etc/nginx/nginx.conf`：

```nginx
worker_processes 1;
events { worker_connections 1024; }

http {
    include       mime.types;
    default_type  application/octet-stream;
    sendfile      on;
    client_max_body_size 128m;

    server {
        listen       8888;
        server_name  localhost;
        root         /data/data/com.termux/files/usr/share/nginx/html;
        index        index.php index.html;

        location / {
            try_files $uri $uri/ /index.php?$query_string;
        }

        location ~ \.php$ {
            fastcgi_pass   127.0.0.1:9000;
            fastcgi_index  index.php;
            fastcgi_param  SCRIPT_FILENAME $document_root$fastcgi_script_name;
            include        fastcgi_params;
            fastcgi_read_timeout 300s;
        }
    }
}
```

### 7. 启动服务

```bash
php-fpm                # 启动 PHP-FPM
nginx                  # 启动 Nginx

# 验证
nginx -t               # 检查配置
```

### 8. 访问

在手机浏览器打开：**`http://localhost:8888`**

局域网内其他设备访问：**`http://手机IP:8888`**

---

## ⚙️ 配置项说明

所有配置在 `index.php` 顶部，无需外部文件：

| 变量 | 默认值 | 说明 |
|------|--------|------|
| `$USERNAME` | `admin` | 登录用户名 |
| `$PASSWORD_HASH` | `''` | bcrypt 密码哈希（空则启动设置向导） |
| `$BASE_DIR` | 指向 `files/` | 文件存储根目录的绝对路径 |
| `$SITE_NAME` | `LightFile` | 页面标题 |
| `$MAX_UPLOAD_MB` | `100` | 单文件最大上传体积（MB） |

---

## 🔄 兼容其他环境

### Linux VPS（Ubuntu/Debian）

```bash
sudo apt install nginx php8.1-fpm php8.1-mbstring
sudo mkdir -p /var/www/html/files
sudo chown -R www-data:www-data /var/www/html/files
# 将 index.php 放入 /var/www/html/，参照上方配置 Nginx
```

### 树莓派

```bash
sudo apt install nginx php-fpm php-mbstring
# 其余步骤同上
```

---

## 🛡️ 安全特性

| 层级 | 措施 |
|------|------|
| 认证 | bcrypt 密码哈希，`password_verify()` 比对 |
| 会话 | 登录后 `session_regenerate_id(true)` 防固定攻击 |
| CSRF | 所有 POST 操作需验证随机令牌 |
| 路径 | `safe_path()` 规范化路径，防止目录穿越 |
| 输入 | 文件名字符白名单，拒绝 `/ \ : * ? " < > \|` |
| 下载 | `X-Content-Type-Options: nosniff` 头 |

---

## ❓ 常见问题

<details>
<summary><b>忘记密码怎么办？</b></summary>

将 `$PASSWORD_HASH` 设为空字符串 `''`，重启 PHP-FPM 后访问页面，会进入设置向导重新生成哈希。
</details>

<details>
<summary><b>上传大文件失败？</b></summary>

确保三个地方的配置一致：
1. `$MAX_UPLOAD_MB`（index.php）
2. `client_max_body_size`（nginx.conf）
3. `upload_max_filesize` 和 `post_max_size`（php-fpm www.conf）

三者都需要 ≥ 目标文件大小。
</details>

<details>
<summary><b>中文文件名乱码？</b></summary>

确保 PHP 已安装 `mbstring` 扩展：
```bash
php -m | grep mbstring
```
Termux：`pkg install php-mbstring`
</details>

<details>
<summary><b>如何查看错误日志？</b></summary>

```bash
# PHP-FPM 日志
cat /data/data/com.termux/files/usr/var/log/php-fpm.log

# Nginx 错误日志
cat /data/data/com.termux/files/usr/var/log/nginx/error.log
```
</details>

<details>
<summary><b>能否在同一台手机上通过局域网访问？</b></summary>

可以。确保：
1. 手机连接了 Wi-Fi
2. 查看手机 IP：`ifconfig wlan0`
3. 局域网内其他设备访问 `http://手机IP:8888`

如果无法访问，检查 Nginx 是否监听了 `0.0.0.0:8888` 而非 `127.0.0.1:8888`。
</details>

---

## 📂 项目结构

```
LightFile/
├── index.php          ← 唯一的程序文件
├── files/             ← 文件存储目录（需手动创建）
│   └── .gitkeep       ← 占位，保持目录纳入版本控制
├── README.md
├── LICENSE
├── .gitignore
└── screenshots/       ← 截图（可选）
```

---

## 🛠 技术栈

- **后端**: PHP 8.0+
- **前端**: HTML5 + CSS3 + Vanilla JS
- **图标**: [Google Material Icons](https://fonts.google.com/icons)（CDN）
- **存储**: 纯文件系统，零数据库
- **加密**: bcrypt（`PASSWORD_BCRYPT`）

---

## 🤝 贡献

欢迎提交 Issue 和 Pull Request！

1. Fork 本仓库
2. 创建功能分支：`git checkout -b feature/amazing-feature`
3. 提交更改：`git commit -m 'Add amazing feature'`
4. 推送分支：`git push origin feature/amazing-feature`
5. 提交 Pull Request

---

## 📄 许可证

本项目采用 [MIT License](LICENSE) 开源。

Copyright © 2026 ashaode123

---

<p align="center">
  <sub>Made with ❤️ for the lightweight web</sub>
</p>
