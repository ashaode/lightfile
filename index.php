<?php
/**
 * 单文件 PHP 文件管理器 — Termux / Nginx / PHP-FPM
 * ================================================================
 * 使用方法：
 *   1. 在 Termux 中运行命令生成 bcrypt 密码哈希：
 *        php -r "echo password_hash('你的密码', PASSWORD_BCRYPT) . PHP_EOL;"
 *   2. 将输出的哈希替换下方 $PASSWORD_HASH 的值
 *   3. 确保 files 目录存在且可写：
 *        mkdir -p /data/data/com.termux/files/usr/share/nginx/html/files
 *        chmod 755 /data/data/com.termux/files/usr/share/nginx/html/files
 *   4. 将此文件放到 Nginx 网站根目录并访问
 * ================================================================
 */

// ==================== 配置区 ====================
$USERNAME      = 'admin';                                 // 登录用户名
$PASSWORD_HASH = '';                                      // bcrypt 密码哈希（为空则进入设置向导）
$BASE_DIR      = '/data/data/com.termux/files/usr/share/nginx/html/files'; // 文件存储根目录
$SITE_NAME     = '文件管理器';                              // 站点名称
$MAX_UPLOAD_MB = 100;                                     // 单文件最大上传体积 (MB)
// ==================== 配置结束 ====================

// ---------- 初始化 ----------
session_name('FM_SESSION');
session_start();

// 自动创建 base_dir
if (!is_dir($BASE_DIR)) {
    mkdir($BASE_DIR, 0755, true);
}

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
define('CSRF_TOKEN', $_SESSION['csrf_token']);

// ---------- 密码设置向导 ----------
$show_setup = false;
if ($PASSWORD_HASH === '' && !isset($_SESSION['logged_in'])) {
    $show_setup = true;
    $setup_msg  = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['setup_password'])) {
        $pw = trim($_POST['setup_password']);
        if (strlen($pw) >= 4) {
            $generated_hash = password_hash($pw, PASSWORD_BCRYPT);
            $setup_msg = '<div class="setup-hash">生成的 bcrypt 哈希：<br><code>' . htmlspecialchars($generated_hash) . '</code><br><br>请将上方 <code>$PASSWORD_HASH</code> 的值替换为此哈希。</div>';
        } else {
            $setup_msg = '<div class="error-msg">密码至少 4 个字符</div>';
        }
    }
}

// ---------- 登录 / 登出 ----------
if (!$show_setup && !isset($_SESSION['logged_in'])) {
    $login_error = '';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
        if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== CSRF_TOKEN) {
            $login_error = '安全令牌无效，请刷新页面重试。';
        } elseif ($_POST['username'] === $USERNAME && password_verify($_POST['password'], $PASSWORD_HASH)) {
            session_regenerate_id(true);
            $_SESSION['logged_in'] = true;
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            header('Location: ' . $_SERVER['SCRIPT_NAME']);
            exit;
        } else {
            $login_error = '用户名或密码错误';
        }
    }
}

