import copy, json, pathlib, tempfile, unittest, zipfile
import vendor_release as vr

def mkzip(d, slug='acme', version='1.2.3'):
    p = pathlib.Path(d) / f'{slug}.{version}.zip'
    with zipfile.ZipFile(p, 'w') as z:
        z.writestr(f'{slug}/{slug}.php', f'<?php\n/*\n * Plugin Name: Acme\n * Version: {version}\n */'); z.writestr(f'{slug}/vendor/composer/installed.json', json.dumps({'packages': [{'name': 'a/b', 'version': '1.0'}, {'name': 'x/dev', 'version': '2'}], 'dev-package-names': ['x/dev']}))
    return p

def lab(d, slug='acme', to='acme.1.2.3', **kw):
    t = {'from': 'acme.1.2.2', 'to': to, 'baseline_ok': True, 'upgrade_ok': True, 'rollback_ok': True, 'tables_added': [], 'after_rollback_tables_extra_vs_baseline': [], 'options_added': [], 'php_fatal_lines_in_log': ''}; t.update(kw)
    f = pathlib.Path(d) / 'lab.json'; f.write_text(json.dumps({'lab': {'profile': 'prod85', 'php': 'PHP 8.5.14 (cli)'}, 'wp': '7.2', 'targets': {slug: t}})); return f

class V(unittest.TestCase):
    def setUp(self): self.d = tempfile.mkdtemp(); self.z = mkzip(self.d)
    def rec(self, **kw): return vr.collect('acme', '1.2.3', self.z, lab(self.d, **kw), official=self.z, baseline_zip=self.z)
    def approved(self, r): r['approval'] = {'by': 'op', 'at': 'x', 'zip_sha256': r['provenance']['zip_sha256']}; return r

    def test_clean_record_needs_only_approval(self):
        r = self.rec(); self.assertEqual(vr.problems(r, 'compat'), []); self.assertIn('aprovação', ' '.join(vr.problems(r, 'deploy'))); self.assertEqual(vr.problems(self.approved(r), 'deploy'), [])
    def test_sbom_separates_dev_components(self):
        r = self.rec(); self.assertEqual((r['sbom']['runtime_components'], r['sbom']['dev_components_shipped']), (1, 1))
    def test_failed_rollback_or_fatal_blocks(self):
        for kw in ({'rollback_ok': False}, {'upgrade_ok': False}, {'php_fatal_lines_in_log': 'PHP Fatal error'}):
            self.assertTrue(vr.problems(self.rec(**kw), 'compat'), kw)
    def test_tables_left_after_rollback_need_decision(self):
        self.assertIn('tabelas remanescentes', ' '.join(vr.problems(self.rec(after_rollback_tables_extra_vs_baseline=['wp_x']), 'compat')))
    def test_leftover_table_passes_only_with_written_decision(self):
        r = vr.collect('acme', '1.2.3', self.z, lab(self.d, after_rollback_tables_extra_vs_baseline=['wp_x']), official=self.z, decisions={'wp_x': 'aditiva, vazia, sem leitores na versão anterior'})
        self.assertEqual(vr.problems(r, 'compat'), [])
    def test_lab_must_match_production_parity(self):
        r = self.rec(); r['compat']['php'] = 'PHP 8.3.1'; self.assertIn('paridade', ' '.join(vr.problems(r, 'compat')))
        r = self.rec(); r['compat']['wp'] = '6.9'; self.assertIn('paridade', ' '.join(vr.problems(r, 'compat')))
    def test_lab_tested_other_version_blocks(self):
        self.assertIn('outra versão', ' '.join(vr.problems(self.rec(to='acme.1.2.4'), 'compat')))
    def test_header_version_must_match(self):
        r = self.rec(); r['version'] = '9.9.9'; self.assertIn('cabeçalho', ' '.join(vr.problems(r, 'compat')))
    def test_zip_must_match_fresh_official_download(self):
        other = mkzip(tempfile.mkdtemp())
        with zipfile.ZipFile(other, 'a') as z: z.writestr('acme/x.php', 'tampered')
        r = vr.collect('acme', '1.2.3', self.z, lab(self.d), official=other); self.assertIn('download novo', ' '.join(vr.problems(r, 'compat')))
    def test_wrong_root_rejected(self):
        with self.assertRaises(SystemExit): vr.collect('other', '1.2.3', self.z, lab(self.d), official=self.z)
    def test_advisory_requires_classification(self):
        r = self.rec(); r['advisories'] = [{'id': 'GHSA-1', 'applicability': 'maybe', 'rationale': ''}]; self.assertIn('GHSA-1', ' '.join(vr.problems(r, 'compat')))
        r['advisories'] = [{'id': 'GHSA-1', 'applicability': 'accepted-residual', 'rationale': 'dev-only'}]; self.assertIn('aceite de risco', ' '.join(vr.problems(r, 'compat')))
        r['advisories'] = [{'id': 'GHSA-1', 'applicability': 'accepted-residual', 'rationale': 'dev-only', 'acceptance': {'by': 'op', 'at': 'x', 'advisory': 'GHSA-1'}}]; self.assertEqual(vr.problems(r, 'compat'), [])
    def test_unresolved_advisory_needs_explicit_acknowledgement_in_approval(self):
        r = self.approved(self.rec()); r['advisories'] = [{'id': 'GHSA-2', 'applicability': 'unresolved-pending-operator', 'rationale': 'no fix upstream'}]
        self.assertEqual(vr.problems(r, 'compat'), []); self.assertIn('reconhecê-lo', ' '.join(vr.problems(r, 'deploy')))
        r['approval']['acknowledges_unresolved'] = True; self.assertEqual(vr.problems(r, 'deploy'), [])
    def test_approval_is_bound_to_the_package(self):
        r = self.approved(self.rec()); r['provenance']['zip_sha256'] = '0' * 64; self.assertIn('aprovação', ' '.join(vr.problems(r, 'deploy')))
    def test_recollect_with_new_zip_drops_approval(self):
        r = self.approved(self.rec()); z2 = mkzip(tempfile.mkdtemp()); 
        with zipfile.ZipFile(z2, 'a') as z: z.writestr('acme/extra.php', 'x')
        self.assertIsNone(vr.collect('acme', '1.2.3', z2, lab(self.d), previous=r, official=z2)['approval'])
    def test_acceptance_needs_inventory_and_checks(self):
        r = self.approved(self.rec()); self.assertIn('inventário', ' '.join(vr.problems(r, 'accepted')))
        r['deploy'] = {'inventory_after': True, 'version_live': '1.2.3'}; r['acceptance'] = {'checks': {'home': True, 'checkout': False}}; self.assertIn('aceite', ' '.join(vr.problems(r, 'accepted')))
        r['acceptance'] = {'checks': {'home': True, 'checkout': True}}; self.assertEqual(vr.problems(r, 'accepted'), [])
if __name__ == '__main__': unittest.main()
