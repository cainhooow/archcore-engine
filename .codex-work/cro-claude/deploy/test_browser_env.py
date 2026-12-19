import unittest, json, pathlib, shutil, tempfile
from unittest import mock
import browser_env as be

class T(unittest.TestCase):
    def test_ready(self): self.assertEqual(be.check(), [])
    def test_fingerprint_tamper_fails_closed(self):
        fp = be.ROOT / 'FINGERPRINT.json'; orig = fp.read_text(); d = json.loads(orig); d['playwright'] = '0.0.0'
        try:
            fp.write_text(json.dumps(d)); self.assertTrue(any('fingerprint' in e for e in be.check()))
        finally: fp.write_text(orig)
    def test_missing_env_reports_setup(self):
        with mock.patch.object(be, 'ROOT', pathlib.Path(tempfile.mkdtemp()) / 'x'): self.assertTrue(any('setup' in e for e in be.check()))
    def test_wrong_playwright_version(self):
        with mock.patch.object(be, 'PW_VER', '9.9.9'): self.assertTrue(any('playwright' in e for e in be.check()))
if __name__ == '__main__': unittest.main()
