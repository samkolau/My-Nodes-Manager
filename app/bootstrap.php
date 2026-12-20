<?php
declare(strict_types=1);

const CONFIG_FILE = '/etc/my-nodes-manager/config.json';

function app_config(): array {
    static $config = null;
    if ($config !== null) return $config;
    if (!is_readable(CONFIG_FILE)) {
        http_response_code(500);
        exit('系统尚未安装或配置文件不可读。');
    }
    $data = json_decode((string)file_get_contents(CONFIG_FILE), true);
    if (!is_array($data)) {
        http_response_code(500);
        exit('系统配置文件格式错误。');
    }
    $config = $data;
    return $config;
}

function start_session(): void {
    $cfg = app_config();
    session_name($cfg['session_name'] ?? 'MYNODESSESSID');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/',
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'httponly' => true, 'samesite' => 'Strict'
    ]);
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();
}

function require_login(): void {
    start_session();
    if (empty($_SESSION['authenticated'])) {
        json_response(['ok' => false, 'error' => '需要登录'], 401);
    }
}

function json_response(array $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function require_csrf(): void {
    $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!is_string($token) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $token)) {
        json_response(['ok' => false, 'error' => 'CSRF 校验失败'], 403);
    }
}

function node_path(): string {
    $cfg = app_config();
    $path = $cfg['nodes_absolute_path'] ?? '';
    if (!is_string($path) || $path === '' || !str_starts_with($path, rtrim($cfg['web_root'], '/') . '/')) {
        throw new RuntimeException('节点文件路径配置无效，必须位于网站根目录内。');
    }
    return $path;
}

function run_converter(array $payload): array {
    $cfg = app_config();
    $script = dirname(__DIR__) . '/python/converter.py';
    $python = $cfg['python'] ?? '/usr/bin/python3';
    $cmd = escapeshellarg($python) . ' ' . escapeshellarg($script);
    $spec = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $proc = proc_open($cmd, $spec, $pipes);
    if (!is_resource($proc)) throw new RuntimeException('无法启动转换程序');
    fwrite($pipes[0], json_encode($payload, JSON_UNESCAPED_UNICODE));
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]); fclose($pipes[1]);
    $err = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $code = proc_close($proc);
    $result = json_decode((string)$out, true);
    if ($code !== 0 || !is_array($result)) throw new RuntimeException('节点转换失败：' . trim((string)$err));
    return $result;
}
