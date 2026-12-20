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
h1,h2{margin:0 0 14px}h1{font-size:25px}.muted{color:var(--muted)}input,textarea,button,select{font:inherit}input,textarea,select{width:100%;background:#0b1423;color:#e8eef7;border:1px solid var(--line);border-radius:8px;padding:10px;margin:5px 0 12px}textarea{min-height:130px;font-family:ui-monospace,monospace}.field-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 14px}.field-grid .full{grid-column:1/-1}.checkline{display:flex;align-items:center;gap:8px;margin:5px 0 12px}.checkline input{width:auto;margin:0}.manual-fields{border-top:1px solid var(--line);padding-top:12px;margin-top:8px}.hint{font-size:13px;color:var(--muted)}@media(max-width:650px){.field-grid{grid-template-columns:1fr}.field-grid .full{grid-column:auto}}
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
<section class="panel">
<h2>手动创建节点</h2>
<p class="muted">选择协议后填写对应参数。创建后追加到现有节点列表，并自动去重，不会覆盖已有节点。</p>
<div class="field-grid">
<label>协议类型<select id="manualType" onchange="updateManualFields()"><option value="vless">VLESS</option><option value="vmess">VMess</option><option value="trojan">Trojan</option><option value="ss">Shadowsocks</option><option value="hysteria2">Hysteria2</option><option value="anytls">AnyTLS</option><option value="tuic">TUIC</option></select></label>
<label>节点名称<input id="manualName" placeholder="例如 日本东京-01"></label>
<label>服务器 IP / 域名<input id="manualServer" placeholder="例如 1.2.3.4 或 example.com"></label>
<label>端口<input id="manualPort" type="number" min="1" max="65535" value="443"></label>
</div>
<div class="manual-fields" data-proto="vless"><h3>VLESS 参数</h3><div class="field-grid">
<label>UUID<input id="vlessUuid" placeholder="UUID"></label><label>传输方式<select id="vlessNetwork"><option value="tcp">TCP / RAW</option><option value="ws">WebSocket</option><option value="grpc">gRPC</option></select></label>
<label>安全类型<select id="vlessSecurity"><option value="none">不启用 TLS</option><option value="tls">TLS</option><option value="reality">Reality</option></select></label><label>SNI / Server Name<input id="vlessSni"></label>
<label>Flow<input id="vlessFlow" placeholder="例如 xtls-rprx-vision"></label><label>客户端指纹<input id="vlessFp" placeholder="例如 chrome"></label>
<label>Reality Public Key<input id="vlessPublicKey"></label><label>Reality Short ID<input id="vlessShortId"></label>
<label>WS Path<input id="vlessWsPath" value="/"></label><label>WS Host<input id="vlessWsHost"></label><label>gRPC Service Name<input id="vlessGrpcService"></label>
<label class="checkline"><input id="vlessSkipVerify" type="checkbox">跳过证书验证</label>
</div></div>
<div class="manual-fields hidden" data-proto="vmess"><h3>VMess 参数</h3><div class="field-grid">
<label>UUID<input id="vmessUuid"></label><label>AlterID<input id="vmessAlterId" type="number" min="0" value="0"></label>
<label>加密方式<select id="vmessCipher"><option>auto</option><option>aes-128-gcm</option><option>chacha20-poly1305</option><option>none</option></select></label>
<label>传输方式<select id="vmessNetwork"><option value="tcp">TCP / RAW</option><option value="ws">WebSocket</option><option value="grpc">gRPC</option></select></label>
<label>SNI<input id="vmessSni"></label><label class="checkline"><input id="vmessTls" type="checkbox">启用 TLS</label>
<label>WS Path<input id="vmessWsPath" value="/"></label><label>WS Host<input id="vmessWsHost"></label><label>gRPC Service Name<input id="vmessGrpcService"></label>
</div></div>
<div class="manual-fields hidden" data-proto="trojan"><h3>Trojan 参数</h3><div class="field-grid">
<label>密码<input id="trojanPassword" type="password"></label><label>SNI<input id="trojanSni" placeholder="默认使用服务器地址"></label>
<label>传输方式<select id="trojanNetwork"><option value="tcp">TCP</option><option value="ws">WebSocket</option></select></label><label>WS Path<input id="trojanWsPath" value="/"></label>
<label class="checkline"><input id="trojanSkipVerify" type="checkbox">跳过证书验证</label>
</div></div>
<div class="manual-fields hidden" data-proto="ss"><h3>Shadowsocks 参数</h3><div class="field-grid">
<label>加密方式<select id="ssCipher"><option value="2022-blake3-aes-128-gcm">2022-blake3-aes-128-gcm</option><option value="2022-blake3-aes-256-gcm">2022-blake3-aes-256-gcm</option><option value="chacha20-ietf-poly1305">chacha20-ietf-poly1305</option><option value="aes-128-gcm">aes-128-gcm</option><option value="aes-256-gcm">aes-256-gcm</option><option value="aes-128-ctr">aes-128-ctr</option><option value="aes-256-ctr">aes-256-ctr</option></select></label><label>密码<input id="ssPassword" type="password"></label>
</div></div>
<div class="manual-fields hidden" data-proto="hysteria2"><h3>Hysteria2 参数</h3><div class="field-grid">
<label>密码<input id="hy2Password" type="password"></label><label>SNI<input id="hy2Sni" placeholder="默认使用服务器地址"></label>
<label>混淆方式<select id="hy2Obfs"><option value="">无</option><option value="salamander">Salamander</option></select></label><label>混淆密码<input id="hy2ObfsPassword" type="password"></label>
<label class="checkline"><input id="hy2SkipVerify" type="checkbox">跳过证书验证</label>
</div></div>
<div class="manual-fields hidden" data-proto="anytls"><h3>AnyTLS 参数</h3><div class="field-grid">
<label>密码<input id="anytlsPassword" type="password"></label><label>SNI<input id="anytlsSni" placeholder="默认使用服务器地址"></label>
<label>ALPN<input id="anytlsAlpn" placeholder="例如 h2,http/1.1"></label><label class="checkline"><input id="anytlsSkipVerify" type="checkbox">跳过证书验证</label>
</div></div>
<div class="manual-fields hidden" data-proto="tuic"><h3>TUIC 参数</h3><div class="field-grid">
<label>UUID<input id="tuicUuid"></label><label>密码<input id="tuicPassword" type="password"></label>
<label>SNI<input id="tuicSni" placeholder="默认使用服务器地址"></label>
<label>拥塞控制<select id="tuicCongestion"><option value="bbr">BBR</option><option value="cubic">Cubic</option><option value="new_reno">New Reno</option></select></label>
<label>UDP 中继模式<select id="tuicRelay"><option value="native">Native</option><option value="quic">QUIC</option></select></label>
<label class="checkline"><input id="tuicSkipVerify" type="checkbox">跳过证书验证</label>
</div></div>
<p class="hint">节点将按 Clash Meta / Mihomo 格式保存；高级参数可在添加后通过编辑节点 JSON 调整。</p>
<button onclick="addNode()">创建并添加节点</button>
</section>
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
function fieldValue(id){return document.getElementById(id).value.trim()}
function optional(node,key,id){const v=fieldValue(id);if(v)node[key]=v}
function updateManualFields(){const type=fieldValue('manualType');document.querySelectorAll('[data-proto]').forEach(el=>el.classList.toggle('hidden',el.dataset.proto!==type))}
async function addNode(){
 try{
  const type=fieldValue('manualType'),name=fieldValue('manualName'),server=fieldValue('manualServer'),port=Number(fieldValue('manualPort'));
  if(!name||!server||!Number.isInteger(port)||port<1||port>65535)throw Error('请填写节点名称、服务器地址和有效端口（1-65535）');
  const node={name,type,server,port};
  const need=(id,label)=>{const v=fieldValue(id);if(!v)throw Error(label+'不能为空');return v};
  const checked=id=>document.getElementById(id).checked;
  if(type==='vless'){
   node.uuid=need('vlessUuid','UUID');const net=fieldValue('vlessNetwork'),security=fieldValue('vlessSecurity');node.network=net;node.tls=security!=='none';
   optional(node,'servername','vlessSni');optional(node,'flow','vlessFlow');optional(node,'client-fingerprint','vlessFp');
   if(security==='reality'){node['reality-opts']={'public-key':need('vlessPublicKey','Reality Public Key')};const sid=fieldValue('vlessShortId');if(sid)node['reality-opts']['short-id']=sid}
   if(checked('vlessSkipVerify'))node['skip-cert-verify']=true;
   if(net==='ws'){node['ws-opts']={path:fieldValue('vlessWsPath')||'/'};const host=fieldValue('vlessWsHost');if(host)node['ws-opts'].headers={Host:host}}
   if(net==='grpc'){const service=fieldValue('vlessGrpcService');if(service)node['grpc-opts']={'grpc-service-name':service}}
  }else if(type==='vmess'){
   node.uuid=need('vmessUuid','UUID');node.alterId=Number(fieldValue('vmessAlterId')||0);if(!Number.isInteger(node.alterId)||node.alterId<0)throw Error('AlterID 必须是非负整数');
   node.cipher=fieldValue('vmessCipher');node.tls=checked('vmessTls');const net=fieldValue('vmessNetwork');
   if(net!=='tcp'){node.network=net;if(net==='ws'){node['ws-opts']={path:fieldValue('vmessWsPath')||'/'};const host=fieldValue('vmessWsHost');if(host)node['ws-opts'].headers={Host:host}}else{const service=fieldValue('vmessGrpcService');if(service)node['grpc-opts']={'grpc-service-name':service}}}
   optional(node,'servername','vmessSni');
  }else if(type==='trojan'){
   node.password=need('trojanPassword','密码');node.tls=true;node.sni=fieldValue('trojanSni')||server;if(checked('trojanSkipVerify'))node['skip-cert-verify']=true;
   if(fieldValue('trojanNetwork')==='ws'){node.network='ws';node['ws-opts']={path:fieldValue('trojanWsPath')||'/'}}
  }else if(type==='ss'){
   node.cipher=fieldValue('ssCipher');node.password=need('ssPassword','密码');
  }else if(type==='hysteria2'){
   node.password=need('hy2Password','密码');node.sni=fieldValue('hy2Sni')||server;if(checked('hy2SkipVerify'))node['skip-cert-verify']=true;
   const obfs=fieldValue('hy2Obfs');if(obfs){node.obfs=obfs;node['obfs-password']=need('hy2ObfsPassword','混淆密码')}
  }else if(type==='anytls'){
   node.password=need('anytlsPassword','密码');node.sni=fieldValue('anytlsSni')||server;if(checked('anytlsSkipVerify'))node['skip-cert-verify']=true;
   const alpn=fieldValue('anytlsAlpn');if(alpn)node.alpn=alpn.split(',').map(x=>x.trim()).filter(Boolean);
  }else if(type==='tuic'){
   node.uuid=need('tuicUuid','UUID');node.password=need('tuicPassword','密码');node.sni=fieldValue('tuicSni')||server;
   node['congestion-controller']=fieldValue('tuicCongestion');node['udp-relay-mode']=fieldValue('tuicRelay');if(checked('tuicSkipVerify'))node['skip-cert-verify']=true;
  }else{throw Error('不支持的协议类型')}
  const d=await api({action:'add',node});await load();msg(d.added?'节点已添加':(d.duplicates?'节点重复，未添加':'节点未添加'));
 }catch(e){msg(e.message,true)}
}
function toggleNode(i,checked){if(checked)selectedNodes.add(i);else selectedNodes.delete(i);render()}function selectVisibleNodes(checked){const q=document.getElementById('search').value.toLowerCase();allNodes.forEach((n,i)=>{if([n.name,n.server,n.type].join(' ').toLowerCase().includes(q)){if(checked)selectedNodes.add(i);else selectedNodes.delete(i)}});render()}async function deleteSelected(){const indexes=Array.from(selectedNodes);if(!indexes.length)return;if(!confirm('确定删除选中的 '+indexes.length+' 个节点？此操作不可撤销。'))return;try{const d=await api({action:'delete_many',indexes});selectedNodes.clear();await load();msg('已删除 '+d.deleted+' 个节点，剩余 '+d.count+' 个')}catch(e){msg(e.message,true)}}async function clearAllNodes(){if(!allNodes.length)return;if(!confirm('确定删除全部 '+allNodes.length+' 个节点？此操作不可撤销！'))return;try{const d=await api({action:'clear_all'});selectedNodes.clear();await load();msg('已清空节点列表，共删除 '+d.deleted+' 个节点')}catch(e){msg(e.message,true)}}async function delNode(i){if(!confirm('确定删除这个节点？'))return;try{await api({action:'delete',index:i});selectedNodes.clear();await load();msg('节点已删除')}catch(e){msg(e.message,true)}}
async function editNode(i){const value=prompt('编辑节点 JSON：',JSON.stringify(allNodes[i],null,2));if(value===null)return;try{const node=JSON.parse(value);await api({action:'edit',index:i,node});selectedNodes.clear();await load();msg('节点已更新')}catch(e){msg(e.message,true)}}
async function saveSettings(){if(!confirm('修改下载路径会改变 Padavan 订阅地址，确定继续？'))return;try{const d=await api({action:'settings',nodes_relative_dir:document.getElementById('nodeDir').value,nodes_filename:document.getElementById('nodeFile').value});await load();msg(d.message)}catch(e){msg(e.message,true)}}
function copyUrl(){navigator.clipboard.writeText(document.getElementById('downloadUrl').textContent).then(()=>msg('订阅地址已复制')).catch(()=>msg('复制失败，请手动复制',true))}
load();
</script><?php endif; ?></body></html>
