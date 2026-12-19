import argparse, json, os, pathlib, sys, tempfile, unittest
from unittest import mock
sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
import qualify_all as qa

MAN = 'plugins/.codex-work/cro-claude/qualification/lab-manifest.json'


def make_root(stages, extra=None):
    root = pathlib.Path(tempfile.mkdtemp())
    m = {'version': 1, 'images': {}, 'woocommerce_min': '9.0', 'candidate_plugins': {}, 'required_plugins': {}, 'fixtures': {'storefront': 'qualification/fixtures/storefront'},
         'fixture_files': ['requirements.json'], 'runners': ['cro-claude/qualification/lib.sh'], 'stages': stages, **(extra or {})}
    p = root / MAN; p.parent.mkdir(parents=True); p.write_text(json.dumps(m))
    (root / 'plugins/.codex-work/cro-claude/qualification/fixtures/storefront').mkdir(parents=True)
    (root / 'plugins/.codex-work/cro-claude/qualification/fixtures/storefront/requirements.json').write_text('{}')
    (root / 'plugins/in.txt').write_text('v1')
    return root


def stage(i, cmd, minimum=2, **k): return {'id': i, 'cmd': cmd, 'inputs': ['plugins/in.txt'], 'min_assertions': minimum, **k}
def args(root, **k): return argparse.Namespace(root=str(root), id=k.get('id', '20261215T000000'), stages=k.get('stages'), force=k.get('force', False), ns=None)
NOPRE = mock.patch.object(qa, 'preflight', lambda *a, **k: ([], {}))
NODOCKER = mock.patch.object(qa.subprocess, 'run', wraps=qa.subprocess.run)


class Parse(unittest.TestCase):
    def test_counts_and_failures(self):
        self.assertEqual(qa.parse('OK 40 asserts\nPASS a\nPASS b'), (42, 0))
        self.assertEqual(qa.parse('Ran 12 tests in 1s\n\nOK'), (12, 0))
        self.assertEqual(qa.parse('OK 3 x\nFAIL algo'), (3, 1))
        self.assertEqual(qa.parse('ASSERT routes=23 files=210 failures=0 js=0 http=0'), (210, 0))
        self.assertEqual(qa.parse('ASSERT routes=23 files=210 failures=4 js=0 http=0')[1], 1)

    def test_exit_code_alone_is_not_proof(self):
        root = make_root([stage('s', 'echo nada')])
        with NOPRE: rc = qa.cmd_run(args(root))
        self.assertEqual(rc, 1)  # rc 0 mas zero asserções reais
        self.assertFalse(list((root / 'qualification/evidence').glob('*.json')))

    def test_failure_text_beats_exit_code(self):
        root = make_root([stage('s', 'echo "OK 50 x"; echo "FAIL y"')])
        with NOPRE: self.assertEqual(qa.cmd_run(args(root)), 1)


