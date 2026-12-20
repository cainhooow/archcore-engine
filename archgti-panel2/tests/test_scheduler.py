#!/usr/bin/env python3
"""Contrato de evidência do agendador (sem Docker): python3 -m unittest tests/test_scheduler.py"""
import json, pathlib, sys, tempfile, unittest
sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent))
import scheduler as s


class Contract(unittest.TestCase):
    def setUp(self):
        self.tmp = pathlib.Path(tempfile.mkdtemp())
        (self.tmp / 'tests').mkdir(); (self.tmp / 'res').mkdir()
        (self.tmp / 'tests/helper.mjs').write_text('export const x = 1;')
        (self.tmp / 'tests/a.mjs').write_text("import { x } from './helper.mjs';")
        (self.tmp / 'tests/b.mjs').write_text('// independente')
        self.lab = self.tmp / 'lab.sh'; self.lab.write_text('#!/bin/sh\nexit 0\n'); self.lab.chmod(0o755)
        self.table = {'a': ('hpos', 2, 'echo ran-a; true # tests/a.mjs\necho 1 > "$T/a.json"', ['a.json']),
                      'b': ('hpos', 1, 'echo ran-b; true # tests/b.mjs', [])}

    def run_(self, env='v1', table=None, **kw):
        r = s.Run(self.tmp / 'res', self.lab, {'runtime': env}, table or self.table, {}, tests=self.tmp / 'tests', min_free=0, cwd=self.tmp, observer=getattr(self, 'observer', None), events=getattr(self, 'events_hook', None))
        r.stagger, r.tick = 0, 0.02
        rc = r.execute(**kw)
        return rc, json.loads((self.tmp / 'res/verdict.json').read_text())

    def test_observer_sees_each_finish_and_cannot_change_the_result(self):
        seen = []
        def observer(run, seq, name, record):
            seen.append((seq, name, record['rc'])); record['rc'] = 99; record['outputs'].clear(); record['outputs']['x'] = '0'; raise OSError('serviço fora')
        self.observer = observer
        self.assertEqual(self.run_()[0], 0)
        self.assertEqual(sorted(s[0] for s in seen), list(range(1, len(self.table) + 1)))
        self.assertEqual(self.run_(reuse=True)[0], 0)  # registro intacto continua reaproveitável
        self.assertEqual(len(seen), len(self.table))  # reaproveitada não é nova execução

    def test_memory_pressure_widens_the_wait_and_serializes_admission(self):
        s.swap_in_rate = lambda w=2.0: 9999
        try:
            self.assertEqual(s.wait_ms(), s.WAIT_PRESSURE_MS)
            seen = []
            real = s.Run.start
            s.Run.start = lambda self, name, spec: (seen.append(len(self.running)), real(self, name, spec))[1]
            self.run_()
            self.assertTrue(all(n == 0 for n in seen), seen)  # com swap esgotada nunca há duas suítes ao mesmo tempo
            led = json.loads((self.tmp / 'res/ledger.json').read_text())
            self.assertTrue(all(r['wait_ms'] == s.WAIT_PRESSURE_MS for r in led.values()))
        finally:
            s.Run.start = real
            s.swap_in_rate = lambda w=2.0: 0
        self.assertEqual(s.wait_ms(), s.WAIT_MS)

    def test_saturated_cpu_holds_new_labs_but_never_starves_the_queue(self):
        real_ok, real_start = s.cpu_ok, s.Run.start
        s.cpu_ok = lambda: False
        seen = []
        s.Run.start = lambda self, name, spec: (seen.append(len(self.running)), real_start(self, name, spec))[1]
        try:
            self.run_()
        finally:
            s.cpu_ok, s.Run.start = real_ok, real_start
        self.assertTrue(seen and all(n == 0 for n in seen), seen)  # com a CPU saturada só um por vez, mas todos terminam

    def test_run_lifecycle_events_are_emitted_and_cannot_change_the_result(self):
        log = []
        def boom(run, seq, kind, name, detail):
            log.append((seq, kind, name, dict(detail)))
            detail['ok'] = 'adulterado'
            raise RuntimeError('fora do ar')
        self.events_hook = boom
        self.assertEqual(self.run_()[0], 0)
        kinds = [k for _, k, _, _ in log]
        self.assertEqual((kinds[0], kinds[-1]), ('run.started', 'run.completed'))
        self.assertEqual(sorted(n for _, k, n, _ in log if k == 'check.started'), ['a', 'b'])
        self.assertEqual(log[-1][3]['ok'], True)
        self.assertEqual(self.run_(reuse=True)[0], 0)
        reused = [(n, d['fingerprint']) for _, k, n, d in log if k == 'check.reused']
        self.assertEqual(sorted(n for n, _ in reused), ['a', 'b']); self.assertTrue(all(len(f) == 64 for _, f in reused))

    def test_invalidation_event_says_why(self):
        log = []
        self.events_hook = lambda run, seq, kind, name, detail: log.append((kind, name, detail.get('reason')))
        self.run_(env='v1'); log.clear()
        self.run_(env='v2', reuse=True)  # ambiente mudou: tudo é refeito, e o motivo aparece
        self.assertEqual(sorted(n for k, n, r in log if k == 'evidence.invalidated' and r == 'inputs-changed'), ['a', 'b'])

    def test_failure_propagates_and_is_never_reused(self):
        table = dict(self.table, b=('hpos', 1, 'exit 3 # tests/b.mjs', []))
        self.assertEqual(self.run_(table=table)[0], 1)
        rc, v = self.run_(table=table, reuse=True)
        self.assertEqual((rc, v['pending'], v['reused']), (1, ['b'], ['a']))

    def test_missing_check_blocks(self):
        rc, v = self.run_(only=['a'])
        self.assertEqual((rc, v['pending']), (1, ['b']))

    def test_declared_evidence_must_exist(self):
        table = dict(self.table, b=('hpos', 1, 'true # tests/b.mjs', ['never.json']))
        self.assertEqual(self.run_(table=table)[0], 1)

    def test_identical_inputs_are_reused(self):
        self.assertEqual(self.run_()[0], 0)
        self.assertEqual(sorted(self.run_(reuse=True)[1]['reused']), ['a', 'b'])

    def test_shared_dependency_invalidates_dependents_only(self):
        self.run_()
        (self.tmp / 'tests/helper.mjs').write_text('export const x = 2;')
        self.assertEqual(self.run_(reuse=True)[1]['reused'], ['b'])

    def test_runtime_change_invalidates_everything(self):
        self.run_()
        self.assertEqual(self.run_(env='v2', reuse=True)[1]['reused'], [])

    def test_tampered_output_invalidates(self):
        self.run_()
        (self.tmp / 'res/a.json').write_text('forged')
        self.assertEqual(self.run_(reuse=True)[1]['reused'], ['b'])

    def test_unresolved_dependency_covers_whole_test_folder(self):
        self.assertIsNone(s.test_inputs('node tests/absent.mjs', self.tmp / 'tests'))
        self.assertIsNone(s.test_inputs('node tests/$t.mjs', self.tmp / 'tests'))
        self.assertEqual(s.test_inputs('node tests/a.mjs', self.tmp / 'tests'), ['a.mjs', 'helper.mjs'])

    def test_unknown_suite_is_refused(self):
        with self.assertRaises(SystemExit):
            self.run_(only=['zz'])


if __name__ == '__main__':
    unittest.main()
