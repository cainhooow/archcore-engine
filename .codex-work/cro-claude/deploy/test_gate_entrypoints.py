"""MUNDO-190: ataques ao release gate pelos entrypoints reais (archdeploy.py, mkrelease.py, release_gate.py), em laboratório isolado.
Nenhum caso pode publicar; o site de teste deve permanecer intacto e sem diário de deploy."""
import datetime, json, os, shutil, subprocess, sys, time, unittest
from pathlib import Path

import unittest.mock
import release_gate as rg
from test_archdeploy import HERE, Harness, LAB_RUNTIME, fake_vqa, lab_key


class GateAttackTest(Harness, unittest.TestCase):
    def refuse(self, release=None, command='deploy', needle=None, **env):
        before = self.snapshot()
        for cmd in (['preflight', 'backup-check', 'deploy'] if command == 'all' else [command]):
            code, out = self.run_tool(cmd, release, **env)
            self.assertEqual(1, code, (cmd, out))
            self.assertEqual('ABORT', out['result'], (cmd, out))
            if needle:
                self.assertIn(needle, out['error'], (cmd, out))
        self.assert_untouched(before)
        self.assertFalse((Path(release or self.release) / 'journal.json').exists())
        self.assertFalse((Path(release or self.release) / 'backup').exists())

    def att(self, rel=None):
        return json.loads((Path(rel or self.release) / 'evidence/attestation.json').read_text())

    def resign_evidence_only(self, rel):
        """Atacante recalcula TODOS os hashes do atestado depois de adulterar a evidência, mas não tem a chave."""
        a = self.att(rel)
        for p in rg.PROFILES:
            a['g3']['profiles'][p]['gate_sha256'] = rg.sha((Path(rel) / f'evidence/{p}.gate.json').read_bytes())
        (Path(rel) / 'evidence/attestation.json').write_bytes(rg.canon(a))

    # ---- caminho feliz pelos entrypoints reais ----
    def test_valid_release_deploys_and_rolls_back(self):
        before = self.snapshot()
        for cmd in ('preflight', 'backup-check', 'deploy'):
            self.assertEqual(0, self.run_tool(cmd)[0], cmd)
        self.assertIn('v2', self.snapshot()['demo.php'])
        self.assertEqual(0, self.run_tool('rollback')[0])
        self.assertEqual(before, self.snapshot())

    def test_rollback_does_not_need_gate(self):
        self.assertEqual(0, self.run_tool('deploy')[0])
        (self.release / 'evidence/attestation.sig').unlink()
        self.assertEqual(0, self.run_tool('rollback')[0])

    # ---- ausência / bypass ----
    def test_unsigned_release_never_publishes(self):
        self.refuse(self.make_release('nosig', sign=False), 'all', 'G3 obrigatorio')

    def test_no_flag_or_environment_skips_the_gate(self):
        rel = self.make_release('nosig2', sign=False)
        for flag in ('--skip-g3', '--no-visual-gate', '--force', '--no-gate'):
            r = subprocess.run([sys.executable, str(HERE / 'archdeploy.py'), 'deploy', str(rel), '--site', str(self.site), flag, 'x'], capture_output=True, text=True, env=dict(os.environ, ARCHDEPLOY_HOME=str(self.box)))
            self.assertEqual(2, r.returncode, flag)
        for var in ('ARCHDEPLOY_SKIP_G3', 'ARCHDEPLOY_NO_GATE', 'ARCHDEPLOY_FORCE', 'G3_GATE', 'AP2_SKIP_G3'):
            self.refuse(rel, 'deploy', 'G3 obrigatorio', **{var: '1'})

    def test_mkrelease_waiver_does_not_make_a_deployable_release(self):
        out = self.box / 'waived'
        subprocess.run([sys.executable, str(HERE / 'mkrelease.py'), str(out), '--plugin', str(self.local), '--base', str(self.box / 'base/demo'),
                        '--no-visual-gate', 'urgente'], check=True, capture_output=True)
        self.refuse(out, 'all', 'G3 obrigatorio')

    def test_lab_attestation_is_refused_in_production_mode(self):
        before = self.snapshot()
        e = {k: v for k, v in os.environ.items() if not k.startswith('ARCHDEPLOY_')}
        r = subprocess.run([sys.executable, str(HERE / 'archdeploy.py'), 'preflight', str(self.release), '--site', str(self.site)], capture_output=True, text=True, env=dict(e, ARCHDEPLOY_HOME=str(self.box)))
        self.assertEqual(1, r.returncode)
        self.assertIn('G3 obrigatorio', r.stdout)
        self.assertEqual(before, self.snapshot())

    def test_adapters_and_faults_are_lab_only(self):
        e = {k: v for k, v in os.environ.items() if not k.startswith('ARCHDEPLOY_')}
        for k, v in (('ARCHDEPLOY_WP', 'true'), ('ARCHDEPLOY_DB_DUMP', 'true'), ('ARCHDEPLOY_FAULT', 'before-apply')):
            r = subprocess.run([sys.executable, str(HERE / 'archdeploy.py'), 'preflight', str(self.release), '--site', str(self.site)], capture_output=True, text=True, env=dict(e, ARCHDEPLOY_HOME=str(self.box), **{k: v}))
            self.assertEqual(1, r.returncode, k)

    def test_lab_key_via_env_cannot_validate_production_attestation(self):
        # um atestado "production" assinado com a chave de laboratório não vale para a chave fixada em produção
        rel = self.make_release('prodfake', sign=False)
        with unittest.mock.patch.object(rg, 'QUALIFIABLE', rg.QUALIFIABLE | {'demo'}), unittest.mock.patch.object(rg, 'package_boundary', lambda fm, plugin: None): self.sign(rel, environment='production')
        e = {k: v for k, v in os.environ.items() if not k.startswith('ARCHDEPLOY_')}
        r = subprocess.run([sys.executable, str(HERE / 'archdeploy.py'), 'preflight', str(rel), '--site', str(self.site)], capture_output=True, text=True, env=dict(e, ARCHDEPLOY_HOME=str(self.box)))
        self.assertEqual(1, r.returncode)
        self.assertIn('assinatura', r.stdout)

    def test_module_shadowing_inside_release_is_ignored(self):
        rel = self.make_release('shadow', sign=False)
        (rel / 'release_gate.py').write_text('def verify(*a, **k): return {}\n')
        (rel / 'evidence').mkdir(exist_ok=True)
        self.refuse(rel, 'all', 'G3 obrigatorio')

    # ---- adulteração ----
    def test_candidate_file_changed_after_homologation(self):
        (self.release / 'candidate/demo/demo.php').write_text('<?php // backdoor\n')
        self.refuse(None, 'all', 'candidato divergente')

    def test_attacker_swaps_candidate_and_recomputes_manifest_hash(self):
        evil = b'<?php // evil\n'
        (self.release / 'candidate/demo/demo.php').write_bytes(evil)
        m = json.loads((self.release / 'manifest.json').read_text())
        m['plugins']['demo']['files']['demo.php']['after'] = rg.sha(evil)
        (self.release / 'manifest.json').write_text(json.dumps(m))
        self.refuse(None, 'all', 'homologa')

    def test_manifest_fields_executed_by_deploy_are_covered(self):
        for field, value in (('smoke', []), ('adapters', {'wp': 'true'}), ('migration', {'type': 'none'}), ('required_tables', []), ('min_free_bytes', 1)):
            with self.subTest(field=field):
                rel = self.make_release('m-' + field)
                m = json.loads((rel / 'manifest.json').read_text()); m[field] = value
                (rel / 'manifest.json').write_text(json.dumps(m))
                self.refuse(rel, 'preflight', 'manifesto alterado')

    def test_extra_or_removed_plugin_in_manifest(self):
        m = json.loads((self.release / 'manifest.json').read_text())
        m['plugins']['outro'] = {'baseline': {}, 'files': {'x.php': {'before': None, 'after': rg.sha(b'x')}}, 'new': True}
        (self.release / 'manifest.json').write_text(json.dumps(m))
        self.refuse(None, 'preflight', 'manifesto alterado')

    def test_gate_evidence_tampered_with_hashes_recomputed(self):
        f = self.release / 'evidence/mobile.gate.json'
        g = json.loads(f.read_text()); g['routes'] = 1; g['pass'] = True; f.write_text(json.dumps(g))
        self.resign_evidence_only(self.release)
        self.refuse(None, 'preflight', 'assinatura')

    def test_failed_gate_swapped_in(self):
        f = self.release / 'evidence/desktop.gate.json'
        g = json.loads(f.read_text()); g['pass'] = False; f.write_text(json.dumps(g))
        self.refuse(None, 'preflight', 'adulterado')

    def test_attestation_signed_by_another_key(self):
        other, _ = lab_key(self.box)  # sobrescreve lab.pem do box, não o da classe
        rel = self.make_release('otherkey', sign=False)
        self.sign(rel, key=other)
        self.refuse(rel, 'preflight', 'assinatura')

    def test_attestation_of_another_release_is_not_reusable(self):
        other = self.make_release('outra')
        m = json.loads((other / 'manifest.json').read_text()); m['release'] += '-x'
        # reaproveita atestado + evidências da release 'rel' em manifesto de outra release
        shutil.rmtree(other / 'evidence'); shutil.copytree(self.release / 'evidence', other / 'evidence')
        (other / 'manifest.json').write_text(json.dumps(m))
        self.refuse(other, 'preflight')

    def test_bit_flip_in_signature(self):
        s = bytearray((self.release / 'evidence/attestation.sig').read_bytes()); s[3] ^= 1
        (self.release / 'evidence/attestation.sig').write_bytes(bytes(s))
        self.refuse(None, 'preflight', 'assinatura')

    def test_non_canonical_attestation(self):
        p = self.release / 'evidence/attestation.json'
        p.write_text(json.dumps(json.loads(p.read_text()), indent=1))
        self.refuse(None, 'preflight')

    # ---- validade ----
    def test_expired_gate_cannot_be_signed(self):
        old = rg.iso(rg.utcnow() - datetime.timedelta(hours=25))
        rel = self.make_release('oldgate', sign=False)
        with self.assertRaises(SystemExit) as c:
            self.sign(rel, vqa=fake_vqa(self.box / 'vqa-old', date=old))
        self.assertIn('vencido', str(c.exception))

    def test_expired_attestation(self):
        rel = self.make_release('oldatt', sign=False)
        self.sign(rel, issued_at=rg.utcnow() - datetime.timedelta(hours=30), vqa=fake_vqa(self.box / 'vqa-new'))
        self.refuse(rel, 'all', 'vencido')

    def test_attestation_expiring_during_backup_blocks_apply(self):
        rel = self.make_release('shortlife', sign=False)
        self.sign(rel, validity=3)
        self.assertEqual(0, self.run_tool('preflight', rel)[0])
        time.sleep(4)
        self.refuse(rel, 'deploy', 'vencido')

    def test_gate_older_than_24h_inside_valid_attestation(self):
        # evidência envelhecida depois da assinatura: verify recalcula a idade dos gates
        os.environ['ARCHDEPLOY_LAB'] = '1'; os.environ['ARCHDEPLOY_LAB_PUBKEY'] = str(self.pub)
        self.addCleanup(lambda: [os.environ.pop(k, None) for k in ('ARCHDEPLOY_LAB', 'ARCHDEPLOY_LAB_PUBKEY')])
        a2 = rg.verify(json.loads((self.release / 'manifest.json').read_text()), self.release, now=rg.utcnow() + datetime.timedelta(hours=23))
        self.assertTrue(a2)
        with self.assertRaises(ValueError):
            rg.verify(json.loads((self.release / 'manifest.json').read_text()), self.release, now=rg.utcnow() + datetime.timedelta(hours=25))

    # ---- runtime x artefato x evidência ----
    def test_gate_for_another_runtime_cannot_be_signed(self):
        rel = self.make_release('otherrt', sign=False)
        with self.assertRaises(SystemExit) as c:
            self.sign(rel, vqa=fake_vqa(self.box / 'vqa-rt', runtime='ee' * 32))
        self.assertIn('outro runtime', str(c.exception))

    def test_failed_or_erroring_gate_cannot_be_signed(self):
        for over in ({'pass': False}, {'errors': ['x']}, {'failures': ['y']}):
            with self.subTest(over=over):
                rel = self.make_release('bad', sign=False)
                with self.assertRaises(SystemExit):
                    self.sign(rel, vqa=fake_vqa(self.box / 'vqa-bad', **over))
                shutil.rmtree(rel)

    def test_candidate_tree_must_match_manifest(self):
        rel = self.make_release('treediff', sign=False)
        (self.local / 'docs/extra.md').write_text('fora do manifesto\n')
        with self.assertRaises(SystemExit) as c:
            self.sign(rel)
        self.assertIn('árvore do candidato difere', str(c.exception))

    def test_swapping_one_profile_with_valid_gate_from_another_run(self):
        other = fake_vqa(self.box / 'vqa-other', runtime='ff' * 32)
        shutil.copy(other / 'lab-webkit/gate.json', self.release / 'evidence/webkit.gate.json')
        self.refuse(None, 'preflight', 'adulterado')

    def test_panel2_manifest_must_cover_qualified_runtime_dirs(self):
        rel = self.make_release('tops', sign=False)
        m = json.loads((rel / 'manifest.json').read_text())
        with self.assertRaises(SystemExit) as c:
            rg.sign(m, rel, 'demo', self.local, 'lab', 'lab', key=self.key, runtime=lambda t: LAB_RUNTIME, vqa=fake_vqa(self.box / 'vqa'), required_tops=('src', 'dist'))
        self.assertIn('não cobre', str(c.exception))

    def test_multi_plugin_release_not_signable(self):
        rel = self.make_release('multi', sign=False)
        m = json.loads((rel / 'manifest.json').read_text())
        m['plugins']['outro'] = {'baseline': {}, 'files': {}, 'new': True}
        with self.assertRaises(SystemExit):
            rg.sign(m, rel, 'demo', self.local, 'lab', 'lab', key=self.key, runtime=lambda t: LAB_RUNTIME, vqa=fake_vqa(self.box / 'vqa'))

    def test_other_plugins_have_no_production_signing_path(self):
        rel = self.make_release('core', sign=False)
        m = json.loads((rel / 'manifest.json').read_text())
        for plugin in ('archgti-reviews', 'archgti-wishlist', 'unknown-plugin'):
            with self.assertRaises(SystemExit) as c:
                rg.sign(m, rel, plugin, self.local, 'rc24', 'production', key=self.key, runtime=lambda t: LAB_RUNTIME, vqa=fake_vqa(self.box / 'vqa'))
            self.assertIn('no qualification policy', str(c.exception))
            self.assertFalse((rel / 'evidence' / 'attestation.sig').exists())

    def test_suite_plugins_need_all_three_profiles_bound_to_their_own_runtime(self):
        """CE/Marketing/Delirevey: hpos+cpt+browser gates bound to the plugin runtime; missing, foreign or failing gates are refused."""
        rel = self.make_release('core', sign=False)
        m = json.loads((rel / 'manifest.json').read_text())
        for plugin in ('archgti-conversion-engine', 'archgti-marketing-engine', 'delirevey'):
            self.assertEqual(rg.POLICY[plugin]['profiles'], ('hpos', 'cpt', 'browser'))
            with self.assertRaises(SystemExit) as c:   # no gate at all
                rg.sign(m, rel, plugin, self.local, 'none', 'production', key=self.key, runtime=lambda t: LAB_RUNTIME, vqa=self.box / 'empty-vqa')
            self.assertFalse((rel / 'evidence' / 'attestation.sig').exists())
        # a panel2-style (desktop/mobile/webkit) gate is not a suite gate
        with self.assertRaises(SystemExit):
            rg.sign(m, rel, 'delirevey', self.local, 'rc24', 'production', key=self.key, runtime=lambda t: LAB_RUNTIME, vqa=fake_vqa(self.box / 'vqa'))

    def test_auth_form_refuses_missing_incomplete_and_foreign_gates(self):
        self.assertIn('mundo-m-auth-form', rg.QUALIFIABLE)
        self.assertEqual(rg.POLICY['mundo-m-auth-form']['profiles'], ('hpos', 'cpt', 'browser'))
        def gates(name, profiles, runtime=LAB_RUNTIME):
            d0 = self.box / name
            for prof in profiles:
                d = d0 / f'au-{prof}'; d.mkdir(parents=True, exist_ok=True)
                (d / 'gate.json').write_text(json.dumps({'label': f'au-{prof}', 'plugin': 'mundo-m-auth-form', 'profile': prof, 'pass': True, 'errors': [], 'failures': [], 'date': rg.iso(rg.utcnow()),
                                                          'routes': 3, 'files': 3, 'runtime_sha256': runtime, 'reports_sha256': 'ab' * 32}))
            return d0
        out = self.box / 'au-out'; out.mkdir()
        all3 = ('hpos', 'cpt', 'browser')
        _, ev = rg.collect('au', self.local, out, runtime=lambda t: LAB_RUNTIME, vqa=gates('au-ok', all3), plugin='mundo-m-auth-form')
        self.assertEqual(sorted(ev), sorted(all3))
        with self.assertRaises(SystemExit) as c:
            rg.collect('au', self.local, out, runtime=lambda t: LAB_RUNTIME, vqa=gates('au-two', all3[:2]), plugin='mundo-m-auth-form')
        self.assertIn('G3 ausente', str(c.exception))
        with self.assertRaises(SystemExit) as c:
            rg.collect('au', self.local, out, runtime=lambda t: LAB_RUNTIME, vqa=gates('au-foreign', all3, runtime='ee' * 32), plugin='mundo-m-auth-form')
        self.assertIn('outro runtime', str(c.exception))

    def test_core_needs_its_own_gate_bound_to_its_own_runtime(self):
        rel = self.make_release('core', sign=False)
        m = json.loads((rel / 'manifest.json').read_text())
        # panel2-style gate (three profiles, other runtime) must not qualify core: its gate lives at reports/<label>/gate.json
        with self.assertRaises(SystemExit) as c:
            rg.sign(m, rel, 'archgti-mundom-core', self.local, 'rc24', 'production', key=self.key, runtime=lambda t: LAB_RUNTIME, vqa=fake_vqa(self.box / 'vqa'))
        self.assertTrue('G3 ausente' in str(c.exception) or 'manifesto' in str(c.exception) or 'cobre' in str(c.exception), str(c.exception))
        self.assertFalse((rel / 'evidence' / 'attestation.sig').exists())

    def _am_gates(self, directory, profiles, runtime=LAB_RUNTIME, **over):
        date = rg.iso(rg.utcnow())
        for prof in profiles:
            d = Path(directory) / f'am-{prof}'; d.mkdir(parents=True, exist_ok=True)
            (d / 'gate.json').write_text(json.dumps({'label': f'am-{prof}', 'plugin': 'account-manager', 'profile': prof, 'pass': True, 'errors': [], 'failures': [], 'date': date, 'routes': 9, 'files': 1500,
                                                      'runtime_sha256': runtime, 'reports_sha256': 'ab' * 32, **over}))
        return Path(directory)

    def test_account_manager_needs_engine_connector_rollback_bound_to_its_own_runtime(self):
        """Account Manager (MUNDO-227..230): qualifiable only with engine+connector+rollback gates bound to the release-contract runtime."""
        self.assertIn('account-manager', rg.QUALIFIABLE)
        self.assertEqual(rg.POLICY['account-manager']['profiles'], ('engine', 'connector', 'rollback'))
        out = self.box / 'am-out'; out.mkdir(exist_ok=True)
        ok = self._am_gates(self.box / 'am-ok', ('engine', 'connector', 'rollback'))
        want, ev = rg.collect('am', self.local, out, runtime=lambda t: LAB_RUNTIME, vqa=ok, plugin='account-manager')
        self.assertEqual(sorted(ev), ['connector', 'engine', 'rollback'])
        with self.assertRaises(SystemExit) as c:   # a panel-style gate (desktop/mobile/webkit) is not an Account Manager gate
            rg.collect('am', self.local, out, runtime=lambda t: LAB_RUNTIME, vqa=fake_vqa(self.box / 'am-panel', label='am'), plugin='account-manager')
        self.assertIn('G3 ausente', str(c.exception))
        with self.assertRaises(SystemExit) as c:   # missing rollback profile
            rg.collect('am', self.local, out, runtime=lambda t: LAB_RUNTIME, vqa=self._am_gates(self.box / 'am-two', ('engine', 'connector')), plugin='account-manager')
        self.assertIn('G3 ausente', str(c.exception))
        with self.assertRaises(SystemExit) as c:   # all profiles present but bound to another runtime
            rg.collect('am', self.local, out, runtime=lambda t: LAB_RUNTIME, vqa=self._am_gates(self.box / 'am-foreign', ('engine', 'connector', 'rollback'), runtime='ee' * 32), plugin='account-manager')
        self.assertIn('outro runtime', str(c.exception))
        with self.assertRaises(SystemExit) as c:   # failing profile
            rg.collect('am', self.local, out, runtime=lambda t: LAB_RUNTIME, vqa=self._am_gates(self.box / 'am-fail', ('engine', 'connector', 'rollback'), **{'pass': False}), plugin='account-manager')
        self.assertIn('reprovado', str(c.exception))
        rel = self.make_release('core', sign=False)
        m = json.loads((rel / 'manifest.json').read_text())
        with self.assertRaises(SystemExit):        # signing with no Account Manager gate at all
            rg.sign(m, rel, 'account-manager', self.local, 'none', 'production', key=self.key, runtime=lambda t: LAB_RUNTIME, vqa=self.box / 'empty-vqa')
        self.assertFalse((rel / 'evidence' / 'attestation.sig').exists())


