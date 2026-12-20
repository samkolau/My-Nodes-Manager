<?php
declare(strict_types=1);
require_once '/opt/my-nodes-manager/app/bootstrap.php';
start_session();

if (isset($_GET['logout'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time()-42000, $p['path'], '', $p['secure'], $p['httponly']);
    }
    session_destroy();
    header('Location: ./'); exit;
}
if (empty($_SESSION['login_csrf'])) $_SESSION['login_csrf'] = bin2hex(random_bytes(32));
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $submittedToken = (string)($_POST['csrf'] ?? '');
    if (!hash_equals((string)$_SESSION['login_csrf'], $submittedToken)) {
        $error = '登录请求校验失败，请刷新页面重试';
    }
    $cfg = app_config();
    $user = (string)($_POST['username'] ?? '');
    $pass = (string)($_POST['password'] ?? '');
    if ($error === '' && hash_equals((string)$cfg['admin_username'], $user) && password_verify($pass, (string)$cfg['admin_password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['authenticated'] = true;
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        header('Location: ./'); exit;
    }
    usleep(400000);
    $error = '用户名或密码错误';
}
$loggedIn = !empty($_SESSION['authenticated']);
if ($loggedIn && empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
?><!doctype html>
<html lang="zh-CN"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>My Nodes Manager</title>
<style>
:root{color-scheme:dark;--bg:#0b1220;--panel:#121c2d;--line:#26364e;--muted:#9aabc2;--accent:#5ca9ff;--good:#45c58a;--bad:#ff7070}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:#e8eef7;font:15px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif}
.wrap{max-width:1120px;margin:32px auto;padding:0 18px}.panel{background:var(--panel);border:1px solid var(--line);border-radius:14px;padding:20px;margin:16px 0}
h1,h2{margin:0 0 14px}h1{font-size:25px}.muted{color:var(--muted)}input,textarea,button{font:inherit}input,textarea{width:100%;background:#0b1423;color:#e8eef7;border:1px solid var(--line);border-radius:8px;padding:10px;margin:5px 0 12px}textarea{min-height:130px;font-family:ui-monospace,monospace}
button,.btn{background:#1c6fc0;color:white;border:0;border-radius:8px;padding:9px 14px;cursor:pointer;text-decoration:none;display:inline-block}button.secondary{background:#34445b}button.danger{background:#9b343c}.row{display:flex;gap:10px;align-items:center;flex-wrap:wrap}.row>*{flex:1}.stats{display:flex;gap:12px}.stat{background:#0b1423;padding:12px;border-radius:9px;flex:1}.stat b{font-size:24px;display:block}.node{display:grid;grid-template-columns:24px minmax(0,1fr) auto auto;gap:12px;align-items:center;padding:13px 0;border-bottom:1px solid var(--line)}.node:last-child{border:0}.node-check,.select-all input{width:auto;margin:0;accent-color:var(--accent)}.bulkbar{display:flex;gap:10px;align-items:center;flex-wrap:wrap;padding:4px 0 12px}.select-all{display:flex;gap:7px;align-items:center}.bulkbar button:disabled{opacity:.4;cursor:not-allowed}.tag{font-size:12px;color:#a9d4ff;background:#183451;padding:3px 8px;border-radius:20px}.hidden{display:none}.notice{padding:10px;border-radius:8px;background:#173b32;color:#a8f0cf;margin:10px 0}.error{background:#48252a;color:#ffc2c2}.top{display:flex;justify-content:space-between;align-items:center;gap:10px}.login{max-width:420px;margin:10vh auto}.actions{display:flex;gap:7px}.actions button{padding:6px 10px}
@media(max-width:650px){.node{grid-template-columns:24px minmax(0,1fr)}.node>.tag,.node>.actions{grid-column:2}.stats{flex-direction:column}.top{align-items:flex-start;flex-direction:column}}
</style></head><body><main class="wrap">
<?php if (!$loggedIn): ?>
<section class="panel login"><h1>My Nodes Manager</h1><p class="muted">管理员登录</p><?php if ($error): ?><div class="notice error"><?=htmlspecialchars($error)?></div><?php endif; ?>
<form method="post"><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['login_csrf'], ENT_QUOTES)?>"><label>用户名</label><input name="username" autocomplete="username" required><label>密码</label><input type="password" name="password" autocomplete="current-password" required><button name="login" value="1">登录</button></form></section>
<?php else: ?>
<header class="top"><div><h1>My Nodes Manager</h1><div class="muted">Clash / Mihomo 节点管理</div></div><a class="btn" href="?logout=1">退出登录</a></header>
<div id="notice"></div>
<section class="panel"><div class="stats"><div class="stat"><b id="count">—</b><span class="muted">节点总数</span></div><div class="stat"><b id="urlState">—</b><span class="muted">下载状态</span></div></div><p class="muted">固定订阅地址：<code id="downloadUrl">加载中…</code> <button class="secondary" onclick="copyUrl()">复制</button></p></section>
<section class="panel"><h2>节点列表</h2><input id="search" placeholder="搜索名称、服务器或协议" oninput="render()"><div class="bulkbar"><label class="select-all"><input id="selectVisible" type="checkbox" onchange="selectVisibleNodes(this.checked)"> 全选当前筛选结果</label><span class="muted" id="selectedCount">已选择 0 个</span><button id="bulkDeleteBtn" class="danger" onclick="deleteSelected()" disabled>删除所选</button><button id="clearAllBtn" class="danger" onclick="clearAllNodes()" disabled>一键删除全部</button></div><div id="nodes"></div></section>
<section class="panel"><h2>导入节点（默认追加并自动去重）</h2><p class="muted">支持 Clash YAML 或分享链接，一行一个。导入不会覆盖现有节点。</p><textarea id="importText" placeholder="粘贴 Clash YAML 或 vless://、vmess://、trojan://、ss://、hysteria2://、tuic:// 链接"></textarea><div class="row"><button onclick="doImport('import_links')">按分享链接导入</button><button class="secondary" onclick="doImport('import_yaml')">按 Clash YAML 导入</button></div></section>
<section class="panel"><h2>手动添加节点</h2><p class="muted">粘贴单个节点对象 JSON，例如 {"name":"node","type":"vless","server":"example.com","port":443,"uuid":"..."}。</p><textarea id="nodeJson" placeholder='{"name":"节点名称","type":"vless","server":"example.com","port":443,"uuid":"..."}'></textarea><button onclick="addNode()">添加节点</button></section>
<section class="panel"><h2>下载文件设置</h2><p class="muted">节点文件必须位于网站根目录内，路径变更后 Padavan 中的订阅 URL 也需要同步修改。</p><div class="row"><label>相对目录<input id="nodeDir"></label><label>文件名<input id="nodeFile"></label></div><button class="secondary" onclick="saveSettings()">迁移节点文件路径</button></section>
<?php endif; ?>
</main>
<?php if ($loggedIn): ?><script>
const csrf=<?=json_encode($_SESSION['csrf'])?>;let allNodes=[];const selectedNodes=new Set();
async function api(body=null){const opt=body?{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify(body)}:{};const r=await fetch('api.php',opt);const d=await r.json();if(!r.ok||!d.ok)throw Error(d.error||'请求失败');return d}
function msg(s,bad=false){const e=document.getElementById('notice');e.className='notice'+(bad?' error':'');e.textContent=s;window.scrollTo({top:0,behavior:'smooth'})}
function esc(s){return String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]))}
async function load(){try{const d=await api();allNodes=d.nodes;document.getElementById('count').textContent=d.count;document.getElementById('urlState').textContent='可下载';document.getElementById('downloadUrl').textContent=location.origin+d.download_url;document.getElementById('nodeDir').value=d.settings.nodes_relative_dir;document.getElementById('nodeFile').value=d.settings.nodes_filename;render()}catch(e){msg(e.message,true)}}
function render(){const q=document.getElementById('search').value.toLowerCase();const list=allNodes.map((n,i)=>({...n,_i:i})).filter(n=>[n.name,n.server,n.type].join(' ').toLowerCase().includes(q));document.getElementById('nodes').innerHTML=list.map(n=>'<div class="node"><input class="node-check" type="checkbox" aria-label="选择 '+esc(n.name)+'" '+(selectedNodes.has(n._i)?'checked':'')+' onchange="toggleNode('+n._i+',this.checked)"><div><b>'+esc(n.name)+'</b><div class="muted">'+esc(n.type)+' · '+esc(n.server)+':'+esc(n.port)+'</div></div><span class="tag">'+esc(n.type)+'</span><div class="actions"><button class="secondary" onclick="editNode('+n._i+')">编辑</button><button class="danger" onclick="delNode('+n._i+')">删除</button></div></div>').join('')||'<p class="muted">没有匹配的节点</p>';const visible=list.map(n=>n._i);const chosen=visible.filter(i=>selectedNodes.has(i)).length;const selectAll=document.getElementById('selectVisible');selectAll.checked=visible.length>0&&chosen===visible.length;selectAll.indeterminate=chosen>0&&chosen<visible.length;document.getElementById('selectedCount').textContent='已选择 '+selectedNodes.size+' 个';document.getElementById('bulkDeleteBtn').disabled=selectedNodes.size===0;document.getElementById('clearAllBtn').disabled=allNodes.length===0}
async function doImport(action){try{const d=await api({action,text:document.getElementById('importText').value});await load();msg('新增 '+d.added+' 个，重复跳过 '+d.duplicates+' 个'+(d.errors?.length?'；解析失败：'+d.errors.map(x=>'第'+x.line+'行 '+x.error).join('；'):''),!!d.errors?.length);}catch(e){msg(e.message,true)}}
async function addNode(){try{const node=JSON.parse(document.getElementById('nodeJson').value);const d=await api({action:'add',node});await load();msg(d.added?'节点已添加':'节点重复，未添加')}catch(e){msg(e.message,true)}}
function toggleNode(i,checked){if(checked)selectedNodes.add(i);else selectedNodes.delete(i);render()}function selectVisibleNodes(checked){const q=document.getElementById('search').value.toLowerCase();allNodes.forEach((n,i)=>{if([n.name,n.server,n.type].join(' ').toLowerCase().includes(q)){if(checked)selectedNodes.add(i);else selectedNodes.delete(i)}});render()}async function deleteSelected(){const indexes=Array.from(selectedNodes);if(!indexes.length)return;if(!confirm('确定删除选中的 '+indexes.length+' 个节点？此操作不可撤销。'))return;try{const d=await api({action:'delete_many',indexes});selectedNodes.clear();await load();msg('已删除 '+d.deleted+' 个节点，剩余 '+d.count+' 个')}catch(e){msg(e.message,true)}}async function clearAllNodes(){if(!allNodes.length)return;if(!confirm('确定删除全部 '+allNodes.length+' 个节点？此操作不可撤销！'))return;try{const d=await api({action:'clear_all'});selectedNodes.clear();await load();msg('已清空节点列表，共删除 '+d.deleted+' 个节点')}catch(e){msg(e.message,true)}}async function delNode(i){if(!confirm('确定删除这个节点？'))return;try{await api({action:'delete',index:i});selectedNodes.clear();await load();msg('节点已删除')}catch(e){msg(e.message,true)}}
async function editNode(i){const value=prompt('编辑节点 JSON：',JSON.stringify(allNodes[i],null,2));if(value===null)return;try{const node=JSON.parse(value);await api({action:'edit',index:i,node});selectedNodes.clear();await load();msg('节点已更新')}catch(e){msg(e.message,true)}}
async function saveSettings(){if(!confirm('修改下载路径会改变 Padavan 订阅地址，确定继续？'))return;try{const d=await api({action:'settings',nodes_relative_dir:document.getElementById('nodeDir').value,nodes_filename:document.getElementById('nodeFile').value});await load();msg(d.message)}catch(e){msg(e.message,true)}}
function copyUrl(){navigator.clipboard.writeText(document.getElementById('downloadUrl').textContent).then(()=>msg('订阅地址已复制')).catch(()=>msg('复制失败，请手动复制',true))}
load();
</script><?php endif; ?></body></html>
