# Downgrade da Vitrine: conteudo oculto nunca volta a publico por rollback. python3 test_content_downgrade.py
import contextlib, hashlib, json, subprocess, sys, tarfile, tempfile, unittest, zipfile
from pathlib import Path
HERE = Path(__file__).resolve().parent
sys.path.insert(0, str(HERE))
import archdeploy

WORK = HERE.parents[1]
NEW = {'archgti-mundom-core': WORK / 'round6/final238/plugins/archgti-mundom-core', 'archgti-panel2': WORK / 'round6/rel-panel49/candidate/archgti-panel2'}
OLD_PANEL = next((WORK / 'cro-claude/archpanel2/release/2.0.0-rc.47').glob('archgti-panel2-*.zip'))   # pacote publicado
OLD_CORE = WORK / 'round6/prod38/archgti-mundom-core'   # alpha.37: publicada, ignora rascunho e periodo


class Fake(archdeploy.Release):
    def __init__(self, box, plugin, current, previous, option):
        rel = archdeploy.VITRINE_FILES[plugin][0]
        self.dir, self.backup_dir, self.option = box, box / 'backup', option
        self.site = box / 'site'
        live = self.plugin_root(plugin) / rel
        live.parent.mkdir(parents=True)
        live.write_text(current)
        self.backup_dir.mkdir()
        old = box / 'old' / plugin / rel
        old.parent.mkdir(parents=True)
        old.write_text(previous)
        with tarfile.open(self.backup_dir / 'b.tar.gz', 'w:gz') as tar:
            tar.add(box / 'old' / plugin, arcname=plugin)
        (self.backup_dir / 'integrity.json').write_text(json.dumps({'files': {plugin: {'file': 'b.tar.gz'}}}))
        self.plugins = {plugin: {'files': {rel: {'before': 'x', 'after': 'y'}}}}
        self.live = live

    def vitrine_option(self):
        return self.option


def source(tree, plugin):
    return (tree / archdeploy.VITRINE_FILES[plugin][0]).read_text()


def option(**fields):
    return {'schema': 1, 'collections': [{'slug': 'a', 'title': 'A', 'products': [1], **fields}]}


# Codigo que nao conhece nenhum recurso (painel/Core antigos).
BLIND = '<?php // le apenas slug, title e products\n'
HIDDEN = [option(draft=True), option(**{'from': '2027-01-01T00:00'}), option(until='2026-01-01T00:00'),
          option(campaign={'repeat': 'weekly'}), option(fill='recent'), option(swaps=[2])]


class ContentDowngradeTest(unittest.TestCase):
    def guard(self, plugin, previous, data):
        with tempfile.TemporaryDirectory() as tmp:
            release = Fake(Path(tmp), plugin, source(NEW[plugin], plugin), previous, data)
            before = hashlib.sha256(release.live.read_bytes()).hexdigest()
            try:
                release.guard_content_downgrade()
                return None
            except archdeploy.Abort as error:
                self.assertEqual(before, hashlib.sha256(release.live.read_bytes()).hexdigest())
                return str(error)

    def test_hidden_content_blocks_every_blind_target(self):
        for plugin in NEW:
            for data in HIDDEN:
                with self.subTest(plugin=plugin, data=data):
                    self.assertIn('rollback bloqueado', self.guard(plugin, BLIND, data) or '')

    def test_real_published_core_alpha37_is_refused_for_drafts(self):
        self.assertIn('rascunho', self.guard('archgti-mundom-core', source(OLD_CORE, 'archgti-mundom-core'), option(draft=True)))

    def test_real_published_panel_rc47_is_refused_for_drafts(self):
        with zipfile.ZipFile(OLD_PANEL) as z:
            old = z.read('archgti-panel2/' + archdeploy.VITRINE_FILES['archgti-panel2'][0]).decode()
        self.assertIn('rascunho', self.guard('archgti-panel2', old, option(draft=True)) or '')

    def test_guarded_schema_counts_as_a_feature(self):
        self.assertIn('schema', archdeploy.vitrine_features({'schema': 2, 'collections': []}))

    def test_publishing_an_older_package_is_refused(self):
        with tempfile.TemporaryDirectory() as tmp:
            release = Fake(Path(tmp), 'archgti-mundom-core', source(NEW['archgti-mundom-core'], 'archgti-mundom-core'), BLIND, option(draft=True))
            rel = archdeploy.VITRINE_FILES['archgti-mundom-core'][0]
            candidate = release.dir / 'candidate/archgti-mundom-core' / rel
            candidate.parent.mkdir(parents=True)
            candidate.write_text(source(OLD_CORE, 'archgti-mundom-core'))
            with self.assertRaisesRegex(archdeploy.Abort, 'publicacao bloqueado'):
                release.check_content_downgrade()

    def test_plain_collections_and_capable_targets_roll_back(self):
        for plugin in NEW:
            self.assertIsNone(self.guard(plugin, BLIND, option()))
            self.assertIsNone(self.guard(plugin, BLIND, {}))
            self.assertIsNone(self.guard(plugin, source(NEW[plugin], plugin), option(draft=True)))

    def test_option_is_read_from_serialized_sql(self):
        raw = subprocess.run(['php', '-r', 'echo bin2hex(serialize(["schema"=>1,"collections"=>[["slug"=>"a","draft"=>true]]]));'], capture_output=True, text=True, check=True).stdout
        with tempfile.TemporaryDirectory() as tmp:
            client = Path(tmp) / 'client.py'
            client.write_text(f"import sys\nq=sys.argv[sys.argv.index('-e')+1]\nprint('wp_options wp_posts' if q=='SHOW TABLES' else '{raw}')\n")

            class Sql(archdeploy.Release):
                def __init__(self):
                    pass

                @contextlib.contextmanager
                def db(self):
                    yield [], [sys.executable, str(client)], 'wp', None
            self.assertEqual({'draft'}, archdeploy.vitrine_features(Sql().vitrine_option()))


if __name__ == '__main__':
    unittest.main()