if (isset($_GET['logout'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 86400, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    header('Location: ' . $_SERVER['SCRIPT_NAME']);
    exit;
}

// ---------- 辅助函数 ----------

/** 安全地拼接路径，防止目录穿越 */
function safe_path(string $base, string $sub): string {
    $real_base = realpath($base);
    if ($real_base === false) return '';
    $full = realpath($base . '/' . $sub);
    if ($full === false) {
        // 路径尚不存在时手动拼接校验
        $full = $base . '/' . ltrim($sub, '/');
        $full = str_replace('\\', '/', $full);
        // 规范化
        $parts = explode('/', $full);
        $stack = [];
        foreach ($parts as $p) {
            if ($p === '.' || $p === '') continue;
            if ($p === '..') { array_pop($stack); continue; }
            $stack[] = $p;
        }
        $full = '/' . implode('/', $stack);
        if (strpos($full, str_replace('\\', '/', $real_base)) !== 0) return '';
        return $full;
    }
    if (strpos(str_replace('\\', '/', $full), str_replace('\\', '/', $real_base)) !== 0) return '';
    return $full;
}

/** 格式化文件大小 */
function format_size(int $bytes): string {
    if ($bytes >= 1 << 40) return number_format($bytes / (1 << 40), 1) . ' TB';
    if ($bytes >= 1 << 30) return number_format($bytes / (1 << 30), 1) . ' GB';
    if ($bytes >= 1 << 20) return number_format($bytes / (1 << 20), 1) . ' MB';
    if ($bytes >= 1 << 10) return number_format($bytes / (1 << 10), 1) . ' KB';
    return $bytes . ' B';
}

/** 根据扩展名返回 Material Icon */
function file_icon(string $name, bool $is_dir): string {
    if ($is_dir) return 'folder';
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $map = [
        'jpg' => 'image', 'jpeg' => 'image', 'png' => 'image', 'gif' => 'image',
        'webp' => 'image', 'svg' => 'image', 'bmp' => 'image', 'ico' => 'image',
        'mp4' => 'movie', 'mkv' => 'movie', 'avi' => 'movie', 'mov' => 'movie',
        'webm' => 'movie', 'flv' => 'movie',
        'mp3' => 'audio_file', 'wav' => 'audio_file', 'flac' => 'audio_file',
        'aac' => 'audio_file', 'ogg' => 'audio_file', 'm4a' => 'audio_file',
        'pdf' => 'picture_as_pdf',
        'zip' => 'folder_zip', 'rar' => 'folder_zip', '7z' => 'folder_zip',
        'tar' => 'folder_zip', 'gz' => 'folder_zip',
        'doc' => 'description', 'docx' => 'description',
        'xls' => 'table_chart', 'xlsx' => 'table_chart',
        'ppt' => 'slideshow', 'pptx' => 'slideshow',
        'txt' => 'article', 'md' => 'article', 'log' => 'article',
        'php' => 'code', 'js' => 'code', 'html' => 'code', 'css' => 'code',
        'py' => 'code', 'java' => 'code', 'cpp' => 'code', 'c' => 'code',
        'json' => 'data_object', 'xml' => 'data_object', 'yml' => 'data_object',
        'apk' => 'android',
    ];
    return $map[$ext] ?? 'insert_drive_file';
}

/** 获取文件图标颜色 */
function icon_color(string $name, bool $is_dir): string {
    if ($is_dir) return '#5f6368';
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    $c = [
        'jpg' => '#ea4335', 'jpeg' => '#ea4335', 'png' => '#ea4335', 'gif' => '#ea4335',
        'webp' => '#ea4335', 'svg' => '#ea4335',
        'mp4' => '#4285f4', 'mkv' => '#4285f4', 'avi' => '#4285f4', 'mov' => '#4285f4',
        'mp3' => '#fbbc04', 'wav' => '#fbbc04', 'flac' => '#fbbc04',
        'pdf' => '#ea4335',
        'zip' => '#795548', 'rar' => '#795548', '7z' => '#795548',
        'doc' => '#4285f4', 'docx' => '#4285f4',
        'xls' => '#34a853', 'xlsx' => '#34a853',
        'ppt' => '#f4511e', 'pptx' => '#f4511e',
        'php' => '#8892bf', 'js' => '#f7df1e', 'html' => '#e44d26', 'css' => '#1572b6',
        'py' => '#3572a5', 'json' => '#5f6368',
    ];
    return $c[$ext] ?? '#5f6368';
}

// ---------- 需要登录的操作 ----------
if (!$show_setup && !isset($_SESSION['logged_in'])) {
    // 输出登录页
    render_login_page($login_error ?? '');
    exit;
}

if ($show_setup) {
    render_setup_page($setup_msg);
    exit;
}

// ---------- 路由处理 ----------
$current_dir = isset($_GET['dir']) ? trim($_GET['dir'], '/') : '';
$action      = $_POST['action'] ?? $_GET['action'] ?? 'list';

// CSRF 校验（POST 操作）
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== CSRF_TOKEN) {
        json_response(false, '安全令牌无效');
    }
}

switch ($action) {

    // ---- 文件列表 ----
    case 'list':
    default:
        render_browser($current_dir);
        break;

    // ---- 上传文件 ----
    case 'upload':
        $target_dir = safe_path($BASE_DIR, $current_dir);
        if (!$target_dir || !is_dir($target_dir)) {
            json_response(false, '目录无效');
        }
        if (empty($_FILES['files'])) {
            json_response(false, '未选择文件');
        }
        $uploaded = 0;
        $errors   = [];
        $max_bytes = $MAX_UPLOAD_MB * 1024 * 1024;
        foreach ($_FILES['files']['error'] as $i => $err) {
            if ($err === UPLOAD_ERR_NO_FILE) continue;
            $name = $_FILES['files']['name'][$i];
            if ($err !== UPLOAD_ERR_OK) {
                $errors[] = "{$name}: 上传错误 (code {$err})";
                continue;
            }
            if ($_FILES['files']['size'][$i] > $max_bytes) {
                $errors[] = "{$name}: 文件超过 {$MAX_UPLOAD_MB}MB 限制";
                continue;
            }
            $safe_name = basename($name);
            $dest = $target_dir . '/' . $safe_name;
            if (move_uploaded_file($_FILES['files']['tmp_name'][$i], $dest)) {
                $uploaded++;
            } else {
                $errors[] = "{$name}: 保存失败";
            }
        }
        if ($uploaded > 0) {
            json_response(true, "成功上传 {$uploaded} 个文件" . (count($errors) ? '，部分失败' : ''));
        } else {
            json_response(false, implode('; ', $errors) ?: '上传失败');
        }
        break;

    // ---- 下载文件 ----
    case 'download':
        $file = $_GET['file'] ?? '';
        if ($file === '') {
            http_response_code(400);
            exit('缺少文件名');
        }
        $full = safe_path($BASE_DIR, $current_dir . '/' . $file);
        if (!$full || !is_file($full) || !is_readable($full)) {
            http_response_code(404);
            exit('文件不存在');
        }
        $filename = basename($full);
        $size = filesize($full);
        // 处理中文文件名
        $encoded = rawurlencode($filename);
        header('Content-Type: application/octet-stream');
        header("Content-Disposition: attachment; filename=\"{$filename}\"; filename*=UTF-8''{$encoded}");
        header('Content-Length: ' . $size);
        header('X-Content-Type-Options: nosniff');
        // 流式输出（支持大文件）
        $fp = fopen($full, 'rb');
        while (!feof($fp)) {
            echo fread($fp, 8192);
            flush();
        }
        fclose($fp);
        exit;

    // ---- 删除文件/文件夹 ----
    case 'delete':
        $file = $_POST['file'] ?? '';
        if ($file === '') json_response(false, '缺少文件名');
        $full = safe_path($BASE_DIR, $current_dir . '/' . $file);
        if (!$full || !file_exists($full)) json_response(false, '文件不存在');
        if ($full === realpath($BASE_DIR)) json_response(false, '不能删除根目录');
        $success = is_dir($full) ? delete_dir($full) : unlink($full);
        json_response($success, $success ? '已删除' : '删除失败');
        break;

    // ---- 新建文件夹 ----
    case 'mkdir':
        $name = trim($_POST['name'] ?? '');
        if ($name === '') json_response(false, '请输入文件夹名称');
        if (!preg_match('/^[^\/\\\\:*?"<>|]+$/u', $name)) json_response(false, '文件夹名包含非法字符');
        $target_dir = safe_path($BASE_DIR, $current_dir);
        if (!$target_dir || !is_dir($target_dir)) json_response(false, '目录无效');
        $new = $target_dir . '/' . $name;
        if (file_exists($new)) json_response(false, '已存在同名文件或文件夹');
        json_response(mkdir($new, 0755), mkdir($new, 0755) ? '文件夹已创建' : '创建失败');
        break;

    // ---- 重命名 ----
    case 'rename':
        $old_name = trim($_POST['old_name'] ?? '');
        $new_name = trim($_POST['new_name'] ?? '');
        if ($old_name === '' || $new_name === '') json_response(false, '名称不能为空');
        if (!preg_match('/^[^\/\\\\:*?"<>|]+$/u', $new_name)) json_response(false, '名称包含非法字符');
        $target_dir = safe_path($BASE_DIR, $current_dir);
        $old_full   = safe_path($BASE_DIR, $current_dir . '/' . $old_name);
        $new_full   = $target_dir . '/' . $new_name;
        if (!$old_full || !file_exists($old_full)) json_response(false, '原文件不存在');
        if ($old_full === realpath($BASE_DIR)) json_response(false, '不能重命名根目录');
        if (file_exists($new_full)) json_response(false, '已存在同名文件或文件夹');
        json_response(rename($old_full, $new_full), rename($old_full, $new_full) ? '已重命名' : '重命名失败');
        break;
}

