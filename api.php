<?php
declare(strict_types=1);
require_once '/opt/my-nodes-manager/app/bootstrap.php';
start_session();
require_login();

function read_body(): array {
    $data = json_decode((string)file_get_contents('php://input'), true);
    return is_array($data) ? $data : [];
}
function load_nodes(): array {
    $p = node_path();
    if (!is_file($p)) return [];
    $r = run_converter(['action'=>'yaml', 'text'=>(string)file_get_contents($p)]);
    return $r['nodes'] ?? [];
}
function save_nodes(array $nodes): void {
    $p = node_path();
    $r = run_converter(['action'=>'dump', 'nodes'=>array_values($nodes)]);
    $yaml = $r['yaml'] ?? null;
    if (!is_string($yaml)) throw new RuntimeException('YAML 序列化失败');
    $dir = dirname($p);
    if (!is_dir($dir) || !is_writable($dir)) throw new RuntimeException('节点目录不可写');
    $tmp = tempnam($dir, '.nodes-');
    if ($tmp === false) throw new RuntimeException('无法创建临时文件');
    try {
        file_put_contents($tmp, $yaml, LOCK_EX);
        chmod($tmp, 0660);
        if (!rename($tmp, $p)) throw new RuntimeException('原子替换节点文件失败');
    } finally { if (is_file($tmp)) @unlink($tmp); }
}
function fingerprint(array $node): string {
    unset($node['name'], $node['udp']);
    $sort = function (&$v) use (&$sort) {
        if (!is_array($v)) return;
        foreach ($v as &$x) $sort($x);
        if (!array_is_list($v)) ksort($v);
    };
    $sort($node);
    return hash('sha256', json_encode($node, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
}
function dedupe_append(array $old, array $new): array {
    $seen = [];
    foreach ($old as $n) $seen[fingerprint($n)] = true;
    $added = 0; $duplicates = 0;
    foreach ($new as $n) {
        if (!is_array($n) || empty($n['name']) || empty($n['type']) || empty($n['server']) || empty($n['port'])) continue;
        $key = fingerprint($n);
        if (isset($seen[$key])) { $duplicates++; continue; }
        $old[] = $n; $seen[$key] = true; $added++;
    }
    return [$old, $added, $duplicates];
}
function validate_node(array $node): array {
    foreach (['name', 'type', 'server', 'port'] as $key) {
        if (!isset($node[$key]) || trim((string)$node[$key]) === '') {
            throw new InvalidArgumentException($key . ' 必填');
        }
    }
    $port = filter_var($node['port'], FILTER_VALIDATE_INT);
    if ($port === false || $port < 1 || $port > 65535) {
        throw new InvalidArgumentException('端口必须是 1-65535 之间的整数');
    }
    $node['port'] = $port;
    $type = strtolower((string)$node['type']);
    $allowed = ['vless', 'vmess', 'trojan', 'ss', 'hysteria2', 'anytls', 'tuic'];
    if (!in_array($type, $allowed, true)) {
        throw new InvalidArgumentException('不支持的节点协议：' . $type);
    }
    $node['type'] = $type;
    $required = match ($type) {
        'vless', 'vmess' => ['uuid'],
        'trojan', 'ss', 'hysteria2', 'anytls' => ['password'],
        'tuic' => ['uuid', 'password'],
    };
    foreach ($required as $key) {
        if (!isset($node[$key]) || trim((string)$node[$key]) === '') {
            throw new InvalidArgumentException($key . ' 必填');
        }
    }
    if ($type === 'ss' && empty($node['cipher'])) {
        throw new InvalidArgumentException('cipher 必填');
    }
    if ($type === 'vmess') {
        $alterId = filter_var($node['alterId'] ?? 0, FILTER_VALIDATE_INT);
        if ($alterId === false || $alterId < 0) {
            throw new InvalidArgumentException('VMess AlterID 必须是非负整数');
        }
        $node['alterId'] = $alterId;
    }
    if ($type === 'vless' && isset($node['network']) && !in_array($node['network'], ['tcp', 'ws', 'grpc'], true)) {
        throw new InvalidArgumentException('VLESS 传输方式仅支持 TCP、WS、gRPC');
    }
    if ($type === 'vmess' && isset($node['network']) && !in_array($node['network'], ['ws', 'grpc'], true)) {
        throw new InvalidArgumentException('VMess 传输方式仅支持 TCP、WS、gRPC');
    }
    return $node;
}
function csrf_guard(): void { require_csrf(); }

try {
    $method = $_SERVER['REQUEST_METHOD'];
    if ($method === 'GET') {
        $nodes = load_nodes();
        $cfg = app_config();
        json_response(['ok'=>true, 'nodes'=>$nodes, 'count'=>count($nodes),
            'download_url'=>'/' . implode('/', array_map('rawurlencode', explode('/', trim($cfg['nodes_relative_dir'], '/')))) . '/' . rawurlencode($cfg['nodes_filename']),
            'settings'=>['nodes_relative_dir'=>$cfg['nodes_relative_dir'], 'nodes_filename'=>$cfg['nodes_filename']]]);
    }
    csrf_guard();
    $lock = fopen('/var/backups/my-nodes-manager/nodes.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) throw new RuntimeException('无法取得节点文件写入锁');
    $body = read_body();
    $action = $body['action'] ?? '';
    $nodes = load_nodes();

    if ($action === 'import_links') {
        $parsed = run_converter(['action'=>'parse', 'text'=>(string)($body['text'] ?? '')]);
        [$nodes, $added, $duplicates] = dedupe_append($nodes, $parsed['nodes'] ?? []);
        if ($added) save_nodes($nodes);
        json_response(['ok'=>true, 'added'=>$added, 'duplicates'=>$duplicates, 'errors'=>$parsed['errors'] ?? [], 'count'=>count($nodes)]);
    }
    if ($action === 'import_yaml') {
        $parsed = run_converter(['action'=>'yaml', 'text'=>(string)($body['text'] ?? '')]);
        [$nodes, $added, $duplicates] = dedupe_append($nodes, $parsed['nodes'] ?? []);
        if ($added) save_nodes($nodes);
        json_response(['ok'=>true, 'added'=>$added, 'duplicates'=>$duplicates, 'count'=>count($nodes)]);
    }
    if ($action === 'add') {
        $node = $body['node'] ?? [];
        if (!is_array($node)) json_response(['ok'=>false,'error'=>'节点数据格式无效'], 400);
        try { $node = validate_node($node); }
        catch (InvalidArgumentException $e) { json_response(['ok'=>false,'error'=>$e->getMessage()], 400); }
        [$nodes, $added, $duplicates] = dedupe_append($nodes, [$node]);
        if ($added) save_nodes($nodes);
        json_response(['ok'=>true, 'added'=>$added, 'duplicates'=>$duplicates, 'count'=>count($nodes)]);
    }
    if ($action === 'edit') {
        $i = filter_var($body['index'] ?? null, FILTER_VALIDATE_INT);
        $node = $body['node'] ?? null;
        if ($i === false || !isset($nodes[$i]) || !is_array($node)) json_response(['ok'=>false,'error'=>'节点或索引无效'], 400);
        try { $node = validate_node($node); }
        catch (InvalidArgumentException $e) { json_response(['ok'=>false,'error'=>$e->getMessage()], 400); }
        $nodes[$i] = $node; save_nodes($nodes);
        json_response(['ok'=>true]);
    }
    if ($action === 'delete_many') {
        $indexes = $body['indexes'] ?? [];
        if (!is_array($indexes) || count($indexes) > 5000) json_response(['ok'=>false,'error'=>'批量删除参数无效'], 400);
        $clean = [];
        foreach ($indexes as $value) {
            $i = filter_var($value, FILTER_VALIDATE_INT);
            if ($i === false || $i < 0) json_response(['ok'=>false,'error'=>'批量删除索引无效'], 400);
            $clean[] = $i;
        }
        $indexes = array_values(array_unique($clean));
        rsort($indexes);
        $deleted = 0;
        foreach ($indexes as $i) {
            if (isset($nodes[$i])) { array_splice($nodes, $i, 1); $deleted++; }
        }
        if ($deleted) save_nodes($nodes);
        json_response(['ok'=>true, 'deleted'=>$deleted, 'count'=>count($nodes)]);
    }
    if ($action === 'clear_all') {
        $deleted = count($nodes);
        if ($deleted) save_nodes([]);
        json_response(['ok'=>true, 'deleted'=>$deleted, 'count'=>0]);
    }
    if ($action === 'delete') {
        $i = filter_var($body['index'] ?? null, FILTER_VALIDATE_INT);
        if ($i === false || !isset($nodes[$i])) json_response(['ok'=>false,'error'=>'节点索引无效'], 400);
        array_splice($nodes, $i, 1); save_nodes($nodes);
        json_response(['ok'=>true, 'count'=>count($nodes)]);
    }
    if ($action === 'settings') {
        $cfg = app_config();
        $dir = (string)($body['nodes_relative_dir'] ?? '');
        $file = (string)($body['nodes_filename'] ?? '');
        if (!preg_match('#^[A-Za-z0-9._/-]+$#', $dir) || str_starts_with($dir, '/') || preg_match('#(^|/)\.\.(/|$)#', $dir)
            || !preg_match('/^[A-Za-z0-9._-]+$/', $file)) json_response(['ok'=>false,'error'=>'目录或文件名不合法'], 400);
        $newPath = rtrim($cfg['web_root'], '/') . '/' . $dir . '/' . $file;
        if (!str_starts_with($newPath, rtrim($cfg['web_root'], '/') . '/')) json_response(['ok'=>false,'error'=>'路径必须位于网站根目录内'], 400);
        if ($newPath !== node_path()) {
            $targetDir = dirname($newPath);
            if (!is_dir($targetDir) && !mkdir($targetDir, 0750, true)) throw new RuntimeException('无法创建目标目录');
            $webRootReal = realpath($cfg['web_root']);
            $targetDirReal = realpath($targetDir);
            if ($webRootReal === false || $targetDirReal === false || !str_starts_with($targetDirReal . '/', rtrim($webRootReal, '/') . '/')) {
                throw new RuntimeException('目标目录不能通过符号链接逃逸网站根目录');
            }
            if (file_exists($newPath)) json_response(['ok'=>false,'error'=>'目标文件已存在，拒绝覆盖'], 409);
            $backupDir = '/var/backups/my-nodes-manager';
            if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true)) throw new RuntimeException('无法创建安全备份目录');
            $backup = $backupDir . '/nodes-' . date('YmdHis') . '-' . bin2hex(random_bytes(3)) . '.bak';
            if (!copy(node_path(), $backup)) throw new RuntimeException('备份旧节点文件失败');
            chmod($backup, 0600);
            if (!copy(node_path(), $newPath)) throw new RuntimeException('复制节点文件失败');
            chmod($newPath, 0660);
            $oldPath = node_path();
            $cfg['nodes_relative_dir'] = $dir;
            $cfg['nodes_filename'] = $file;
            $cfg['nodes_absolute_path'] = $newPath;
            $configTmp = CONFIG_FILE . '.tmp';
            if (file_put_contents($configTmp, json_encode($cfg, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) . "\n", LOCK_EX) === false) {
                @unlink($newPath);
                throw new RuntimeException('写入新配置失败；旧节点文件仍保留');
            }
            chmod($configTmp, 0640);
            if (!rename($configTmp, CONFIG_FILE)) { @unlink($newPath); throw new RuntimeException('更新配置失败，旧文件备份已保留'); }
            if (is_file($oldPath) && !unlink($oldPath)) throw new RuntimeException('新路径已启用，但旧文件未能删除；请手动检查旧路径。');
        }
        json_response(['ok'=>true, 'message'=>'路径设置已更新；请同步更新 Padavan 中的订阅地址。']);
    }
    json_response(['ok'=>false, 'error'=>'未知操作'], 400);
} catch (Throwable $e) {
    json_response(['ok'=>false, 'error'=>$e->getMessage()], 500);
}
