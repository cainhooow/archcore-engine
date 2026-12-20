"""Gate de desempenho obrigatório na assinatura (MUNDO-190): reprovado só passa com dispensa explícita desta release."""
import json, pathlib, tempfile, unittest
import release_gate as rg

RT = lambda tree: 'r' * 63 + str(len(list(pathlib.Path(tree).rglob('*'))) % 10)  # stand-in for the node-based tree_runtime


def tree_with(dir_, version='2.0.0-rc.41'):
    t = pathlib.Path(dir_) / 'tree'; (t / 'dist/assets').mkdir(parents=True)
    (t / 'archgti-panel2.php').write_text(f' * Version: {version}\n'); (t / 'dist/assets/a.js').write_text('x')
    return t


def perf_file(dir_, tree, ok=True, version='2.0.0-rc.41', fp=None, at=None):
    f = pathlib.Path(dir_) / 'performance.json'
    checks = {'entryGzipKb': {'ok': True}, 'requests': {'ok': ok}}
    f.write_text(json.dumps({'at': at or rg.iso(rg.utcnow()), 'version': version, 'runtime_sha256': fp or RT(tree), 'checks': checks})); return f


def perf_evidence(*a, **k): return rg.perf_evidence(*a, runtime=RT, **k)


class PerfGate(unittest.TestCase):
    def setUp(self): self.d = tempfile.mkdtemp(); self.t = tree_with(self.d)
    def waiver(self, **kw):
        w = {'release_label': 'rc41', 'checks': ['requests'], 'reason': 'limite em revisão', 'operator_approved': True}; w.update(kw)
        f = pathlib.Path(self.d) / 'w.json'; f.write_text(json.dumps(w)); return f

    def test_passa_sem_dispensa(self):
        ev, _ = perf_evidence(perf_file(self.d, self.t), self.t, 'rc41'); self.assertEqual(ev['failed'], [])
    def test_reprovado_sem_dispensa_recusa(self):
        with self.assertRaisesRegex(SystemExit, 'sem dispensa'): perf_evidence(perf_file(self.d, self.t, ok=False), self.t, 'rc41')
    def test_dispensa_explicita_registra(self):
        ev, _ = perf_evidence(perf_file(self.d, self.t, ok=False), self.t, 'rc41', self.waiver()); self.assertEqual(ev['failed'], ['requests']); self.assertTrue(ev['waiver']['operator_approved'])
    def test_dispensa_de_outra_release_ou_checagem_recusa(self):
        p = perf_file(self.d, self.t, ok=False)
        for kw in ({'release_label': 'rc40'}, {'checks': ['entryGzipKb']}, {'operator_approved': False}, {'reason': ' '}):
            with self.assertRaisesRegex(SystemExit, 'dispensa inválida'): perf_evidence(p, self.t, 'rc41', self.waiver(**kw))
    def test_outro_dist_ou_versao_recusa(self):
        with self.assertRaisesRegex(SystemExit, 'outro runtime'): perf_evidence(perf_file(self.d, self.t, fp='0' * 64), self.t, 'rc41')
        with self.assertRaisesRegex(SystemExit, 'versão'): perf_evidence(perf_file(self.d, self.t, version='2.0.0-rc.40'), self.t, 'rc41')
    def test_ausente_ou_vencido_recusa(self):
        with self.assertRaisesRegex(SystemExit, 'ausente'): perf_evidence(pathlib.Path(self.d) / 'nao.json', self.t, 'rc41')
        with self.assertRaisesRegex(SystemExit, 'vencido'): perf_evidence(perf_file(self.d, self.t, at='2020-01-01T00:00:00Z'), self.t, 'rc41')



class QualificationMatrix(unittest.TestCase):
    """Assinar o painel exige a matriz do qualify.sh completa e do mesmo runtime."""
    def check(self, data):
        with tempfile.TemporaryDirectory() as d:
            f = pathlib.Path(d) / 'matrix.json'
            if data is not None: f.write_text(json.dumps(data))
            return rg.qualification_evidence(f, 'r1')

    def test_complete_matrix_of_same_runtime_passes(self):
        self.assertIn('sha256', self.check({'done': 112, 'total': 112, 'critical': '23/23', 'missing': [], 'runtime_sha256': 'r1'})[0])

    def test_absent_incomplete_critical_or_foreign_is_refused(self):
        ok = {'done': 112, 'total': 112, 'critical': '23/23', 'missing': [], 'runtime_sha256': 'r1'}
        for bad in (None, {**ok, 'done': 111, 'missing': ['Q02']}, {**ok, 'critical': '22/23'}, {**ok, 'runtime_sha256': 'r2'}, {k: v for k, v in ok.items() if k != 'runtime_sha256'}):
            with self.assertRaises(SystemExit): self.check(bad)


if __name__ == '__main__': unittest.main()
