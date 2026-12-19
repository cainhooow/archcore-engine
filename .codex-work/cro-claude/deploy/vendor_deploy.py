#!/usr/bin/env python3
"""Canonical third-party plugin deployment executor (MUNDO-46). Runs ON the production host, next to archdeploy, one plugin at a time.

  vendor_deploy.py inventory  <slug> --site S                         read-only baseline inventory (version + file-map digest)
  vendor_deploy.py deploy     <vendor-release-dir> --site S           full guarded install -> inventory -> acceptance, automatic rollback
  vendor_deploy.py rollback   <vendor-release-dir> --site S           manual rollback of a deployed/interrupted release (+ verification)
  vendor_deploy.py recover    <vendor-release-dir> --site S           finish/revert an installation interrupted by a crash or kill -9

A vendor release dir holds: record.json (vendor_release.py, approved), package.zip (exact approved sha256), acceptance.json (functional checks).
Order: lock -> evidence/approval/package checks -> production baseline inventory == lab baseline -> backup (db + files, verified) -> migration
assessment -> atomic swap -> installed inventory == approved package -> acceptance -> done; ANY failure after the swap restores the backup, verifies
the restored inventory + WordPress + acceptance, and records everything in journal.json / execution.json. A failed rollback verification
leaves the deploy OPEN (state file) and exits non-zero: nobody can deploy over an unverified rollback."""
import argparse, calendar, hashlib, json, os, shutil, signal, subprocess, sys, tarfile, tempfile, time, zipfile
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import archdeploy, vendor_release
from archdeploy import Abort, deploy_lock, sha, write_json

MAX_EVIDENCE_AGE_S = 14 * 86400
SITE_STATE = archdeploy.SITE_STATE


def tree_digest(root):
    root = Path(root)
    fm = {str(p.relative_to(root)): sha(p) for p in sorted(root.rglob('*')) if p.is_file()}
    return hashlib.sha256(json.dumps(fm, sort_keys=True).encode()).hexdigest(), fm


def zip_digest(path, slug):
    z = zipfile.ZipFile(path)
    fm = {n.split('/', 1)[1]: hashlib.sha256(z.read(n)).hexdigest() for n in z.namelist() if not n.endswith('/') and '/' in n}
    return hashlib.sha256(json.dumps(fm, sort_keys=True).encode()).hexdigest()


def now(): return time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime())


