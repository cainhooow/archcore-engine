"""Testes isolados do archdeploy: site, banco e WP falsos em pasta temporaria. Nada fora dela e tocado."""
import datetime, fcntl, gzip, json, os, signal, subprocess, sys, tempfile, unittest
from pathlib import Path

import release_gate

HERE = Path(__file__).resolve().parent

FAKE = r'''#!/usr/bin/env python3
import os, sys
from pathlib import Path
box = Path(os.environ['BOX']); kind = sys.argv[1]; args = sys.argv[2:]
mode = (box / (kind + '.mode')).read_text() if (box / (kind + '.mode')).exists() else 'ok'
tables = (box / 'tables').read_text().split()
if kind == 'dump':
    if mode == 'fail': sys.stderr.write('Access denied\n'); sys.exit(2)
    if mode == 'empty': sys.exit(0)
    for t in (tables[:-1] if mode == 'missing' else tables): print('CREATE TABLE `%s` (\n id int\n);' % t)
    if mode != 'truncated': print('-- Dump completed on 2026')
elif kind == 'client':
    q = args[args.index('-e') + 1]
    if q.startswith('SHOW'): print('\n'.join(t + '\tBASE TABLE' if 'FULL' in q else t for t in tables))
    else: print(1)
elif kind == 'wp':
    plugin = box / 'site/wp-content/plugins/demo/demo.php'
    if args[0] == 'option': print((box / 'schema').read_text())
    elif args[0] == 'eval':
        code = plugin.read_text()
        if 'FATAL' in code: sys.stderr.write('PHP Fatal error\n'); sys.exit(255)
        if 'MIGRATES' in code and mode != 'nomigrate':
            (box / 'schema').write_text('7')
            (box / 'tables').write_text(' '.join(sorted(set(tables) | {'wp_demo_new'})))
        print('1' if 'AGME' not in args[1] else 'ok')
'''


LAB_RUNTIME = 'ab' * 32


def lab_key(directory):
    """Par Ed25519 descartavel do laboratorio; a chave de producao nunca e usada nos testes."""
    key, pub = Path(directory) / 'lab.pem', Path(directory) / 'lab.pub'
    subprocess.run(['openssl', 'genpkey', '-algorithm', 'ed25519', '-out', str(key)], check=True, capture_output=True)
    subprocess.run(['openssl', 'pkey', '-in', str(key), '-pubout', '-out', str(pub)], check=True, capture_output=True)
    return key, pub


def fake_vqa(directory, runtime=LAB_RUNTIME, label='lab', date=None, **over):
    """gate.json sinteticos (3 perfis) no formato do Visual QA."""
    date = date or release_gate.iso(release_gate.utcnow())
    for p in release_gate.PROFILES:
        d = Path(directory) / f'{label}-{p}'
        d.mkdir(parents=True, exist_ok=True)
        (d / 'gate.json').write_text(json.dumps({'pass': True, 'errors': [], 'failures': [], 'date': date, 'routes': 157, 'files': 900,
                                                  'runtime_sha256': runtime, 'reports_sha256': 'cd' * 32, **over}))
    return Path(directory)


