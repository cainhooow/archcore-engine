"""MUNDO-190: the deployed rc.40 attestation stays verifiable; any other one issued after the cutoff still needs performance evidence."""
import json, pathlib, unittest
import release_gate

REL = pathlib.Path(__file__).resolve().parents[2] / 'final234panel/rel-panel40'


@unittest.skipUnless(REL.is_dir(), 'rc.40 evidence not present')
class PerfCutoff(unittest.TestCase):
    def verify(self):
        manifest = json.loads((REL / 'manifest.json').read_text())
        issued = release_gate.parse(json.loads((REL / 'evidence/attestation.json').read_text())['issued_at'])
        return release_gate.verify(manifest, REL, now=issued)

    def test_historical_rc40_verifies(self):
        self.assertNotIn('perf', self.verify())

    def test_same_evidence_without_the_exemption_is_rejected(self):
        saved, release_gate.PERF_PRE_ENFORCEMENT = release_gate.PERF_PRE_ENFORCEMENT, frozenset()
        try:
            with self.assertRaisesRegex(ValueError, 'desempenho ausente'):
                self.verify()
        finally:
            release_gate.PERF_PRE_ENFORCEMENT = saved


if __name__ == '__main__':
    unittest.main()