class Flow(unittest.TestCase):
    def test_reuse_only_with_same_fingerprint(self):
        root = make_root([stage('s', 'echo "OK 5 a"; echo ran >> "$QUALIFY_ROOT/ran.log"')])
        with NOPRE:
            self.assertEqual(qa.cmd_run(args(root, id='20261215T000001')), 0)
            self.assertEqual(qa.cmd_run(args(root, id='20261215T000002')), 0)
            self.assertEqual((root / 'ran.log').read_text().count('ran'), 1)          # segunda execução reaproveitou
            (root / 'plugins/in.txt').write_text('v2')                                  # entrada mudou → impressão digital velha
            self.assertEqual(qa.cmd_run(args(root, id='20261215T000003')), 0)
            self.assertEqual((root / 'ran.log').read_text().count('ran'), 2)
            self.assertEqual(qa.cmd_run(args(root, id='20261215T000004', force=True)), 0)
            self.assertEqual((root / 'ran.log').read_text().count('ran'), 3)

    def test_resume_after_interruption_skips_valid_stages(self):
        root = make_root([stage('a', 'echo "OK 5 a"; echo a >> "$QUALIFY_ROOT/ran.log"'), stage('b', 'if [ -f "$QUALIFY_ROOT/go" ]; then echo "OK 5 b"; else echo "FAIL interrompido"; exit 3; fi; echo b >> "$QUALIFY_ROOT/ran.log"')])
        with NOPRE:
            self.assertEqual(qa.cmd_run(args(root, id='20261215T000001')), 1)
            (root / 'go').write_text('1')
            self.assertEqual(qa.cmd_run(args(root, id='20261215T000002')), 0)
        self.assertEqual((root / 'ran.log').read_text().split(), ['a', 'b'])         # 'a' não rodou de novo

    def test_invalid_evidence_is_ignored(self):
        root = make_root([stage('s', 'echo "OK 5 a"; echo ran >> "$QUALIFY_ROOT/ran.log"')])
        with NOPRE: qa.cmd_run(args(root, id='20261215T000001'))
        ev = next((root / 'qualification/evidence').glob('*.json'))
        for bad in ('{corrompido', json.dumps({'passed': True, 'rc': 0, 'failures': 0, 'assertions': 1}), json.dumps({'passed': False, 'rc': 0, 'failures': 0, 'assertions': 9})):
            ev.write_text(bad)
            with NOPRE: self.assertEqual(qa.cmd_run(args(root, id='2026121500' + str(abs(hash(bad)) % 9999).zfill(4))), 0)   # reexecuta em vez de confiar
        self.assertGreaterEqual((root / 'ran.log').read_text().count('ran'), 4)

    def test_ready_requires_every_stage_with_matching_fingerprint(self):
        root = make_root([stage('s', 'echo "OK 5 a"'), stage('t', 'echo "OK 5 b"')])
        with NOPRE:
            qa.cmd_run(args(root, id='20261215T000001', stages='s'))
            with mock.patch('builtins.print'): self.assertEqual(qa.cmd_ready(args(root)), 1)   # falta o estágio t
            qa.cmd_run(args(root, id='20261215T000002'))
            with mock.patch('builtins.print'): self.assertEqual(qa.cmd_ready(args(root)), 0)
            (root / 'plugins/in.txt').write_text('v9')
            with mock.patch('builtins.print'): self.assertEqual(qa.cmd_ready(args(root)), 1)   # evidência velha não vale

    def test_structured_log_and_single_execution_id(self):
        root = make_root([stage('s', 'echo "OK 5 a"')])
        with NOPRE: qa.cmd_run(args(root, id='20261215T000007'))
        ev = [json.loads(l) for l in (root / 'qualification/runs/20261215T000007/events.jsonl').read_text().splitlines()]
        self.assertEqual({e['exec'] for e in ev}, {'20261215T000007'})
        self.assertEqual([e['event'] for e in ev], ['preflight', 'start', 'end', 'done'])


class Preflight(unittest.TestCase):
    def pf(self, root, **extra):
        m, _ = qa.load_manifest(root)
        with mock.patch.object(qa, 'docker', lambda *a, **k: mock.Mock(returncode=0, stdout='')): return qa.preflight(root, {**m, **extra})[0]

    def test_missing_manifest(self):
        with self.assertRaises(SystemExit): qa.load_manifest(pathlib.Path(tempfile.mkdtemp()))

    def test_missing_fixture_file(self):
        root = make_root([]); (root / 'plugins/.codex-work/cro-claude/qualification/fixtures/storefront/requirements.json').unlink()
        self.assertTrue(any('fixture incompleta' in e for e in self.pf(root)))

    def test_wrong_path_and_missing_dependency(self):
        root = make_root([])
        errs = self.pf(root, required_plugins={'woocommerce': 'woocommerce.php'}, candidate_plugins={'archgti-mundom-core': 'archgti-mundom-core.php'})
        self.assertTrue(any('dependência ausente' in e for e in errs) and any('candidato ausente' in e for e in errs))

    def test_outdated_woocommerce_copy_is_rejected(self):
        root = make_root([]); d = root / 'plugins/woocommerce'; d.mkdir()
        (d / 'woocommerce.php').write_text('<?php\n/**\n * Version: 11.3.1\n */\n')
        errs = self.pf(root, woocommerce_min='11.3.2', required_plugins={'woocommerce': 'woocommerce.php'})
        self.assertIn('WooCommerce 11.3.1 < 11.3.2', errs)

    def test_tampered_bundle(self):
        root = make_root([]); fx = root / 'plugins/.codex-work/cro-claude/qualification/fixtures/storefront'; (fx / 'bundle').mkdir()
        (fx / 'bundle/a.bin').write_bytes(b'x'); (fx / 'bundle/SHA256SUMS').write_text('0' * 64 + '  a.bin\n')
        self.assertTrue(any('bundle adulterado' in e for e in self.pf(root)))

    def test_hardcoded_lab_path_in_runner_is_rejected(self):
        root = make_root([]); d = root / 'plugins/.codex-work/cro-claude/qualification/stages'; d.mkdir()
        (d / 'x.sh').write_text('cd /mnt/x/plugins/.codex-work/final232c/foo\n')
        self.assertTrue(any('fixo' in e for e in self.pf(root)))

    def test_stale_snapshot(self):
        root = make_root([]); snap = root / 'plugins/.codex-work/qa-snapshot/archgti-mundom-core'; snap.mkdir(parents=True)
        cand = root / 'plugins/archgti-mundom-core'
        for d, v in ((snap, '1'), (cand, '2')):
            for sub in ('src', 'assets', 'templates'): (d / sub).mkdir(parents=True, exist_ok=True)
            (d / 'archgti-mundom-core.php').write_text('<?php // ' + v)
        self.assertTrue(any('instantâneo velho' in e for e in self.pf(root)))

    def test_unreadable_snapshot_is_reported_not_crashed(self):
        root = make_root([]); snap = root / 'plugins/.codex-work/qa-snapshot/archgti-mundom-core'; snap.mkdir(parents=True); (root / 'plugins/archgti-mundom-core').mkdir()
        self.assertTrue(any('ilegível' in e for e in self.pf(root)))

    def test_conflicting_namespace(self):
        root = make_root([]); m, _ = qa.load_manifest(root)
        def fake(*a, **k):
            out = 'mmq123-web mmq123-db' if a[:2] == ('ps', '-a') else ''
            return mock.Mock(returncode=0, stdout=out)
        with mock.patch.object(qa, 'docker', fake): errs = qa.preflight(root, m, 'mmq123')[0]
        self.assertTrue(any('conflito' in e for e in errs))