class PackageBoundaryTest(unittest.TestCase):
    """review14: o pacote de produção tem lista explícita; testes, docs, fixtures e entradas fora da lista recusam a assinatura (fail-closed)."""
    def test_boundary(self):
        ok = {'src/A.php': 'x', 'assets/a.css': 'x', 'archgti-mundom-core.php': 'x', 'templates/t.php': 'x'}
        rg.package_boundary(ok, 'archgti-mundom-core')
        rg.package_boundary(ok | {'docs/ARCHITECTURE.md': 'x', 'README.md': 'x'}, 'archgti-mundom-core')
        for bad in ['tests/cache-scope.php', 'docs/run.php', 'docs/x.sh', 'src/tests/x.php', 'src/fixtures/a.json', 'src/test-provider.php', '.vscode/s.json', 'extra.php', 'src/a.php.bak', 'src/__pycache__/a.pyc']:
            with self.assertRaises(SystemExit, msg=bad): rg.package_boundary(ok | {bad: 'x'}, 'archgti-mundom-core')
        with self.assertRaises(SystemExit): rg.package_boundary(ok, 'outro-plugin')
        rg.package_boundary({'engine/src/E.php': 'x', 'connector/C.php': 'x', 'custom-account-shortcodes.php': 'x'}, 'account-manager')
        with self.assertRaises(SystemExit): rg.package_boundary({'engine/tests/x.php': 'x'}, 'account-manager')