// ---------- 函数定义 ----------

/** 递归删除目录 */
function delete_dir(string $dir): bool {
    if (!is_dir($dir)) return false;
    $items = array_diff(scandir($dir), ['.', '..']);
    foreach ($items as $item) {
        $path = $dir . '/' . $item;
        is_dir($path) ? delete_dir($path) : unlink($path);
    }
    return rmdir($dir);
}

/** JSON 响应 */
function json_response(bool $success, string $message): void {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => $success, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

/** 获取当前目录的文件列表 */
function get_file_list(string $base, string $subdir, string $sort_by = 'name', string $sort_order = 'asc'): array {
    $dir = safe_path($base, $subdir);
    if (!$dir || !is_dir($dir)) return [];
    $items = array_diff(scandir($dir), ['.', '..']);
    $dirs = [];
    $files = [];
    foreach ($items as $item) {
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            $dirs[] = ['name' => $item, 'is_dir' => true, 'size' => 0, 'mtime' => filemtime($path)];
        } else {
            $files[] = ['name' => $item, 'is_dir' => false, 'size' => filesize($path), 'mtime' => filemtime($path)];
        }
    }
    // 排序：目录在前
    $cmp = function($a, $b) use ($sort_by, $sort_order) {
        // 首先按类型排：目录在前
        if ($a['is_dir'] !== $b['is_dir']) return $a['is_dir'] ? -1 : 1;
        $mul = $sort_order === 'desc' ? -1 : 1;
        if ($sort_by === 'size') return ($a['size'] - $b['size']) * $mul;
        if ($sort_by === 'mtime') return ($a['mtime'] - $b['mtime']) * $mul;
        return strnatcasecmp($a['name'], $b['name']) * $mul;
    };
    usort($dirs, $cmp);
    usort($files, $cmp);
    return array_merge($dirs, $files);
}

/** 面包屑导航 */
function breadcrumb(string $subdir): array {
    if ($subdir === '') return [['name' => '根目录', 'path' => '']];
    $parts = explode('/', trim($subdir, '/'));
    $crumbs = [['name' => '根目录', 'path' => '']];
    $accum = '';
    foreach ($parts as $p) {
        $accum = ltrim($accum . '/' . $p, '/');
        $crumbs[] = ['name' => $p, 'path' => $accum];
    }
    return $crumbs;
}

// ==================== 页面渲染 ====================