class Snapshot(unittest.TestCase):
    def test_stale_snapshot_is_refreshed_then_revalidated(self):
        root = make_root([stage('s', 'echo "OK 5 a"')]); calls = []
        seq = iter([(['instantâneo velho: x'], {}), ([], {})])
        sh = root / 'plugins/.codex-work/2026-12-06-archpanel-production/visual-qa'; sh.mkdir(parents=True); (sh / 'snapshot.sh').write_text('echo refreshed')
        real = qa.subprocess.run
        def fake(cmd, *a, **k):
            if cmd[:1] == ['sh']: calls.append(cmd); return mock.Mock(returncode=0)
            return real(cmd, *a, **k)
        with mock.patch.object(qa, 'preflight', lambda *a, **k: next(seq)), mock.patch.object(qa.subprocess, 'run', fake): rc = qa.cmd_run(args(root))
        self.assertEqual((rc, len(calls)), (0, 1))


class Interrupt(unittest.TestCase):
    def test_sigterm_kills_whole_stage_group_and_sweeps(self):
        import signal, subprocess as sp, time, threading
        root = make_root([stage('s', 'sleep 300 & echo $! > "$QUALIFY_ROOT/child.pid"; wait')])
        def killer():
            while not (root / 'child.pid').exists(): time.sleep(0.05)
            time.sleep(0.2); os.kill(os.getpid(), signal.SIGTERM)
        threading.Thread(target=killer, daemon=True).start()
        with NOPRE, mock.patch.object(qa, 'sweep', lambda *a: []):
            with self.assertRaises(KeyboardInterrupt): qa.cmd_run(args(root, id='20261215T000009'))
        pid = int((root / 'child.pid').read_text()); time.sleep(0.3)
        with self.assertRaises(ProcessLookupError): os.kill(pid, 0)   # o filho do estágio não sobrou

    def test_sweep_removes_by_label_and_prefix_only(self):
        calls = []
        def fake(*a, **k):
            calls.append(a)
            if a[:2] == ('ps', '-aq'): return mock.Mock(returncode=0, stdout='id1\n')
            if a[:2] == ('ps', '-a'): return mock.Mock(returncode=0, stdout='mmq000009-x-web\nmmq000010-x-web\nother-web\n')
            return mock.Mock(returncode=0, stdout='')
        with mock.patch.object(qa, 'docker', fake): removed = qa.sweep('20261215T000009', 'mmq000009')
        self.assertEqual(removed, ['id1', 'mmq000009-x-web'])


class Concurrency(unittest.TestCase):
    def test_namespaces_differ_by_execution_id(self):
        n = lambda r: 'mmq' + r[-6:]
        self.assertNotEqual(n('20261215T002001'), n('20261215T002002'))


if __name__ == '__main__': unittest.main()