class Harness:
    @classmethod
    def setUpClass(cls):
        cls.keydir = tempfile.TemporaryDirectory()
        cls.key, cls.pub = lab_key(cls.keydir.name)

    @classmethod
    def tearDownClass(cls):
        cls.keydir.cleanup()

    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.box = Path(self.tmp.name)
        self.site = self.box / 'site'
        self.plugin = self.site / 'wp-content/plugins/demo'
        (self.plugin / 'docs').mkdir(parents=True)
        (self.plugin / 'demo.php').write_text('<?php // v1\n')
        (self.plugin / 'docs/README.md').write_text('v1\n')
        (self.plugin / 'old.php').write_text('<?php // sai\n')
        (self.box / 'base').mkdir()
        subprocess.run(['cp', '-a', str(self.plugin), str(self.box / 'base/demo')], check=True)
        local = self.box / 'local/demo'
        (self.box / 'local').mkdir()
        subprocess.run(['cp', '-a', str(self.plugin), str(local)], check=True)
        (local / 'demo.php').write_text('<?php // v2 MIGRATES\n')
        (local / 'new.php').write_text('<?php // novo\n')
        (local / 'docs/README.md').write_text('v2\n')
        (local / 'old.php').unlink()
        self.local = local
        (self.box / 'tables').write_text('wp_options wp_posts wp_demo')
        (self.box / 'schema').write_text('6')
        (self.box / 'fake').write_text(FAKE)
        self.release = self.make_release()

    def tearDown(self):
        self.tmp.cleanup()

    def make_release(self, name='rel', sign=True, **extra):
        spec = {'migration': {'type': 'additive', 'option': 'demo_db', 'from': '6', 'to': '7', 'tables': ['demo_new']},
                'min_free_bytes': 1024, 'smoke': [{'wp_eval': 'echo 1;', 'expect': '1'}], **extra}
        (self.box / 'extra.json').write_text(json.dumps(spec))
        out = self.box / name
        subprocess.run([sys.executable, str(HERE / 'mkrelease.py'), str(out), '--plugin', str(self.local), '--base', str(self.box / 'base/demo'),
                        '--extra', str(self.box / 'extra.json')], check=True, capture_output=True)
        if sign:
            self.sign(out)
        return out

    def sign(self, out, **kw):
        manifest = json.loads((out / 'manifest.json').read_text())
        vqa = kw.pop('vqa', None) or fake_vqa(self.box / 'vqa')
        return release_gate.sign(manifest, out, 'demo', kw.pop('tree', self.local), kw.pop('label', 'lab'), kw.pop('environment', 'lab'),
                                 key=kw.pop('key', self.key), runtime=lambda tree: LAB_RUNTIME, vqa=vqa, **kw)

    def run_tool(self, command, release=None, **env):
        fake = f'{sys.executable} {self.box / "fake"}'
        e = dict(os.environ, BOX=str(self.box), ARCHDEPLOY_HOME=str(self.box), ARCHDEPLOY_WP=fake + ' wp',
                 ARCHDEPLOY_DB_DUMP=fake + ' dump', ARCHDEPLOY_DB_CLIENT=fake + ' client', ARCHDEPLOY_LAB='1', ARCHDEPLOY_LAB_PUBKEY=str(self.pub), **env)
        r = subprocess.run([sys.executable, str(HERE / 'archdeploy.py'), command, str(release or self.release), '--site', str(self.site)], env=e, capture_output=True, text=True)
        out = json.loads(r.stdout.strip().splitlines()[-1]) if r.stdout.strip() else {}
        return r.returncode, out

    def snapshot(self):
        return {str(p.relative_to(self.plugin)): p.read_text() for p in self.plugin.rglob('*') if p.is_file()}

    def assert_untouched(self, before):
        self.assertEqual(before, self.snapshot())
        self.assertFalse((self.box / '.archdeploy-open').exists())


