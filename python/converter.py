#!/usr/bin/env python3
"""Conservative share-link parser and YAML bridge. JSON in/out on stdin/stdout."""
import base64, json, sys, urllib.parse, re
import yaml

def decode_b64(value):
    value = value.strip()
    value += "=" * ((4 - len(value) % 4) % 4)
    for fn in (base64.urlsafe_b64decode, base64.b64decode):
        try:
            return fn(value.encode()).decode("utf-8")
        except Exception:
            pass
    raise ValueError("Base64 解码失败")

def parse_link(raw):
    raw = raw.strip()
    if not raw:
        raise ValueError("空链接")
    u = urllib.parse.urlsplit(raw)
    scheme = u.scheme.lower()
    if scheme == "vless":
        q = urllib.parse.parse_qs(u.query)
        transport = q.get("type", ["tcp"])[0]
        if transport == "raw": transport = "tcp"
        node = {"name": urllib.parse.unquote(u.fragment) or "VLESS", "type": "vless",
                "server": u.hostname, "port": u.port, "uuid": u.username,
                "network": transport,
                "tls": q.get("security", [""])[0] in ("tls", "reality")}
        if q.get("encryption", ["none"])[0] not in ("none", ""):
            raise ValueError("VLESS encryption 参数不是 Clash Meta 常见的 none")
        if q.get("flow", [""])[0]: node["flow"] = q["flow"][0]
        security = q.get("security", [""])[0]
        if security == "reality":
            node["reality-opts"] = {}
            if q.get("pbk"): node["reality-opts"]["public-key"] = q["pbk"][0]
            if q.get("sid"): node["reality-opts"]["short-id"] = q["sid"][0]
        if q.get("sni"): node["servername"] = q["sni"][0]
        if q.get("fp"): node["client-fingerprint"] = q["fp"][0]
        if q.get("alpn"): node["alpn"] = q["alpn"][0].split(",")
        if q.get("allowInsecure", ["0"])[0] == "1": node["skip-cert-verify"] = True
        if transport == "ws" and q.get("path"): node["ws-opts"] = {"path": q["path"][0]}
        if q.get("host"): node.setdefault("ws-opts", {}).setdefault("headers", {})["Host"] = q["host"][0]
        if q.get("serviceName"): node["grpc-opts"] = {"grpc-service-name": q["serviceName"][0]}
        if security == "reality" and not node["reality-opts"].get("public-key"):
            raise ValueError("Reality 链接缺少 pbk，无法转换")
        return node
    if scheme == "vmess":
        # Base64 VMess payload may contain "/" which urlsplit places in path.
        payload = (u.netloc + u.path).split("#", 1)[0]
        data = json.loads(decode_b64(payload))
        node = {"name": data.get("ps") or "VMess", "type": "vmess",
                "server": data["add"], "port": int(data["port"]), "uuid": data["id"],
                "alterId": int(data.get("aid", 0)), "cipher": data.get("scy") or "auto",
                "tls": bool(data.get("tls"))}
        net = data.get("net", "tcp")
        if net == "raw":
            net = "tcp"
        if net != "tcp":
            node["network"] = net
            if net == "ws":
                node["ws-opts"] = {"path": data.get("path") or "/"}
                if data.get("host"): node["ws-opts"]["headers"] = {"Host": data["host"]}
            elif net == "grpc":
                node["grpc-opts"] = {"grpc-service-name": data.get("path", "")}
            else: raise ValueError("暂不支持 VMess 传输类型：" + net)
        if data.get("sni"): node["servername"] = data["sni"]
        return node
    if scheme == "trojan":
        q = urllib.parse.parse_qs(u.query)
        node = {"name": urllib.parse.unquote(u.fragment) or "Trojan", "type": "trojan",
                "server": u.hostname, "port": u.port, "password": urllib.parse.unquote(u.username or ""),
                "sni": q.get("sni", [u.hostname])[0], "tls": True}
        if q.get("type", ["tcp"])[0] == "ws":
            node["network"] = "ws"
            node["ws-opts"] = {"path": q.get("path", ["/"])[0]}
        return node
    if scheme == "ss":
        # SIP002: ss://BASE64(method:password)@host:port#name
        userinfo = u.username or ""
        if not u.hostname:
            decoded = decode_b64(u.netloc.split("#", 1)[0])
            auth, hostpart = decoded.rsplit("@", 1)
            method, password = auth.split(":", 1)
            host, port = hostpart.rsplit(":", 1)
        else:
            decoded = decode_b64(userinfo) if ":" not in userinfo else userinfo
            method, password = decoded.split(":", 1)
            host, port = u.hostname, u.port
        return {"name": urllib.parse.unquote(u.fragment) or "SS", "type": "ss",
                "server": host, "port": int(port), "cipher": method, "password": password}
    if scheme in ("hysteria2", "hy2"):
        q = urllib.parse.parse_qs(u.query)
        node = {"name": urllib.parse.unquote(u.fragment) or "Hysteria2", "type": "hysteria2",
                "server": u.hostname, "port": u.port, "password": urllib.parse.unquote(u.username or ""),
                "sni": q.get("sni", [u.hostname])[0], "skip-cert-verify": q.get("insecure", ["0"])[0] == "1"}
        if q.get("obfs"): node["obfs"] = q["obfs"][0]
        if q.get("obfs-password"): node["obfs-password"] = q["obfs-password"][0]
        return node
    if scheme == "anytls":
        q = urllib.parse.parse_qs(u.query)
        return {"name": urllib.parse.unquote(u.fragment) or "AnyTLS", "type": "anytls",
                "server": u.hostname, "port": u.port,
                "password": urllib.parse.unquote(u.username or ""),
                "sni": q.get("sni", [u.hostname])[0],
                "skip-cert-verify": q.get("insecure", ["0"])[0] == "1",
                **({"alpn": q["alpn"][0].split(",")} if q.get("alpn") else {})}
    if scheme == "tuic":
        q = urllib.parse.parse_qs(u.query)
        return {"name": urllib.parse.unquote(u.fragment) or "TUIC", "type": "tuic",
                "server": u.hostname, "port": u.port, "uuid": u.username,
                "password": urllib.parse.unquote(u.password or ""),
                "congestion-controller": q.get("congestion_control", ["bbr"])[0],
                "udp-relay-mode": q.get("udp_relay_mode", ["native"])[0],
                "sni": q.get("sni", [u.hostname])[0], "skip-cert-verify": q.get("allowInsecure", ["0"])[0] == "1"}
    raise ValueError("暂不支持的分享链接协议：" + (scheme or "未知"))

