"""Vendor deploy executor: site, banco, WP e HTTP falsos em pasta temporaria. Cobre o caminho feliz e cada falha exigida:
instalacao interrompida (kill -9), pacote invalido, evidencia vencida, inventario divergente, aceite reprovado, falha de rollback."""
import json, os, re, subprocess, sys, tempfile, threading, unittest, zipfile
from http.server import BaseHTTPRequestHandler, HTTPServer
from pathlib import Path

import archdeploy, vendor_deploy as vd, vendor_release as vr

HERE = Path(__file__).resolve().parent
FAKE = r'''#!/usr/bin/env python3
import os, re, sys
from pathlib import Path
box = Path(os.environ['BOX']); kind = sys.argv[1]; args = sys.argv[2:]
tables = (box / 'tables').read_text().split()
if kind == 'dump':
    for t in tables: print('CREATE TABLE `%s` (\n id int\n);' % t)
    print('-- Dump completed on 2026')
elif kind == 'client':
    q = args[args.index('-e') + 1]; print('\n'.join(t + '\tBASE TABLE' for t in tables) if 'FULL' in q else 1)
elif kind == 'wp':
    root = box / 'site/wp-content/plugins/acme'
    if args[:2] == ['plugin', 'get']:
        m = re.search(r'Version:\s*(\S+)', (root / 'acme.php').read_text()) if (root / 'acme.php').exists() else None
        if not m: sys.exit(1)
        print(m.group(1))
    elif args[:2] == ['plugin', 'is-active']: sys.exit(0 if (box / 'inactive').exists() is False else 1)
    elif args[0] == 'eval':
        if (root / 'acme.php').exists() and 'WSOD' in (root / 'acme.php').read_text(): sys.stderr.write('Fatal\n'); sys.exit(255)
        print(1)
    else: sys.exit(0)
'''


def build_zip(path, version, extra=None):
    with zipfile.ZipFile(path, 'w') as z:
        z.writestr('acme/acme.php', f'<?php\n/*\n * Plugin Name: Acme\n * Version: {version}\n */\n' + (extra or ''))
        z.writestr('acme/inc/a.php', f'<?php // {version}\n')


class Http(BaseHTTPRequestHandler):
    box = None
    def do_GET(self):
        code = 500 if 'BROKEN' in (Http.box / 'site/wp-content/plugins/acme/acme.php').read_text() else 200
        body = b'loja ok'; self.send_response(code); self.send_header('content-length', str(len(body))); self.end_headers(); self.wfile.write(body)
    def log_message(self, *a): pass