class VendorDeploy:
    def __init__(self, directory, site):
        self.dir = Path(directory).resolve(); self.site = Path(site).resolve()
        self.record = json.loads((self.dir / 'record.json').read_text())
        self.slug, self.version = self.record['slug'], self.record['version']
        self.zip = self.dir / 'package.zip'
        self.state_file = Path(os.environ.get('ARCHDEPLOY_HOME', str(Path.home()))) / SITE_STATE
        self.journal_path = self.dir / 'journal.json'
        self.root = self.site / 'wp-content' / 'plugins' / self.slug
        self.exec_log = {'slug': self.slug, 'version': self.version, 'started': now(), 'steps': []}
        # archdeploy.Release provides wp()/db()/backup() with the exact same verified mechanics as signed releases.
        manifest = {'release': f'vendor-{self.slug}-{self.version}', 'plugins': {self.slug: {'files': {}, 'baseline': {}}}, 'adapters': self.record.get('adapters', {}), 'required_tables': self.record.get('required_tables', [])}
        self.mdir = self.dir / 'release'; self.mdir.mkdir(exist_ok=True)
        (self.mdir / 'manifest.json').write_text(json.dumps(manifest))
        self.base = archdeploy.Release(self.mdir, self.site)
        self.base.state_file = self.state_file
        self.base.backup_dir = self.dir / 'backup'

    # ---- records ------------------------------------------------------------
    def journal(self, state, **extra):
        data = json.loads(self.journal_path.read_text()) if self.journal_path.exists() else {'release': self.base.id, 'history': []}
        data.update(extra); data['state'] = state; data['history'].append({'state': state, 'at': now()}); write_json(self.journal_path, data)
    def state(self): return json.loads(self.journal_path.read_text())['state'] if self.journal_path.exists() else 'new'
    def step(self, name, **info): self.exec_log['steps'].append({'step': name, 'at': now(), **info}); write_json(self.dir / 'execution.json', self.exec_log)

    # ---- inventory ----------------------------------------------------------
    def installed(self):
        """(version, digest, filemap) of what is on disk now; version from `wp plugin get` (what WordPress believes)."""
        if not self.root.is_dir(): return None, None, {}
        ver = self.base.wp('plugin', 'get', self.slug, '--field=version', what='versao instalada').decode().strip()
        d, fm = tree_digest(self.root); return ver, d, fm

    def checks_before(self):
        p = vendor_release.problems(self.record, 'deploy')
        if p: raise Abort('evidencia recusada: ' + '; '.join(p))
        age = time.time() - calendar.timegm(time.strptime(self.record['collected_at'], '%Y-%m-%dT%H:%M:%SZ'))
        if age > MAX_EVIDENCE_AGE_S: raise Abort(f'evidencia de compatibilidade vencida ({int(age / 86400)} dias > {MAX_EVIDENCE_AGE_S // 86400})')
        prov = self.record['provenance']; ap = self.record['approval']
        if not self.zip.is_file(): raise Abort('package.zip ausente')
        if sha(self.zip) != ap['zip_sha256'] or sha(self.zip) != prov['zip_sha256']: raise Abort('pacote nao e o aprovado (sha256 diferente)')
        try: header, comps, fmd, nfiles = vendor_release.inspect_zip(self.zip, self.slug)
        except (zipfile.BadZipFile, KeyError, SystemExit) as e: raise Abort(f'pacote invalido: {e}')
        if header.get('version') != self.version or fmd != prov['filemap_sha256']: raise Abort('conteudo do pacote difere do registro aprovado')
        bad = [n for n in zipfile.ZipFile(self.zip).namelist() if n.startswith('/') or '..' in Path(n).parts]
        if bad: raise Abort('pacote com caminho inseguro: ' + bad[0])
        if self.state_file.exists(): raise Abort('ha um deploy aberto neste site (estado pendente); resolva com recover/rollback')
        if self.state() not in ('new', 'aborted'): raise Abort(f'release no estado "{self.state()}"; gere outra')

    def baseline(self):
        ver, digest, fm = self.installed(); c = self.record['compat']
        want_ver = c['from'][len(self.slug) + 1:] if c['from'].startswith(self.slug + '.') else c['from']
        if ver is None: raise Abort('plugin nao instalado em producao: este executor so atualiza')
        if ver != want_ver: raise Abort(f'baseline de producao {ver} difere do testado no laboratorio ({want_ver})')
        expect = c.get('from_filemap_sha256')
        if not expect: raise Abort('registro sem impressao digital do baseline testado (from_filemap_sha256)')
        if digest != expect:
            raise Abort('inventario de producao difere do pacote oficial da versao ' + ver + ' (arquivos alterados/ausentes): ' + ', '.join(self.diff_official(fm)[:6]))
        self.was_active = self.is_active()
        self.step('baseline', version=ver, digest=digest, active=self.was_active); return ver, digest, fm

    def is_active(self):
        r = subprocess.run((self.base.adapter('wp') or ['wp', '--path=' + str(self.site)]) + ['plugin', 'is-active', self.slug], capture_output=True); return r.returncode == 0

    def check_active(self, where):
        if self.is_active() != self.was_active: raise Abort(f'estado de ativacao mudou ({where}): era {"ativo" if self.was_active else "inativo"}')

    def diff_official(self, fm):
        off = self.record['compat'].get('from_filemap') or {}
        return sorted(set(off) ^ set(fm) | {k for k in off if k in fm and off[k] != fm[k]})

    # ---- install / restore --------------------------------------------------
    def side(self, kind): return self.root.parent / f'.vendordeploy-{kind}-{self.slug}'   # dot-prefixed: WordPress ignores it

    def exchange(self, incoming):
        """Put `incoming` in place of the live plugin dir in ONE step (renameat2 RENAME_EXCHANGE, same primitive as signed releases): the site never
        runs without the plugin. Fallback (no kernel support): two renames, healed by recover() if killed in between."""
        old = self.side('old')
        if self.root.is_dir() and archdeploy.Release.atomic_swap(incoming, self.root):
            shutil.rmtree(incoming, ignore_errors=True); return   # `incoming` now holds the previous version
        shutil.rmtree(old, ignore_errors=True)
        if self.root.is_dir(): os.rename(self.root, old)
        self.fault('between-renames'); os.rename(incoming, self.root); shutil.rmtree(old, ignore_errors=True)

    def heal(self):
        old = self.side('old')
        if not self.root.is_dir() and old.is_dir(): os.rename(old, self.root)
        for kind in ('new', 'old'): shutil.rmtree(self.side(kind), ignore_errors=True)

    def install(self):
        stage = self.side('new'); shutil.rmtree(stage, ignore_errors=True)
        with tempfile.TemporaryDirectory(dir=self.root.parent) as tmp:
            zipfile.ZipFile(self.zip).extractall(tmp); src = Path(tmp) / self.slug
            if not src.is_dir(): raise Abort('pacote sem a pasta do plugin')
            os.rename(src, stage)
        self.journal('installing', stage=str(stage)); self.fault('before-exchange')
        self.exchange(stage); self.fault('after-exchange')
        self.journal('installed-unverified')

    def fault(self, point):
        if os.environ.get('ARCHDEPLOY_LAB') == '1' and os.environ.get('VENDOR_DEPLOY_FAULT') == point: os.kill(os.getpid(), signal.SIGKILL)

    def restore(self):
        info = json.loads((self.dir / 'backup' / 'integrity.json').read_text()); b = info['files'][self.slug]
        tarpath = self.dir / 'backup' / b['file']
        if sha(tarpath) != b['sha256']: raise Abort('backup do plugin corrompido; restauracao manual necessaria')
        self.heal(); stage = self.side('new')
        with tempfile.TemporaryDirectory(dir=self.root.parent) as tmp:
            with tarfile.open(tarpath, 'r:gz') as tar: tar.extractall(tmp, filter='data')
            os.rename(Path(tmp) / self.slug, stage)
        if self.root.is_dir(): self.exchange(stage)
        else: os.rename(stage, self.root)
        # Scope: rollback restores the PLUGIN FILES (what the lab qualified). The DB dump is disaster recovery, never auto-restored (it would lose orders).

    def verify_installed(self):
        ver, digest, fm = self.installed()
        if ver != self.version: raise Abort(f'versao instalada {ver} difere da aprovada {self.version}')
        if digest != tree_digest_from_zip(self.zip, self.slug): raise Abort('arquivos instalados diferem do pacote aprovado')
        self.step('installed-inventory', version=ver, digest=digest); self.check_active('apos instalar')
        ok = subprocess.run((self.base.adapter('wp') or ['wp', '--path=' + str(self.site)]) + ['plugin', 'verify-checksums', self.slug], capture_output=True).returncode == 0 if os.environ.get('ARCHDEPLOY_LAB') != '1' else True
        if not ok: raise Abort('wp plugin verify-checksums reprovou o plugin instalado')

    def migration_assessment(self):
        c = self.record['compat']; self.step('migration-assessment', tables_added=c.get('tables_added'), left_after_rollback=c.get('tables_left_after_rollback'), decisions=self.record.get('migration_decisions'))

    # ---- acceptance ---------------------------------------------------------
    def acceptance(self, tag):
        plan = json.loads((self.dir / 'acceptance.json').read_text())['checks']; results = {}
        if not any('wp_eval' in c for c in plan): raise Abort('aceite sem verificacao executada pelo PHP (wp_eval): paginas em cache podem passar com HTML antigo')
        self.base.wp('eval', 'echo 1;', what='WordPress responde')
        for c in plan:
            results[c['name']] = self.check(c)
        self.step('acceptance-' + tag, results=results)
        failed = [k for k, v in results.items() if not v]
        if failed: raise Abort('aceite funcional reprovado: ' + ', '.join(failed))
        return results

    def check(self, c):
        if 'wp_eval' in c:
            try: return self.base.wp('eval', c['wp_eval'], what='aceite ' + c['name']).decode().strip().splitlines()[-1:] == [str(c.get('expect', '1'))]
            except Abort: return False
        fetch = self.fetcher
        r = fetch(c['url'])
        if r is None or r['status'] not in c.get('status', [200]): return False
        body = r.get('body', '')
        return all(s in body for s in c.get('contains', [])) and not any(s in body for s in c.get('absent', ['Fatal error', 'critical error']))

    def fetcher(self, url):
        try:
            out = subprocess.run(['curl', '-sS', '--max-time', '25', '-A', 'vendor-deploy-acceptance', '-w', '\n%{http_code}', url], capture_output=True, timeout=40).stdout.decode(errors='replace')
        except Exception: return None
        body, _, code = out.rpartition('\n'); return {'status': int(code) if code.strip().isdigit() else 0, 'body': body}

    # ---- commands -----------------------------------------------------------
    def deploy(self):
        self.checks_before(); self.step('evidence-checked', record_sha256=sha(self.dir / 'record.json'), package_sha256=sha(self.zip))
        self.baseline(); self.migration_assessment()
        self.acceptance('baseline')   # production must be healthy BEFORE touching it: otherwise a rollback proves nothing
        self.base.backup_dir = self.dir / 'backup'
        if self.base.backup_dir.exists(): raise Abort('ja existe backup nesta release; gere uma release nova')
        self.base.backup_dir.mkdir(mode=0o700)
        info = {'database': self.base.backup_database(), 'files': self.base.backup_files()}
        write_json(self.base.backup_dir / 'integrity.json', info); self.step('backup-verified', database=info['database'], tables=info['database']['tables'])
        self.state_file.write_text(str(self.dir) + '\n'); self.journal('applying', backup={'database': info['database']})
        try:
            self.install(); self.verify_installed(); self.journal('accepting'); self.acceptance('installed')
        except BaseException as error:
            self.rollback_after(error)   # always raises
        self.state_file.unlink(missing_ok=True); self.journal('deployed'); self.record_done()

    def rollback_after(self, error):
        self.journal('rolling-back', error=str(error)[:400])
        try: self.restore_and_verify()
        except BaseException as bad:
            self.journal('rollback-failed', error=str(error)[:300], rollback_error=str(bad)[:300])
            raise Abort(f'deploy falhou ({error}) e o ROLLBACK NAO FOI VERIFICADO ({bad}); deploy mantido aberto: intervencao manual')
        self.state_file.unlink(missing_ok=True); self.journal('rolled-back')
        raise Abort(f'deploy revertido e verificado: {error}')

    def restore_and_verify(self):
        self.restore()
        if not hasattr(self, 'was_active'): self.was_active = self.was_active_from_log()
        ver, digest, _ = self.installed(); c = self.record['compat']
        if digest != c.get('from_filemap_sha256'): raise Abort('inventario restaurado difere do baseline')
        self.step('rollback-inventory', version=ver, digest=digest); self.check_active('apos rollback')
        self.acceptance('rollback')

    def rollback(self):
        if self.state() in ('new', 'aborted', 'rolled-back'): raise Abort(f'nada a reverter (estado "{self.state()}")')
        self.journal('rolling-back', manual=True)
        try: self.restore_and_verify()
        except BaseException as bad:
            self.journal('rollback-failed', rollback_error=str(bad)[:300]); raise Abort(f'rollback nao verificado: {bad}')
        self.state_file.unlink(missing_ok=True); self.journal('rolled-back')

    def recover(self):
        """After a crash/kill: state installing/installed-unverified/accepting/applying/rolling-back => revert (the safe direction) and verify."""
        st = self.state()
        if st in ('new', 'aborted', 'rolled-back', 'deployed'): raise Abort(f'nada a recuperar (estado "{st}")')
        if not (self.dir / 'backup' / 'integrity.json').is_file():
            self.state_file.unlink(missing_ok=True); self.journal('aborted'); return   # crashed before any change
        self.journal('recovering', from_state=st)
        try: self.restore_and_verify()
        except BaseException as bad:
            self.journal('rollback-failed', rollback_error=str(bad)[:300]); raise Abort(f'recuperacao nao verificada: {bad}')
        self.state_file.unlink(missing_ok=True); self.journal('rolled-back')

    def was_active_from_log(self):
        for st in self.exec_log_saved().get('steps', []):
            if st['step'] == 'baseline': return st.get('active', True)
        return True

    def exec_log_saved(self):
        f = self.dir / 'execution.json'; return json.loads(f.read_text()) if f.is_file() else {}

    def record_done(self):
        self.exec_log.update({'finished': now(), 'result': 'deployed'}); write_json(self.dir / 'execution.json', self.exec_log)
        self.record['deploy'] = {'inventory_after': True, 'version_live': self.version, 'at': now(), 'execution_sha256': sha(self.dir / 'execution.json')}
        acc = [s for s in self.exec_log['steps'] if s['step'] == 'acceptance-installed'][-1]['results']
        self.record['acceptance'] = {'checks': acc, 'at': now()}; write_json(self.dir / 'record.json', self.record)


