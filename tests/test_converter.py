import importlib.util
import pathlib
import unittest

ROOT = pathlib.Path(__file__).resolve().parents[1]
SPEC = importlib.util.spec_from_file_location("converter", ROOT / "python" / "converter.py")
converter = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(converter)

class ConverterTests(unittest.TestCase):
    def test_vless_raw_link(self):
        node = converter.parse_link(
            "vless://2a8c71a7-0000-0000-0000-713aa0454087@cn2.example.com:32235"
            "?headerType=none&type=raw&encryption=none#biaolongxia-%E5%8F%B0%E6%B9%BE"
        )
        self.assertEqual(node["type"], "vless")
        self.assertEqual(node["network"], "tcp")
        self.assertEqual(node["name"], "biaolongxia-台湾")
        self.assertEqual(node["port"], 32235)

    def test_vmess_raw_transport_maps_to_tcp(self):
        import base64
        import json
        payload = {
            "ps": "vmess-raw",
            "add": "vmess.example.com",
            "port": "443",
            "id": "00000000-0000-0000-0000-000000000000",
            "aid": "0",
            "scy": "auto",
            "net": "raw",
            "tls": "tls",
        }
        link = "vmess://" + base64.b64encode(json.dumps(payload).encode()).decode()
        node = converter.parse_link(link)
        self.assertEqual(node["type"], "vmess")
        self.assertNotIn("network", node)
        self.assertTrue(node["tls"])

    def test_vmess_base64_payload_with_slash(self):
        link = "vmess://eyJ2IjoiMiIsInBzIjoiTVnpqazmnaXopb/kuprliqjmgIEiLCJhZGQiOiIxMDYuMTIuMTM2LjI4IiwicG9ydCI6IjYzNjYwIiwiaWQiOiJiM2FhZjYyZC1kODFiLTQyNmUtYTk5NC1mMmUyMGU1MzQwZDIiLCJ0eXBlIjoibm9uZSIsIm5ldCI6InRjcCIsInNlY3VyaXR5IjoiYXV0byJ9"
        node = converter.parse_link(link)
        self.assertEqual(node["server"], "106.12.136.28")
        self.assertEqual(node["port"], 63660)
        self.assertEqual(node["uuid"], "b3aaf62d-d81b-426e-a994-f2e20e5340d2")
        self.assertEqual(node["type"], "vmess")
        self.assertNotIn("network", node)

    def test_yaml_validation(self):
        data = converter.yaml.safe_load("proxies:\n  - name: test\n    type: vless\n    server: example.com\n    port: 443\n")
        self.assertEqual(data["proxies"][0]["name"], "test")

    def test_dump_one_proxy_per_line(self):
        nodes = [
            {"name": "电信-台湾", "type": "vless", "server": "example.com", "port": 443,
             "uuid": "00000000-0000-0000-0000-000000000000", "tls": False},
            {"name": "移动-日本", "type": "trojan", "server": "jp.example.com", "port": 8443,
             "password": "secret", "ws-opts": {"path": "/ws", "headers": {"Host": "jp.example.com"}}},
        ]
        output = converter.dump_proxies_yaml(nodes)
        parsed = converter.yaml.safe_load(output)
        self.assertEqual(parsed["proxies"], nodes)
        self.assertEqual(len(output.strip().splitlines()), 3)
        self.assertTrue(output.splitlines()[1].lstrip().startswith("- {"))
        self.assertTrue(output.splitlines()[2].lstrip().startswith("- {"))

    def test_unknown_scheme(self):
        with self.assertRaises(ValueError):
            converter.parse_link("unknown://host")

if __name__ == "__main__":
    unittest.main()