class Base(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.srv = HTTPServer(('127.0.0.1', 0), Http); cls.port = cls.srv.server_address[1]; threading.Thread(target=cls.srv.serve_forever, daemon=True).start()
    @classmethod
    def tearDownClass(cls): cls.srv.shutdown()

    def setUp(self):
        os.environ['ARCHDEPLOY_LAB'] = '1'
        self.tmp = tempfile.TemporaryDirectory(); self.box = Path(self.tmp.name); Http.box = self.box
        self.home = self.box / 'home'; self.home.mkdir(); os.environ['ARCHDEPLOY_HOME'] = str(self.home); os.environ['BOX'] = str(self.box)
        (self.box / 'tables').write_text('wp_options wp_posts'); (self.box / 'fake').write_text(FAKE)
        self.site = self.box / 'site'; self.base_zip = self.box / 'acme.1.0.0.zip'; self.new_zip = self.box / 'acme.1.1.0.zip'
        build_zip(self.base_zip, '1.0.0'); build_zip(self.new_zip, '1.1.0')
        (self.site / 'wp-content/plugins').mkdir(parents=True); zipfile.ZipFile(self.base_zip).extractall(self.site / 'wp-content/plugins')
        lab = self.box / 'lab.json'; lab.write_text(json.dumps({'lab': {'profile': 'prod85', 'php': 'PHP 8.5.14 (cli)'}, 'wp': '7.2', 'targets': {'acme': {'from': 'acme.1.0.0', 'to': 'acme.1.1.0', 'baseline_ok': True, 'upgrade_ok': True, 'rollback_ok': True, 'tables_added': [], 'after_rollback_tables_extra_vs_baseline': [], 'options_added': [], 'php_fatal_lines_in_log': ''}}}))
        self.rel = self.box / 'rel'; self.rel.mkdir()
        rec = vr.collect('acme', '1.1.0', self.new_zip, lab, [], official=self.new_zip, baseline_zip=self.base_zip)
        py = sys.executable; f = self.box / 'fake'
        rec['adapters'] = {'wp': [py, str(f), 'wp'], 'db_dump': [py, str(f), 'dump'], 'db_client': [py, str(f), 'client'], 'db_name': 'wp'}
        rec['approval'] = {'by': 'operador', 'at': 'x', 'zip_sha256': rec['provenance']['zip_sha256']}
        self.write(rec); (self.rel / 'package.zip').write_bytes(self.new_zip.read_bytes())
        (self.rel / 'acceptance.json').write_text(json.dumps({'checks': [{'name': 'loja', 'url': f'http://127.0.0.1:{self.port}/', 'contains': ['loja ok']}, {'name': 'php', 'wp_eval': 'echo 1;'}]}))

    def tearDown(self): self.tmp.cleanup()
    def write(self, rec): (self.rel / 'record.json').write_text(json.dumps(rec))
    def rec(self): return json.loads((self.rel / 'record.json').read_text())
    def mutate(self, fn): r = self.rec(); fn(r); self.write(r)
    def exe(self): return vd.VendorDeploy(self.rel, self.site)
    def run_deploy(self, v=None):
        v = v or self.exe()
        with archdeploy.deploy_lock(): v.deploy()
    def installed_version(self): return re.search(r'Version:\s*(\S+)', (self.site / 'wp-content/plugins/acme/acme.php').read_text()).group(1)
    def steps(self): return [s['step'] for s in json.loads((self.rel / 'execution.json').read_text())['steps']]


class Deploy(Base):
    def test_happy_path_records_everything(self):
        self.run_deploy(); self.assertEqual(self.installed_version(), '1.1.0')
        r = self.rec(); self.assertTrue(r['deploy']['inventory_after']); self.assertEqual(vr.problems(r, 'accepted'), [])
        self.assertEqual(self.steps()[:3], ['evidence-checked', 'baseline', 'migration-assessment']); self.assertIn('installed-inventory', self.steps()); self.assertIn('backup-verified', self.steps())
        self.assertFalse((self.home / archdeploy.SITE_STATE).exists()); self.assertEqual(json.loads((self.rel / 'journal.json').read_text())['state'], 'deployed')

    def test_unapproved_or_other_package_is_refused_before_any_change(self):
        self.mutate(lambda r: r.update(approval=None))
        with self.assertRaisesRegex(archdeploy.Abort, 'aprova'): self.run_deploy()
        self.assertEqual(self.installed_version(), '1.0.0')

    def test_package_with_different_sha_is_refused(self):
        build_zip(self.rel / 'package.zip', '1.1.0', '// tampered')
        with self.assertRaisesRegex(archdeploy.Abort, 'nao e o aprovado'): self.run_deploy()
        self.assertEqual(self.installed_version(), '1.0.0')

    def test_invalid_package_not_a_zip_or_wrong_root(self):
        data = b'not a zip'; (self.rel / 'package.zip').write_bytes(data)
        self.mutate(lambda r: (r['provenance'].update(zip_sha256=vd.hashlib.sha256(data).hexdigest(), official_sha256=vd.hashlib.sha256(data).hexdigest()), r['approval'].update(zip_sha256=vd.hashlib.sha256(data).hexdigest())))
        with self.assertRaisesRegex(archdeploy.Abort, 'pacote invalido'): self.run_deploy()
        with zipfile.ZipFile(self.rel / 'package.zip', 'w') as z: z.writestr('other/acme.php', 'x')
        h = vd.sha(self.rel / 'package.zip'); self.mutate(lambda r: (r['provenance'].update(zip_sha256=h, official_sha256=h), r['approval'].update(zip_sha256=h)))
        with self.assertRaisesRegex(archdeploy.Abort, 'pacote invalido'): self.run_deploy()
        self.assertEqual(self.installed_version(), '1.0.0')

    def test_stale_evidence_is_refused(self):
        self.mutate(lambda r: r.update(collected_at='2020-01-01T00:00:00Z'))
        with self.assertRaisesRegex(archdeploy.Abort, 'vencida'): self.run_deploy()
        self.assertEqual(self.installed_version(), '1.0.0')

    def test_inventory_mismatch_with_official_baseline_is_refused(self):
        (self.site / 'wp-content/plugins/acme/inc/a.php').write_text('<?php // editado em producao\n')
        with self.assertRaisesRegex(archdeploy.Abort, 'difere do pacote oficial'): self.run_deploy()
        (self.site / 'wp-content/plugins/acme/inc/a.php').write_text('<?php // 1.0.0\n'); (self.site / 'wp-content/plugins/acme/extra.php').write_text('x')
        with self.assertRaisesRegex(archdeploy.Abort, 'extra.php'): self.run_deploy()

    def test_baseline_version_mismatch_is_refused(self):
        zipfile.ZipFile(self.new_zip).extractall(self.site / 'wp-content/plugins')   # production already on 1.1.0
        with self.assertRaisesRegex(archdeploy.Abort, 'baseline de producao 1.1.0'): self.run_deploy()

    def test_failed_acceptance_rolls_back_and_verifies(self):
        build_zip(self.new_zip, '1.1.0', '// BROKEN\n'); h = vd.sha(self.new_zip); (self.rel / 'package.zip').write_bytes(self.new_zip.read_bytes())
        rec = vr.collect('acme', '1.1.0', self.new_zip, self.box / 'lab.json', [], official=self.new_zip, baseline_zip=self.base_zip); rec['adapters'] = self.rec()['adapters']; rec['approval'] = {'by': 'op', 'at': 'x', 'zip_sha256': h}; self.write(rec)
        with self.assertRaisesRegex(archdeploy.Abort, 'deploy revertido e verificado: aceite funcional reprovado'): self.run_deploy()
        self.assertEqual(self.installed_version(), '1.0.0'); self.assertIn('rollback-inventory', self.steps()); self.assertIn('acceptance-rollback', self.steps())
        self.assertEqual(json.loads((self.rel / 'journal.json').read_text())['state'], 'rolled-back'); self.assertFalse((self.home / archdeploy.SITE_STATE).exists())

    def test_production_unhealthy_before_change_is_refused(self):
        (self.site / 'wp-content/plugins/acme/acme.php').write_text('<?php\n/*\n * Version: 1.0.0\n */ // BROKEN\n')
        with self.assertRaises(archdeploy.Abort): self.run_deploy()

    def test_rollback_failure_keeps_deploy_open_and_blocks_next(self):
        build_zip(self.new_zip, '1.1.0', '// BROKEN\n'); (self.rel / 'package.zip').write_bytes(self.new_zip.read_bytes())
        rec = vr.collect('acme', '1.1.0', self.new_zip, self.box / 'lab.json', [], official=self.new_zip, baseline_zip=self.base_zip); rec['adapters'] = self.rec()['adapters']; rec['approval'] = {'by': 'op', 'at': 'x', 'zip_sha256': vd.sha(self.new_zip)}; self.write(rec)
        v = self.exe(); orig = v.restore
        def corrupt():
            orig(); (v.root / 'inc/a.php').write_text('<?php // restauracao incorreta\n')
        v.restore = corrupt
        with self.assertRaisesRegex(archdeploy.Abort, 'ROLLBACK NAO FOI VERIFICADO'): self.run_deploy(v)
        self.assertEqual(json.loads((self.rel / 'journal.json').read_text())['state'], 'rollback-failed'); self.assertTrue((self.home / archdeploy.SITE_STATE).exists())
        other = self.box / 'rel2'; other.mkdir()
        for f in ('record.json', 'package.zip', 'acceptance.json'): (other / f).write_bytes((self.rel / f).read_bytes())
        with self.assertRaisesRegex(archdeploy.Abort, 'deploy aberto'): vd.VendorDeploy(other, self.site).checks_before()

    def test_busy_lock_blocks(self):
        with archdeploy.deploy_lock():
            r = subprocess.run([sys.executable, str(HERE / 'vendor_deploy.py'), 'deploy', str(self.rel), '--site', str(self.site)], capture_output=True, text=True, env=os.environ)
        self.assertIn('trava ocupada', r.stdout); self.assertEqual(r.returncode, 1)


class Interrupted(Base):
    def cli(self, cmd, **env):
        return subprocess.run([sys.executable, str(HERE / 'vendor_deploy.py'), cmd, str(self.rel), '--site', str(self.site)], capture_output=True, text=True, env={**os.environ, **env})

    def test_kill_between_renames_then_recover_restores_and_verifies(self):
        r = self.cli('deploy', VENDOR_DEPLOY_FAULT='between-renames', ARCHDEPLOY_FAULT='swapped-out'); self.assertEqual(r.returncode, -9)   # forces the 2-rename fallback
        self.assertFalse((self.site / 'wp-content/plugins/acme').exists())           # the dangerous window exists only in the fallback path
        self.assertTrue((self.home / archdeploy.SITE_STATE).exists())
        blocked = self.cli('deploy'); self.assertIn('deploy aberto', blocked.stdout)  # nobody deploys over an interrupted install
        ok = self.cli('recover'); self.assertEqual(ok.returncode, 0, ok.stdout + ok.stderr)
        self.assertEqual(self.installed_version(), '1.0.0'); self.assertFalse((self.home / archdeploy.SITE_STATE).exists())
        self.assertEqual(json.loads((self.rel / 'journal.json').read_text())['state'], 'rolled-back'); self.assertIn('acceptance-rollback', self.steps())

    def test_kill_after_atomic_exchange_never_leaves_site_without_plugin_and_recovers(self):
        r = self.cli('deploy', VENDOR_DEPLOY_FAULT='after-exchange'); self.assertEqual(r.returncode, -9)
        self.assertTrue((self.site / 'wp-content/plugins/acme').is_dir()); self.assertEqual(self.installed_version(), '1.1.0')   # new version live, unverified
        ok = self.cli('recover'); self.assertEqual(ok.returncode, 0, ok.stdout + ok.stderr); self.assertEqual(self.installed_version(), '1.0.0')

    def test_kill_before_exchange_leaves_production_untouched(self):
        r = self.cli('deploy', VENDOR_DEPLOY_FAULT='before-exchange'); self.assertEqual(r.returncode, -9); self.assertEqual(self.installed_version(), '1.0.0')
        ok = self.cli('recover'); self.assertEqual(ok.returncode, 0, ok.stdout + ok.stderr); self.assertEqual(self.installed_version(), '1.0.0')


class Acceptance(Base):
    def test_acceptance_without_php_check_is_refused(self):
        (self.rel / 'acceptance.json').write_text(json.dumps({'checks': [{'name': 'loja', 'url': f'http://127.0.0.1:{self.port}/', 'contains': ['loja ok']}]}))
        with self.assertRaisesRegex(archdeploy.Abort, 'executada pelo PHP'): self.run_deploy()
        self.assertEqual(self.installed_version(), '1.0.0')

    def test_deactivated_plugin_after_install_triggers_verified_rollback(self):
        v = self.exe(); orig = v.verify_installed
        def flip(): (self.box / 'inactive').write_text('1'); orig()
        v.verify_installed = flip
        with self.assertRaises(archdeploy.Abort): self.run_deploy(v)


if __name__ == '__main__': unittest.main()
