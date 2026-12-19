"""MUNDO-190: cadeia real build.py -> release_gate -> archdeploy.py com os G3 REAIS da rc.24 (3 perfis) e o runtime real
(node), publicando num site de laboratório descartável (WP/DB por adaptadores de laboratório). Não toca produção.
Pula se os G3 da rótulo não existirem ou estiverem vencidos."""
import hashlib, json, os, shutil, subprocess, sys, tempfile, unittest
from pathlib import Path

import release_gate as rg
from test_archdeploy import FAKE, HERE, lab_key

LABEL = os.environ.get('G3_LABEL', 'rc24')
PLUGIN = HERE.parents[2] / 'archgti-panel2'
TOPS = ('src', 'assets', 'dist', 'archgti-panel2.php')
sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()


def tree_map(root):
    return {str(p.relative_to(root)): sha(p) for t in TOPS for p in ([root / t] if (root / t).is_file() else (root / t).rglob('*')) if p.is_file()}


def g3_available():
    try:
        for p in rg.PROFILES:
            g = json.loads((rg.VQA / f'{LABEL}-{p}' / 'gate.json').read_text())
            if (rg.utcnow() - rg.parse(g['date'])).total_seconds() > rg.MAX_AGE - 600:
                return False
        return True
    except OSError:
        return False


@unittest.skipUnless(g3_available() and shutil.which('node'), 'G3 reais ausentes ou vencidos')
class RealChain(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory(); self.box = Path(self.tmp.name)
        self.key, self.pub = lab_key(self.box)
        # site de laboratório = estado "anterior" (a árvore real com 3 arquivos alterados e 1 extra removível)
        self.site = self.box / 'site'; old = self.site / 'wp-content/plugins/archgti-panel2'; old.mkdir(parents=True)
        for t in TOPS:
            (shutil.copy if (PLUGIN / t).is_file() else shutil.copytree)(PLUGIN / t, old / t)
        victims = sorted(p for p in (old / 'src').rglob('*.php'))[:3]
        for v in victims: v.write_text(v.read_text() + '\n// estado anterior\n')
        (old / 'src/arquivo-removido.php').write_text('<?php // sai no deploy\n')
        (self.site / 'wp-content/plugins/demo').mkdir(); (self.site / 'wp-content/plugins/demo/demo.php').write_text('<?php // sonda do WP falso\n')
        self.old = old; self.before = tree_map(old)
        prev = self.box / 'prev'; prev.mkdir()
        (prev / 'manifest.json').write_text(json.dumps({'release': 'prev', 'plugins': {'archgti-panel2': {'baseline': self.before, 'files': {}, 'new': False}},
                                                          'smoke': [{'wp_eval': "echo ARCHPANEL2_VERSION==='2.0.0-rc.23' ? 'AP2_RC23_OK' : 'x';", 'expect': 'AP2_RC23_OK'}], 'migration': {'type': 'none'}}))
        self.prev = prev
        (self.box / 'tables').write_text('wp_options wp_posts'); (self.box / 'schema').write_text('1'); (self.box / 'fake').write_text(FAKE)
        self.env = dict(os.environ, BOX=str(self.box), ARCHDEPLOY_HOME=str(self.box), ARCHDEPLOY_LAB='1', ARCHDEPLOY_LAB_PUBKEY=str(self.pub))
        fake = f'{sys.executable} {self.box / "fake"}'
        self.env.update(ARCHDEPLOY_WP=fake + ' wp', ARCHDEPLOY_DB_DUMP=fake + ' dump', ARCHDEPLOY_DB_CLIENT=fake + ' client')

    def tearDown(self): self.tmp.cleanup()

    def build(self, out, tree=None, label=LABEL):
        return subprocess.run([sys.executable, '-B', str(HERE / 'build.py'), label, '--prev', str(self.prev), '--out', str(out), '--environment', 'lab',
                               '--key', str(self.key), *(['--tree', str(tree)] if tree else [])], capture_output=True, text=True)

    def tool(self, cmd, rel):
        r = subprocess.run([sys.executable, '-B', str(HERE / 'archdeploy.py'), cmd, str(rel), '--site', str(self.site)], capture_output=True, text=True, env=self.env)
        return r.returncode, json.loads(r.stdout.strip().splitlines()[-1])

    def test_build_preflight_deploy_rollback_with_real_g3(self):
        # o smoke do laboratório usa wp falso: o fake imprime '1' para eval; ajusta o esperado antes de assinar não é possível (assinado),
        # então o smoke herdado é neutralizado na release anterior
        m = json.loads((self.prev / 'manifest.json').read_text()); m['smoke'] = [{'wp_eval': 'echo 1;', 'expect': '1'}]
        # a troca de versão do smoke exige o padrão ARCHPANEL2_VERSION; ver build.py
        m['smoke'] = [{'wp_eval': "echo ARCHPANEL2_VERSION==='2.0.0-rc.23' ? 1 : 0;", 'expect': '1'}]
        (self.prev / 'manifest.json').write_text(json.dumps(m))
        r = self.build(self.box / 'rel'); self.assertEqual(0, r.returncode, r.stderr + r.stdout)
        manifest = json.loads((self.box / 'rel/manifest.json').read_text())
        changed = manifest['plugins']['archgti-panel2']['files']
        self.assertIn('src/arquivo-removido.php', changed); self.assertIsNone(changed['src/arquivo-removido.php']['after'])
        self.assertGreaterEqual(len(changed), 4)
        for cmd in ('preflight', 'backup-check'):
            self.assertEqual(0, self.tool(cmd, self.box / 'rel')[0], cmd)
        self.assertEqual(self.before, tree_map(self.old))
        code, out = self.tool('deploy', self.box / 'rel')
        # o fake de WP não executa PHP: a verificação do smoke real fica fora; o que importa é o G3 e a troca de arquivos
        self.assertEqual(0, code, out)
        self.assertEqual(tree_map(PLUGIN), tree_map(self.old))
        self.assertEqual(0, self.tool('rollback', self.box / 'rel')[0])
        self.assertEqual(self.before, tree_map(self.old))

    def test_tampered_tree_cannot_be_built(self):
        evil = self.box / 'evil'; evil.mkdir()
        for t in TOPS: (shutil.copy if (PLUGIN / t).is_file() else shutil.copytree)(PLUGIN / t, evil / t)
        f = sorted((evil / 'src').rglob('*.php'))[0]; f.write_text(f.read_text() + '\n// adulterado depois do G3\n')
        r = self.build(self.box / 'rel-evil', tree=evil)
        self.assertNotEqual(0, r.returncode); self.assertIn('outro runtime', r.stderr + r.stdout)
        self.assertFalse((self.box / 'rel-evil').exists())

    def test_missing_g3_label_yields_no_package(self):
        r = self.build(self.box / 'rel-none', label='rotulo-inexistente')
        self.assertNotEqual(0, r.returncode); self.assertFalse((self.box / 'rel-none').exists())

    def test_deploy_site_after_candidate_edit_is_refused(self):
        r = self.build(self.box / 'rel'); self.assertEqual(0, r.returncode, r.stderr)
        c = next((self.box / 'rel/candidate/archgti-panel2').rglob('*.php')); c.write_text(c.read_text() + '\n// pós-homologação\n')
        code, out = self.tool('preflight', self.box / 'rel')
        self.assertEqual(1, code); self.assertEqual(self.before, tree_map(self.old))


if __name__ == '__main__':
    unittest.main()