function render_setup_page(string $msg): void {
    global $SITE_NAME;
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>初始设置 — <?php echo htmlspecialchars($SITE_NAME); ?></title>
<link rel="stylesheet" href="https://fonts.googleapis.com/icon?family=Material+Icons">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Noto Sans SC",sans-serif;background:#f8f9fa;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px}
.card{background:#fff;border-radius:16px;box-shadow:0 1px 3px rgba(0,0,0,.08),0 4px 16px rgba(0,0,0,.06);padding:40px;width:100%;max-width:520px}
h1{font-size:24px;font-weight:500;color:#202124;margin-bottom:8px}
.sub{font-size:14px;color:#5f6368;margin-bottom:24px;line-height:1.6}
.form-group{margin-bottom:20px}
label{display:block;font-size:13px;font-weight:500;color:#5f6368;margin-bottom:6px;text-transform:uppercase;letter-spacing:.5px}
input[type=password]{width:100%;padding:12px 16px;border:2px solid #dadce0;border-radius:10px;font-size:16px;outline:none;transition:border-color .2s;font-family:inherit}
input[type=password]:focus{border-color:#1a73e8}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:10px 24px;border-radius:24px;font-size:14px;font-weight:500;cursor:pointer;border:none;transition:all .2s;font-family:inherit}
.btn-primary{background:#1a73e8;color:#fff}
.btn-primary:hover{background:#1557b0;box-shadow:0 2px 8px rgba(26,115,232,.3)}
.setup-hash{background:#e8f5e9;border:1px solid #a5d6a7;border-radius:10px;padding:16px;margin-top:16px;font-size:13px;color:#1b5e20;word-break:break-all;line-height:1.8}
.setup-hash code{background:rgba(0,0,0,.06);padding:2px 6px;border-radius:4px;font-size:13px}
.error-msg{color:#d93025;font-size:13px;margin-bottom:12px;background:#fce8e6;padding:10px 14px;border-radius:8px}
</style>
</head>
<body>
<div class="card">
    <h1>🔐 初始设置</h1>
    <p class="sub"><strong><?php echo htmlspecialchars($SITE_NAME); ?></strong> 检测到密码尚未配置。<br>请输入您的新密码，系统将生成 bcrypt 哈希供您填入配置文件。</p>
    <?php echo $msg; ?>
    <form method="post">
        <div class="form-group">
            <label>设置密码 (至少 4 位)</label>
            <input type="password" name="setup_password" placeholder="请输入密码" required minlength="4" autofocus>
        </div>
        <button type="submit" class="btn btn-primary">生成哈希</button>
    </form>
</div>
</body>
</html>
    <?php
    exit;
}

function render_login_page(string $error): void {
    global $SITE_NAME;
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>登录 — <?php echo htmlspecialchars($SITE_NAME); ?></title>
<link rel="stylesheet" href="https://fonts.googleapis.com/icon?family=Material+Icons">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Noto Sans SC",sans-serif;background:#f8f9fa;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px}
.login-card{background:#fff;border-radius:16px;box-shadow:0 1px 3px rgba(0,0,0,.08),0 4px 16px rgba(0,0,0,.06);padding:48px 40px;width:100%;max-width:400px;text-align:center}
.logo{width:56px;height:56px;border-radius:14px;background:#e8f0fe;display:inline-flex;align-items:center;justify-content:center;margin-bottom:16px}
.logo .material-icons{font-size:32px;color:#1a73e8}
h1{font-size:22px;font-weight:500;color:#202124;margin-bottom:4px}
.sub{font-size:13px;color:#5f6368;margin-bottom:32px}
.form-group{margin-bottom:16px;text-align:left}
.form-group label{display:block;font-size:12px;font-weight:500;color:#5f6368;margin-bottom:4px;text-transform:uppercase;letter-spacing:.5px}
.form-group input{width:100%;padding:11px 14px;border:2px solid #dadce0;border-radius:10px;font-size:15px;outline:none;transition:border-color .2s;font-family:inherit}
.form-group input:focus{border-color:#1a73e8}
.btn{width:100%;padding:11px;border-radius:24px;font-size:15px;font-weight:500;cursor:pointer;border:none;transition:all .2s;font-family:inherit;margin-top:8px}
.btn-primary{background:#1a73e8;color:#fff}
.btn-primary:hover{background:#1557b0;box-shadow:0 2px 8px rgba(26,115,232,.3)}
.error{color:#d93025;font-size:13px;margin-bottom:16px;background:#fce8e6;padding:10px 14px;border-radius:8px;text-align:center}
</style>
</head>
<body>
<div class="login-card">
    <div class="logo"><span class="material-icons">folder_open</span></div>
    <h1><?php echo htmlspecialchars($SITE_NAME); ?></h1>
    <p class="sub">请输入密码以继续</p>
    <?php if ($error): ?><div class="error"><?php echo htmlspecialchars($error); ?></div><?php endif; ?>
    <form method="post">
        <input type="hidden" name="csrf_token" value="<?php echo CSRF_TOKEN; ?>">
        <div class="form-group">
            <label>用户名</label>
            <input type="text" name="username" placeholder="admin" required autocomplete="username">
        </div>
        <div class="form-group">
            <label>密码</label>
            <input type="password" name="password" placeholder="••••••" required autocomplete="current-password" autofocus>
        </div>
        <button type="submit" name="login" class="btn btn-primary">登 录</button>
    </form>
</div>
</body>
</html>
    <?php
    exit;
}

function render_browser(string $current_dir): void {
    global $BASE_DIR, $SITE_NAME, $MAX_UPLOAD_MB;
    $sort_by    = $_GET['sort'] ?? 'name';
    $sort_order = $_GET['order'] ?? 'asc';
    $search     = trim($_GET['search'] ?? '');
    $items      = get_file_list($BASE_DIR, $current_dir, $sort_by, $sort_order);
    $crumbs     = breadcrumb($current_dir);

    // 搜索过滤
    if ($search !== '') {
        $items = array_filter($items, function($item) use ($search) {
            return mb_stripos($item['name'], $search) !== false;
        });
        $items = array_values($items);
    }

    // 排序链接
    $toggle_order = $sort_order === 'asc' ? 'desc' : 'asc';
    $sort_link = function(string $col) use ($current_dir, $sort_by, $sort_order, $search) {
        $order = ($sort_by === $col && $sort_order === 'asc') ? 'desc' : 'asc';
        $q = http_build_query(['dir' => $current_dir, 'sort' => $col, 'order' => $order, 'search' => $search]);
        return '?' . $q;
    };
    $sort_arrow = function(string $col) use ($sort_by, $sort_order) {
        if ($sort_by !== $col) return '';
        return $sort_order === 'asc' ? ' <span class="sort-arrow">▲</span>' : ' <span class="sort-arrow">▼</span>';
    };

    // 当前页 URL（不包含 action）
    $page_url = '?' . http_build_query(['dir' => $current_dir, 'sort' => $sort_by, 'order' => $sort_order, 'search' => $search]);
    ?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?php echo htmlspecialchars($SITE_NAME); ?></title>
<link rel="stylesheet" href="https://fonts.googleapis.com/icon?family=Material+Icons">
<style>
/* ===== Reset & Base ===== */
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--blue:#1a73e8;--blue-hover:#1557b0;--gray-50:#f8f9fa;--gray-100:#f1f3f4;--gray-200:#e8eaed;--gray-300:#dadce0;--gray-500:#5f6368;--gray-700:#3c4043;--gray-900:#202124;--red:#d93025;--green:#1e8e3e;--shadow:0 1px 2px rgba(0,0,0,.06),0 1px 3px rgba(0,0,0,.1);--radius:12px;--transition:.2s ease}
body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,"Noto Sans SC","PingFang SC","Microsoft YaHei",sans-serif;background:var(--gray-50);color:var(--gray-900);min-height:100vh;padding-bottom:80px}

/* ===== Header ===== */
.header{background:#fff;border-bottom:1px solid var(--gray-200);position:sticky;top:0;z-index:100;box-shadow:0 1px 3px rgba(0,0,0,.04)}
.header-inner{max-width:1200px;margin:0 auto;padding:0 20px;display:flex;align-items:center;justify-content:space-between;height:56px}
.header-left{display:flex;align-items:center;gap:12px}
.header-logo{font-size:20px;font-weight:500;color:var(--gray-700);display:flex;align-items:center;gap:8px}
.header-logo .material-icons{color:var(--blue);font-size:28px}
.header-right{display:flex;align-items:center;gap:8px}
.user-btn{display:flex;align-items:center;gap:6px;padding:8px 16px;border-radius:20px;font-size:13px;color:var(--gray-500);text-decoration:none;transition:all var(--transition)}
.user-btn:hover{background:var(--gray-100);color:var(--gray-700)}

/* ===== Toolbar ===== */
.toolbar{max-width:1200px;margin:16px auto 8px;padding:0 20px;display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.search-box{flex:1;min-width:200px;position:relative}
.search-box .material-icons{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:var(--gray-500);font-size:20px;pointer-events:none}
.search-box input{width:100%;padding:9px 14px 9px 40px;border:2px solid var(--gray-300);border-radius:24px;font-size:14px;outline:none;transition:border-color var(--transition);font-family:inherit;background:#fff}
.search-box input:focus{border-color:var(--blue);box-shadow:0 1px 6px rgba(26,115,232,.15)}
.toolbar-btns{display:flex;gap:6px}
.tb-btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:20px;font-size:13px;font-weight:500;cursor:pointer;border:none;background:var(--gray-100);color:var(--gray-700);transition:all var(--transition);font-family:inherit;white-space:nowrap;text-decoration:none}
.tb-btn:hover{background:var(--gray-200)}
.tb-btn .material-icons{font-size:18px}

/* ===== Breadcrumb ===== */
.breadcrumb{max-width:1200px;margin:0 auto;padding:4px 20px;display:flex;align-items:center;gap:4px;flex-wrap:wrap}
.breadcrumb a{font-size:13px;color:var(--gray-500);text-decoration:none;padding:4px 8px;border-radius:6px;transition:all var(--transition)}
.breadcrumb a:hover{background:var(--gray-100);color:var(--blue)}
.breadcrumb .sep{color:var(--gray-300);font-size:18px;user-select:none}
.breadcrumb .current{font-size:13px;color:var(--gray-900);font-weight:500;padding:4px 8px}

/* ===== File List ===== */
.main{max-width:1200px;margin:0 auto;padding:8px 20px}
.table-header{display:grid;grid-template-columns:1fr 100px 140px 36px;gap:8px;padding:8px 16px;border-bottom:1px solid var(--gray-200);font-size:12px;font-weight:500;color:var(--gray-500);text-transform:uppercase;letter-spacing:.5px}
.table-header a{color:var(--gray-500);text-decoration:none;transition:color var(--transition)}
.table-header a:hover{color:var(--gray-900)}
.sort-arrow{font-size:10px}
.file-row{display:grid;grid-template-columns:1fr 100px 140px 36px;gap:8px;padding:10px 16px;border-radius:var(--radius);align-items:center;transition:background var(--transition);cursor:default}
.file-row:hover{background:#e8f0fe}
.file-row:active{background:#d2e3fc}
.file-link{display:flex;align-items:center;gap:12px;color:var(--gray-900);text-decoration:none;min-width:0}
.file-link .material-icons{flex-shrink:0;font-size:24px}
.file-name{font-size:14px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.file-size{font-size:13px;color:var(--gray-500);text-align:right}
.file-date{font-size:13px;color:var(--gray-500);text-align:right}
.file-actions{display:flex;gap:2px}
.act-btn{display:inline-flex;align-items:center;justify-content:center;width:32px;height:32px;border-radius:50%;border:none;background:transparent;color:var(--gray-500);cursor:pointer;transition:all var(--transition);font-family:inherit}
.act-btn:hover{background:rgba(0,0,0,.06);color:var(--gray-900)}
.act-btn .material-icons{font-size:18px}
.act-btn.danger:hover{background:#fce8e6;color:var(--red)}
.empty-state{text-align:center;padding:60px 20px;color:var(--gray-500)}
.empty-state .material-icons{font-size:64px;color:var(--gray-300);display:block;margin:0 auto 16px}
.empty-state h3{font-size:18px;font-weight:400;margin-bottom:8px}
.empty-state p{font-size:13px}

/* ===== FAB ===== */
.fab{position:fixed;bottom:24px;right:24px;width:56px;height:56px;border-radius:50%;background:var(--blue);color:#fff;border:none;cursor:pointer;box-shadow:0 4px 12px rgba(26,115,232,.4);display:flex;align-items:center;justify-content:center;transition:all var(--transition);z-index:200}
.fab:hover{background:var(--blue-hover);box-shadow:0 6px 20px rgba(26,115,232,.5);transform:scale(1.05)}
.fab .material-icons{font-size:28px}

/* ===== Modal ===== */
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:300;align-items:center;justify-content:center;padding:20px}
.modal-overlay.active{display:flex}
.modal{background:#fff;border-radius:16px;padding:24px;width:100%;max-width:420px;box-shadow:0 8px 40px rgba(0,0,0,.15)}
.modal h3{font-size:18px;font-weight:500;margin-bottom:16px;color:var(--gray-900)}
.modal .form-group{margin-bottom:14px}
.modal .form-group label{display:block;font-size:12px;font-weight:500;color:var(--gray-500);margin-bottom:4px;text-transform:uppercase;letter-spacing:.5px}
.modal .form-group input{width:100%;padding:10px 14px;border:2px solid var(--gray-300);border-radius:8px;font-size:14px;outline:none;transition:border-color var(--transition);font-family:inherit}
.modal .form-group input:focus{border-color:var(--blue)}
.modal-actions{display:flex;gap:8px;justify-content:flex-end;margin-top:20px}
.modal-btn{padding:8px 20px;border-radius:20px;font-size:14px;font-weight:500;cursor:pointer;border:none;transition:all var(--transition);font-family:inherit}
.modal-btn-cancel{background:var(--gray-100);color:var(--gray-700)}
.modal-btn-cancel:hover{background:var(--gray-200)}
.modal-btn-confirm{background:var(--blue);color:#fff}
.modal-btn-confirm:hover{background:var(--blue-hover)}
.modal-btn-danger{background:var(--red);color:#fff}
.modal-btn-danger:hover{background:#c62828}

/* ===== Toast ===== */
.toast-container{position:fixed;bottom:24px;left:50%;transform:translateX(-50%);z-index:999;display:flex;flex-direction:column;gap:8px;pointer-events:none}
.toast{padding:12px 20px;border-radius:24px;font-size:14px;color:#fff;box-shadow:0 4px 12px rgba(0,0,0,.15);animation:toastIn .3s ease;pointer-events:auto;white-space:nowrap}
.toast.success{background:#1e8e3e}
.toast.error{background:#d93025}
@keyframes toastIn{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:translateY(0)}}

/* ===== Upload Drop Zone ===== */
.drop-zone{border:2px dashed var(--gray-300);border-radius:var(--radius);padding:32px;text-align:center;color:var(--gray-500);margin-bottom:12px;transition:all var(--transition);cursor:pointer}
.drop-zone.drag-over{border-color:var(--blue);background:#e8f0fe;color:var(--blue)}
.drop-zone .material-icons{font-size:40px;display:block;margin:0 auto 8px}
.drop-zone p{font-size:13px}

/* ===== Responsive ===== */
@media(max-width:768px){
  .table-header{grid-template-columns:1fr 70px 110px 36px;padding:8px 12px}
  .file-row{grid-template-columns:1fr 70px 110px 36px;padding:8px 12px}
  .toolbar{flex-direction:column;align-items:stretch}
  .toolbar-btns{justify-content:flex-end}
  .fab{bottom:16px;right:16px;width:48px;height:48px}
}
@media(max-width:480px){
  .table-header .file-date{display:none}
  .file-row .file-date{display:none}
  .table-header{grid-template-columns:1fr 60px 36px}
  .file-row{grid-template-columns:1fr 60px 36px}
  .header-logo{font-size:17px}
}
</style>
</head>
<body>

<!-- Header -->
<header class="header">
    <div class="header-inner">
        <div class="header-left">
            <span class="header-logo">
                <span class="material-icons">folder_open</span>
                <?php echo htmlspecialchars($SITE_NAME); ?>
            </span>
        </div>
        <div class="header-right">
            <a href="<?php echo $_SERVER['SCRIPT_NAME']; ?>?logout=1" class="user-btn">
                <span class="material-icons" style="font-size:18px">logout</span>
                退出
            </a>
        </div>
    </div>
</header>

<!-- Toolbar -->
<div class="toolbar">
    <div class="search-box">
        <span class="material-icons">search</span>
        <input type="text" id="searchInput" placeholder="搜索文件…" value="<?php echo htmlspecialchars($search); ?>" onchange="doSearch(this.value)">
    </div>
    <div class="toolbar-btns">
        <button class="tb-btn" onclick="openModal('mkdir')">
            <span class="material-icons">create_new_folder</span> 新建文件夹
        </button>
        <button class="tb-btn" onclick="document.getElementById('fileInput').click()">
            <span class="material-icons">upload</span> 上传
        </button>
    </div>
</div>

<!-- Breadcrumb -->
<div class="breadcrumb">
    <?php foreach ($crumbs as $i => $c):
        $is_last = $i === count($crumbs) - 1;
        if ($is_last): ?>
            <span class="current"><?php echo htmlspecialchars($c['name']); ?></span>
        <?php else: ?>
            <a href="?dir=<?php echo urlencode($c['path']); ?>"><?php echo htmlspecialchars($c['name']); ?></a>
            <span class="sep">›</span>
        <?php endif;
    endforeach; ?>
</div>

<!-- File List -->
<main class="main">
    <!-- Drop zone for upload -->
    <div class="drop-zone" id="dropZone" onclick="document.getElementById('fileInput').click()">
        <span class="material-icons">cloud_upload</span>
        <p>点击或拖拽文件到此处上传（单文件最大 <?php echo $MAX_UPLOAD_MB; ?>MB）</p>
    </div>
    <input type="file" id="fileInput" multiple style="display:none" onchange="uploadFiles(this.files)">

    <?php if (empty($items)): ?>
    <div class="empty-state">
        <span class="material-icons">folder_off</span>
        <h3>此文件夹为空</h3>
        <p>上传文件或创建文件夹开始使用</p>
    </div>
    <?php else: ?>
    <!-- Table Header -->
    <div class="table-header">
        <a href="<?php echo $sort_link('name'); ?>">名称<?php echo $sort_arrow('name'); ?></a>
        <a href="<?php echo $sort_link('size'); ?>">大小<?php echo $sort_arrow('size'); ?></a>
        <a href="<?php echo $sort_link('mtime'); ?>">修改日期<?php echo $sort_arrow('mtime'); ?></a>
        <span></span>
    </div>

    <?php foreach ($items as $item):
        $enc_name = htmlspecialchars($item['name']);
        $icon = file_icon($item['name'], $item['is_dir']);
        $color = icon_color($item['name'], $item['is_dir']);
        $size_str = $item['is_dir'] ? '—' : format_size($item['size']);
        $date_str = date('Y-m-d H:i', $item['mtime']);
        if ($item['is_dir']) {
            $target_dir = ltrim($current_dir . '/' . $item['name'], '/');
            $click_url = '?dir=' . urlencode($target_dir);
            $click_attr = '';
        } else {
            $click_url = '?action=download&dir=' . urlencode($current_dir) . '&file=' . urlencode($item['name']);
            $click_attr = '';
        }
    ?>
    <div class="file-row">
        <a href="<?php echo $click_url; ?>" class="file-link" <?php echo $click_attr; ?>>
            <span class="material-icons" style="color:<?php echo $color; ?>"><?php echo $icon; ?></span>
            <span class="file-name" title="<?php echo $enc_name; ?>"><?php echo $enc_name; ?></span>
        </a>
        <div class="file-size"><?php echo $size_str; ?></div>
        <div class="file-date"><?php echo $date_str; ?></div>
        <div class="file-actions">
            <button class="act-btn" title="重命名" onclick="event.stopPropagation();openRename('<?php echo addslashes($item['name']); ?>')">
                <span class="material-icons">edit</span>
            </button>
            <button class="act-btn danger" title="删除" onclick="event.stopPropagation();confirmDelete('<?php echo addslashes($item['name']); ?>')">
                <span class="material-icons">delete</span>
            </button>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</main>

<!-- FAB (移动端快捷上传) -->
<button class="fab" title="上传文件" onclick="document.getElementById('fileInput').click()">
    <span class="material-icons">add</span>
</button>

<!-- New Folder Modal -->
<div class="modal-overlay" id="modalMkdir">
    <div class="modal">
        <h3>新建文件夹</h3>
        <div class="form-group">
            <label>文件夹名称</label>
            <input type="text" id="mkdirName" placeholder="新文件夹" autocomplete="off">
        </div>
        <div class="modal-actions">
            <button class="modal-btn modal-btn-cancel" onclick="closeModal('mkdir')">取消</button>
            <button class="modal-btn modal-btn-confirm" onclick="doMkdir()">创建</button>
        </div>
    </div>
</div>

<!-- Rename Modal -->
<div class="modal-overlay" id="modalRename">
    <div class="modal">
        <h3>重命名</h3>
        <input type="hidden" id="renameOld">
        <div class="form-group">
            <label>新名称</label>
            <input type="text" id="renameNew" placeholder="输入新名称" autocomplete="off">
        </div>
        <div class="modal-actions">
            <button class="modal-btn modal-btn-cancel" onclick="closeModal('rename')">取消</button>
            <button class="modal-btn modal-btn-confirm" onclick="doRename()">确认</button>
        </div>
    </div>
</div>

<!-- Delete Confirm Modal -->
<div class="modal-overlay" id="modalDelete">
    <div class="modal">
        <h3>确认删除</h3>
        <p style="font-size:14px;color:var(--gray-500);margin-bottom:16px">
            确定要删除 <strong id="deleteName" style="color:var(--gray-900)"></strong> 吗？此操作不可撤销。
        </p>
        <input type="hidden" id="deleteFile">
        <div class="modal-actions">
            <button class="modal-btn modal-btn-cancel" onclick="closeModal('delete')">取消</button>
            <button class="modal-btn modal-btn-danger" onclick="doDelete()">删除</button>
        </div>
    </div>
</div>

<!-- Toast Container -->
<div class="toast-container" id="toastContainer"></div>

<script>
const SCRIPT_URL = <?php echo json_encode($_SERVER['SCRIPT_NAME']); ?>;
const CURRENT_DIR = <?php echo json_encode($current_dir); ?>;
const CSRF_TOKEN = <?php echo json_encode(CSRF_TOKEN); ?>;

// ==== Search ====
function doSearch(q) {
    const params = new URLSearchParams(window.location.search);
    if (q) params.set('search', q); else params.delete('search');
    params.delete('action');
    window.location.search = params.toString();
}

// ==== Modal ====
function openModal(type) {
    document.getElementById('modal' + type.charAt(0).toUpperCase() + type.slice(1)).classList.add('active');
    if (type === 'mkdir') {
        document.getElementById('mkdirName').value = '';
        setTimeout(() => document.getElementById('mkdirName').focus(), 100);
    }
}
function closeModal(type) {
    document.getElementById('modal' + type.charAt(0).toUpperCase() + type.slice(1)).classList.remove('active');
}

// ==== Rename ====
function openRename(name) {
    document.getElementById('renameOld').value = name;
    document.getElementById('renameNew').value = name;
    document.getElementById('modalRename').classList.add('active');
    setTimeout(() => document.getElementById('renameNew').focus(), 100);
    setTimeout(() => document.getElementById('renameNew').select(), 150);
}
function doRename() {
    const oldName = document.getElementById('renameOld').value;
    const newName = document.getElementById('renameNew').value.trim();
    if (!newName || newName === oldName) { closeModal('rename'); return; }
    postAction('rename', { old_name: oldName, new_name: newName });
}

// ==== Delete ====
function confirmDelete(name) {
    document.getElementById('deleteFile').value = name;
    document.getElementById('deleteName').textContent = name;
    document.getElementById('modalDelete').classList.add('active');
}
function doDelete() {
    postAction('delete', { file: document.getElementById('deleteFile').value });
}

// ==== Mkdir ====
function doMkdir() {
    const name = document.getElementById('mkdirName').value.trim();
    if (!name) { closeModal('mkdir'); return; }
    postAction('mkdir', { name: name });
}

// ==== Upload ====
function uploadFiles(files) {
    if (!files.length) return;
    const formData = new FormData();
    formData.append('action', 'upload');
    formData.append('csrf_token', CSRF_TOKEN);
    for (const f of files) formData.append('files[]', f);
    const url = SCRIPT_URL + '?dir=' + encodeURIComponent(CURRENT_DIR);
    fetch(url, { method: 'POST', body: formData })
        .then(r => r.json())
        .then(data => { toast(data.message, data.success); if (data.success) setTimeout(() => location.reload(), 800); })
        .catch(() => toast('上传请求失败', false));
    document.getElementById('fileInput').value = '';
}

// ==== AJAX POST ====
function postAction(action, data) {
    data.action = action;
    data.csrf_token = CSRF_TOKEN;
    const formData = new FormData();
    for (const k in data) formData.append(k, data[k]);
    const url = action === 'upload'
        ? SCRIPT_URL + '?dir=' + encodeURIComponent(CURRENT_DIR)
        : SCRIPT_URL + '?dir=' + encodeURIComponent(CURRENT_DIR);
    fetch(url, { method: 'POST', body: formData })
        .then(r => r.json())
        .then(data => {
            toast(data.message, data.success);
            closeModal(action === 'mkdir' ? 'mkdir' : (action === 'rename' ? 'rename' : 'delete'));
            if (data.success) setTimeout(() => location.reload(), 600);
        })
        .catch(() => toast('操作失败', false));
}

// ==== Toast ====
function toast(message, success) {
    const container = document.getElementById('toastContainer');
    const el = document.createElement('div');
    el.className = 'toast ' + (success ? 'success' : 'error');
    el.textContent = message;
    container.appendChild(el);
    setTimeout(() => { el.style.opacity = '0'; el.style.transition = 'opacity .3s'; setTimeout(() => el.remove(), 300); }, 2500);
}

// ==== Drag & Drop ====
const dropZone = document.getElementById('dropZone');
['dragenter','dragover'].forEach(e => dropZone.addEventListener(e, ev => { ev.preventDefault(); dropZone.classList.add('drag-over'); }));
['dragleave','drop'].forEach(e => dropZone.addEventListener(e, ev => { ev.preventDefault(); dropZone.classList.remove('drag-over'); }));
dropZone.addEventListener('drop', ev => { const files = ev.dataTransfer.files; if (files.length) uploadFiles(files); });

// ==== Keyboard shortcuts ====
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        ['delete','rename','mkdir'].forEach(t => closeModal(t));
    }
    if (e.key === 'Enter') {
        if (document.getElementById('modalMkdir').classList.contains('active')) doMkdir();
        if (document.getElementById('modalRename').classList.contains('active')) doRename();
    }
});

// Close modals on overlay click
document.querySelectorAll('.modal-overlay').forEach(overlay => {
    overlay.addEventListener('click', function(e) {
        if (e.target === this) this.classList.remove('active');
    });
});
</script>
</body>
</html>
    <?php
}