class ReportValidationTest(unittest.TestCase):
    """MUNDO-190/232 (review14): relatório parcial, sem cobertura, de perfil/rótulo errado ou adulterado nunca vale como evidência. 7 perfis x 6 mutações = 42 recusas."""
    LABEL = 'cand1'; DIGEST = 'a' * 64
    PLANS = [('archgti-panel2', ['desktop', 'mobile', 'webkit']), ('account-manager', ['engine', 'connector', 'rollback']), ('archgti-mundom-core', ['core'])]

    def good(self, plugin, profile):
        g = {'label': self.LABEL if plugin == 'archgti-mundom-core' else f'{self.LABEL}-{profile}', 'pass': True, 'errors': [], 'failures': [], 'routes': 9, 'files': 12,
             'date': '2026-12-01T00:00:00Z', 'reports_sha256': self.DIGEST, 'runtime_sha256': 'b' * 64}
        if plugin == 'account-manager': g |= {'plugin': plugin, 'profile': profile}
        return g

    def test_valid_reports_are_accepted_and_every_mutation_is_rejected(self):
        now = rg.utcnow(); rejected = 0
        for plugin, profiles in self.PLANS:
            for prof in profiles:
                rg.validate_report(self.good(plugin, prof), plugin, self.LABEL, prof, now)
                for delta in [{'routes': 0}, {'partial': True}, {'files': -1}, {'label': 'other'}, {'reports_sha256': ''}, {'jsErrors': ['error']}]:
                    with self.assertRaises(ValueError, msg=(plugin, prof, delta)): rg.validate_report(self.good(plugin, prof) | delta, plugin, self.LABEL, prof, now)
                    rejected += 1
        self.assertEqual(rejected, 42)

    def test_future_date_wrong_profile_and_string_counts_are_rejected(self):
        now = rg.utcnow(); g = self.good('account-manager', 'engine')
        for delta in [{'date': '2999-01-01T00:00:00Z'}, {'profile': 'connector'}, {'plugin': 'archgti-panel2'}, {'routes': '9'}, {'routes': True}, {'pass': 'yes'}, {'httpErrors': [1]}]:
            with self.assertRaises(ValueError, msg=delta): rg.validate_report(g | delta, 'account-manager', self.LABEL, 'engine', now)


if __name__ == '__main__':
    unittest.main()