class DeployTest(Harness, unittest.TestCase):
    def test_success_and_rollback(self):
        before = self.snapshot()
        code, out = self.run_tool('preflight')
        self.assertEqual(0, code, out)
        self.assert_untouched(before)
        code, out = self.run_tool('deploy')
        self.assertEqual(0, code, out)
        after = self.snapshot()
        self.assertIn('v2', after['demo.php'])
        self.assertNotIn('old.php', after)
        self.assertEqual('v2\n', after['docs/README.md'])
        info = json.loads((self.release / 'backup/integrity.json').read_text())
        self.assertEqual(3, info['database']['tables'])
        self.assertIn(b'wp_demo', gzip.open(self.release / 'backup/database.sql.gz').read())
        self.assertEqual(0o600, (self.release / 'backup/database.sql.gz').stat().st_mode & 0o777)
        code, out = self.run_tool('rollback')
        self.assertEqual(0, code, out)
        self.assertEqual(before, self.snapshot())

    def test_backup_failures_abort_before_any_change(self):
        for mode in ('fail', 'empty', 'truncated', 'missing'):
            with self.subTest(mode=mode):
                (self.box / 'dump.mode').write_text(mode)
                before = self.snapshot()
                release = self.make_release('rel-' + mode)
                code, out = self.run_tool('deploy', release)
                self.assertEqual(1, code)
                self.assertEqual('ABORT', out['result'])
                self.assert_untouched(before)
                self.assertFalse((release / 'journal.json').exists())

    def test_missing_required_table(self):
        before = self.snapshot()
        code, out = self.run_tool('deploy', self.make_release('r2', required_tables=['wc_orders']))
        self.assertEqual(1, code)
        self.assertIn('obrigatorias', out['error'])
        self.assert_untouched(before)

    def test_concurrent_change_and_documentation_drift(self):
        (self.plugin / 'docs/README.md').write_text('editado direto no servidor\n')
        before = self.snapshot()
        code, out = self.run_tool('deploy')
        self.assertEqual(1, code)
        self.assertIn('docs/README.md', out['error'])
        self.assert_untouched(before)
        (self.plugin / 'docs/README.md').write_text('v1\n')
        (self.plugin / 'intruso.php').write_text('<?php')
        code, out = self.run_tool('deploy')
        self.assertIn('intruso.php', out['error'])

    def test_candidate_tampered_and_syntax(self):
        (self.release / 'candidate/demo/new.php').write_text('<?php // outro')
        code, out = self.run_tool('deploy')
        self.assertIn('candidato divergente', out['error'])
        (self.local / 'new.php').write_text('<?php function (')
        code, out = self.run_tool('deploy', self.make_release('r3'))
        self.assertIn('sintaxe', out['error'])

    def test_disk_space_and_destructive_migration(self):
        before = self.snapshot()
        code, out = self.run_tool('deploy', self.make_release('r4', min_free_bytes=10 ** 18))
        self.assertIn('espaco', out['error'])
        code, out = self.run_tool('deploy', self.make_release('r5', migration={'type': 'destructive'}))
        self.assertIn('aditivas', out['error'])
        (self.box / 'schema').write_text('3')
        code, out = self.run_tool('deploy')
        self.assertIn('esquema atual', out['error'])
        self.assert_untouched(before)

    def test_unwritable_plugins_folder_aborts_before_any_change(self):
        before = self.snapshot()
        parent = self.plugin.parent
        parent.chmod(0o500)
        try:
            code, out = self.run_tool('deploy')
        finally:
            parent.chmod(0o755)
        self.assertEqual(1, code)
        self.assertIn('permissao', out['error'])
        self.assert_untouched(before)

    def test_lock(self):
        with (self.box / '.codex-deploy.lock').open('a') as lock:
            fcntl.flock(lock, fcntl.LOCK_EX)
            code, out = self.run_tool('deploy')
        self.assertEqual(1, code)
        self.assertIn('outro deploy', out['error'])

    def test_partial_failure_migration_and_smoke_revert(self):
        for i, env in enumerate(({'ARCHDEPLOY_FAULT': 'file:1'}, {'ARCHDEPLOY_FAULT': 'migration'}, {'ARCHDEPLOY_FAULT': 'smoke'})):
            with self.subTest(env=env):
                (self.box / 'schema').write_text('6')
                before = self.snapshot()
                release = self.make_release(f'rf{i}')
                code, out = self.run_tool('deploy', release, **env)
                self.assertEqual(1, code)
                self.assertIn('revertido', out['error'])
                self.assert_untouched(before)
                self.assertEqual('rolled-back', json.loads((release / 'journal.json').read_text())['state'])
        (self.box / 'schema').write_text('6')
        (self.box / 'wp.mode').write_text('nomigrate')
        before = self.snapshot()
        code, out = self.run_tool('deploy', self.make_release('rm'))
        self.assertIn('migracao', out['error'])
        self.assert_untouched(before)

    def test_fatal_candidate_reverts(self):
        (self.local / 'demo.php').write_text('<?php // FATAL\n')
        before = self.snapshot()
        code, out = self.run_tool('deploy', self.make_release('fatal'))
        self.assertEqual(1, code)
        self.assert_untouched(before)

    def test_accept_only_closes_a_blocked_open_deploy(self):
        """accept nao e um atalho: sem deploy aberto em rollback-blocked ele recusa e nao toca em nada."""
        before = self.snapshot()
        code, out = self.run_tool('accept')
        self.assertEqual(1, code)
        self.assertIn('rollback-blocked', out['error'])
        self.assertEqual(before, self.snapshot())

    def test_killed_deploy_blocks_next_and_recovers(self):
        before = self.snapshot()
        code, _ = self.run_tool('deploy', ARCHDEPLOY_FAULT='kill:file:1')
        self.assertEqual(-signal.SIGKILL, code)
        # Morto no meio da montagem: a pasta no ar segue intacta (a troca e atomica).
        self.assertEqual(before, self.snapshot())
        code, out = self.run_tool('deploy', self.make_release('next'))
        self.assertIn('interrompido', out['error'])
        code, out = self.run_tool('rollback')
        self.assertEqual(0, code, out)
        self.assert_untouched(before)

    def test_rollback_refuses_foreign_edit_and_corrupt_backup(self):
        self.assertEqual(0, self.run_tool('deploy')[0])
        (self.plugin / 'demo.php').write_text('<?php // correcao de outra pessoa\n')
        code, out = self.run_tool('rollback')
        self.assertIn('mudou depois', out['error'])
        self.assertIn('outra pessoa', (self.plugin / 'demo.php').read_text())
        with (self.release / 'backup/demo.tar.gz').open('ab') as f:
            f.write(b'x')
        code, out = self.run_tool('rollback')
        self.assertIn('corrompido', out['error'])

    def test_live_folder_changes_only_at_once(self):
        # Falha com a copia ja montada: nenhum arquivo no ar chegou a mudar.
        before = {str(p.relative_to(self.plugin)): p.stat().st_ino for p in self.plugin.rglob('*') if p.is_file()}
        code, _ = self.run_tool('deploy', ARCHDEPLOY_FAULT='kill:file:2')
        self.assertNotEqual(code, 0)
        after = {str(p.relative_to(self.plugin)): p.stat().st_ino for p in self.plugin.rglob('*') if p.is_file()}
        self.assertEqual(before, after)
        code, _ = self.run_tool('rollback')
        self.assertEqual(code, 0)
        self.assertEqual([p.name for p in self.plugin.parent.iterdir()], ['demo'])

    def test_atomic_swap_exchanges_directories(self):
        import tempfile, pathlib
        with tempfile.TemporaryDirectory() as tmp:
            a, b = pathlib.Path(tmp, 'a'), pathlib.Path(tmp, 'b')
            for d in (a, b):
                d.mkdir()
                (d / 'v').write_text(d.name)
            import archdeploy
            cls = next(v for v in vars(archdeploy).values() if isinstance(v, type) and hasattr(v, 'atomic_swap'))
            self.assertTrue(cls.atomic_swap(a, b))
            self.assertEqual(((a / 'v').read_text(), (b / 'v').read_text()), ('b', 'a'))

    def test_killed_between_renames_recovers(self):
        original = (self.plugin / 'demo.php').read_text()
        self.run_tool('deploy', ARCHDEPLOY_FAULT='kill:swapped-out')
        self.assertFalse(self.plugin.exists())
        code, _ = self.run_tool('rollback')
        self.assertEqual(code, 0)
        self.assertEqual((self.plugin / 'demo.php').read_text(), original)
        self.assertEqual([p.name for p in self.plugin.parent.iterdir()], ['demo'])

    def test_backup_check_publishes_nothing(self):
        original = (self.plugin / 'demo.php').read_text()
        code, out = self.run_tool('backup-check')
        self.assertEqual(code, 0, out)
        self.assertEqual((self.plugin / 'demo.php').read_text(), original)
        self.assertFalse((self.release / 'backup-check').exists())
        self.assertTrue((self.release / 'backup-check.json').exists())
        (self.box / 'dump.mode').write_text('truncated')
        self.assertNotEqual(self.run_tool('backup-check')[0], 0)
        (self.box / 'dump.mode').write_text('ok')
        self.assertEqual(self.run_tool('deploy')[0], 0)

    def test_release_is_not_reused(self):
        self.assertEqual(0, self.run_tool('deploy')[0])
        self.assertEqual(0, self.run_tool('rollback')[0])
        code, out = self.run_tool('deploy')
        self.assertEqual(1, code)


if __name__ == '__main__':
    unittest.main()
