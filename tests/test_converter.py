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

    def test_yaml_validation(self):
        data = converter.yaml.safe_load("proxies:\n  - name: test\n    type: vless\n    server: example.com\n    port: 443\n")
        self.assertEqual(data["proxies"][0]["name"], "test")

    def test_unknown_scheme(self):
        with self.assertRaises(ValueError):
            converter.parse_link("unknown://host")

if __name__ == "__main__":
    unittest.main()