def tree_digest_from_zip(zip_path, slug): return zip_digest(zip_path, slug)


def main(argv=None):
    ap = argparse.ArgumentParser(); ap.add_argument('command', choices=['inventory', 'deploy', 'rollback', 'recover']); ap.add_argument('target'); ap.add_argument('--site', required=True)
    a = ap.parse_args(argv)
    def interrupted(n, f): raise KeyboardInterrupt(f'sinal {n}')
    for s in (signal.SIGTERM, signal.SIGHUP, signal.SIGINT): signal.signal(s, interrupted)
    try:
        if a.command == 'inventory':
            root = Path(a.site) / 'wp-content/plugins' / a.target; d, fm = tree_digest(root); print(json.dumps({'slug': a.target, 'digest': d, 'files': len(fm)})); return 0
        v = VendorDeploy(a.target, a.site)
        with deploy_lock():
            getattr(v, a.command)()
        print(json.dumps({'result': 'PASS', 'command': a.command, 'release': v.base.id, 'state': v.state()})); return 0
    except (Abort, KeyError, ValueError, OSError, KeyboardInterrupt) as e:
        print(json.dumps({'result': 'ABORT', 'command': a.command, 'error': str(e) or type(e).__name__}, ensure_ascii=False)); return 1


if __name__ == '__main__':
    sys.exit(main())