def dump_proxies_yaml(nodes):
    """Serialize proxies with exactly one flow-style mapping per output line."""
    if not isinstance(nodes, list):
        raise ValueError("nodes 必须是列表")
    lines = ["proxies:"]
    for node in nodes:
        if not isinstance(node, dict):
            raise ValueError("每个节点必须是对象")
        inline = yaml.safe_dump(
            node,
            allow_unicode=True,
            sort_keys=False,
            default_flow_style=True,
            width=1000000,
        ).strip()
        lines.append("  - " + inline)
    return "\n".join(lines) + "\n"


def main():
    req = json.load(sys.stdin)
    action = req.get("action")
    if action == "parse":
        nodes, errors = [], []
        for i, line in enumerate(req.get("text", "").splitlines(), 1):
            line = line.strip()
            if not line or line.startswith("#"): continue
            try:
                n = parse_link(line)
                if not n.get("server") or not n.get("port"): raise ValueError("缺少服务器地址或端口")
                nodes.append(n)
            except Exception as e:
                errors.append({"line": i, "error": str(e)})
        print(json.dumps({"nodes": nodes, "errors": errors}, ensure_ascii=False))
    elif action == "yaml":
        data = yaml.safe_load(req.get("text", "")) or {}
        if not isinstance(data, dict) or not isinstance(data.get("proxies", []), list):
            raise ValueError("YAML 顶层必须是包含 proxies 列表的对象")
        nodes = data.get("proxies", [])
        for index, node in enumerate(nodes, 1):
            if not isinstance(node, dict):
                raise ValueError(f"第 {index} 个节点不是对象")
            missing = [key for key in ("name", "type", "server", "port") if not node.get(key)]
            if missing:
                raise ValueError(f"第 {index} 个节点缺少字段：" + ", ".join(missing))
            port = int(node["port"])
            if not 1 <= port <= 65535:
                raise ValueError(f"第 {index} 个节点端口超出范围")
        print(json.dumps({"nodes": nodes}, ensure_ascii=False))
    elif action == "dump":
        output = dump_proxies_yaml(req.get("nodes", []))
        print(json.dumps({"yaml": output}, ensure_ascii=False))
    else:
        raise ValueError("未知操作")

if __name__ == "__main__":
    try: main()
    except Exception as exc:
        print(str(exc), file=sys.stderr)
        sys.exit(2)
