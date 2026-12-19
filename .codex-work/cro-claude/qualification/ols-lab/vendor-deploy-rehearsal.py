#!/usr/bin/env python3
"""Rehearses cro-claude/deploy/vendor_deploy.py against the prod85 lab (PHP 8.5.14 + WP 7.2) with a REAL vendor upgrade (default Hostinger 3.0.84 -> 3.0.87).
Honest scope: the executor's FILE operations (swap, backup, restore, inventory) run on a host mirror of the plugin folder; the lab wrapper pushes that mirror
into the container before every wp-cli call, so PHP loading, activation state, DB and HTTP acceptance are real. Lab only (ARCHDEPLOY_LAB=1); the approval
inside the temporary records is a lab fixture, never a production approval. Scenarios: happy path, kill after swap + recover, failed acceptance -> rollback,
inventory mismatch refused. Output: JSON report (path in argv[1])."""
import json, os, re, shutil, subprocess, sys, tempfile
from pathlib import Path

LAB = os.environ.get('LAB_NAME', 'mm-p85'); SLUG = os.environ.get('SLUG', 'hostinger'); FROM = os.environ.get('FROM', '3.0.84'); TO = os.environ.get('TO', '3.0.87')
ZIPS = Path(os.environ['ZIPS']); PROV = Path(os.environ['PROV']); LABREPORT = os.environ['LABREPORT']; ADV = os.environ.get('ADV', '')
D = Path(__file__).resolve().parents[2] / 'deploy'; PORT = dict(l.strip().split('=', 1) for l in open(f'/tmp/{LAB}.env') if '=' in l)['PORT']
T = Path(tempfile.mkdtemp(prefix='vdr-')); SITE = T / 'site'; HOME = T / 'home'; HOME.mkdir()
W = f'{LAB}-web'; PLUG = '/var/www/html/wp-content/plugins'


def sh(*a, **k): return subprocess.run(a, capture_output=True, text=True, **k)
def wpc(*a): return sh('docker', 'exec', '-u', 'www-data', W, 'php', '/tmp/wp-cli.phar', '--path=/var/www/html', *a)
def version_in_lab():
    r = wpc('plugin', 'get', SLUG, '--field=version'); return r.stdout.strip().splitlines()[-1] if r.returncode == 0 and r.stdout.strip() else None
def active(): return wpc('plugin', 'is-active', SLUG).returncode == 0

wrapper = T / 'lab-wp.sh'; wrapper.write_text(f'''#!/bin/bash
# push the host mirror into the container (as root), fix ownership, then run wp-cli as www-data
SRC="{SITE}/wp-content/plugins/{SLUG}"
if [ -d "$SRC" ]; then
  docker exec {W} rm -rf {PLUG}/.push-{SLUG}
  docker cp "$SRC" {W}:{PLUG}/.push-{SLUG} >/dev/null
  docker exec {W} sh -c "rm -rf {PLUG}/{SLUG} && mv {PLUG}/.push-{SLUG} {PLUG}/{SLUG} && chown -R www-data:www-data {PLUG}/{SLUG}"
else
  docker exec {W} rm -rf {PLUG}/{SLUG}
fi
exec docker exec -u www-data {W} php /tmp/wp-cli.phar --path=/var/www/html "$@"
''')
dbw = T / 'lab-db.sh'; dbw.write_text(f'#!/bin/bash\nexec docker exec -i {LAB}-db "$@"\n'); [os.chmod(p, 0o755) for p in (wrapper, dbw)]


def reset_lab():
    shutil.rmtree(SITE, ignore_errors=True); (SITE / 'wp-content/plugins').mkdir(parents=True)
    sh('docker', 'exec', f'{LAB}-db', 'sh', '-c', 'mariadb -uroot -plab -e "DROP DATABASE wp; CREATE DATABASE wp" && mariadb -uroot -plab wp < /tmp/base.sql')
    sh('docker', 'exec', W, 'rm', '-rf', f'{PLUG}/{SLUG}')
    z = f'/tmp/{SLUG}-base.zip'; sh('docker', 'cp', str(ZIPS / f'{SLUG}.{FROM}.zip'), f'{W}:{z}'); sh('docker', 'exec', W, 'chmod', '644', z)
    r = wpc('plugin', 'install', z, '--force'); assert r.returncode == 0, r.stdout + r.stderr
    wpc('plugin', 'activate', SLUG)
    shutil.rmtree(SITE, ignore_errors=True); (SITE / 'wp-content').mkdir(parents=True)
    r = sh('docker', 'cp', f'{W}:{PLUG}/{SLUG}', str(SITE / 'wp-content/plugins' / SLUG)) if (SITE / 'wp-content/plugins').mkdir(exist_ok=True) is None else None
    assert r.returncode == 0, r.stderr
    assert version_in_lab() == FROM and active(), (version_in_lab(), active())


def make_release(name, acceptance):
    rel = T / name; rel.mkdir(); tmpd = T / (name + '-collect'); rec = rel / 'record.json'
    cmd = [sys.executable, str(D / 'vendor_release.py'), 'collect', SLUG, TO, '--zip', str(ZIPS / f'{SLUG}.{TO}.zip'), '--lab-report', LABREPORT, '--official', str(PROV / f'{SLUG}.{TO}.zip'),
           '--baseline-zip', str(ZIPS / f'{SLUG}.{FROM}.zip'), '--out', str(tmpd)] + (['--advisories', ADV] if ADV else [])
    r = sh(*cmd); assert r.returncode == 0, r.stdout + r.stderr
    d = json.loads((tmpd / f'{SLUG}-{TO}.json').read_text()); d['adapters'] = {'wp': [str(wrapper)], 'db_dump': [str(dbw), 'mariadb-dump', '-uroot', '-plab'], 'db_client': [str(dbw), 'mariadb', '-uroot', '-plab'], 'db_name': 'wp'}
    d['approval'] = {'by': 'LAB-FIXTURE (not an operator approval)', 'at': '2026-12-19T00:00:00Z', 'zip_sha256': d['provenance']['zip_sha256'], 'acknowledges_unresolved': True}
    rec.write_text(json.dumps(d)); shutil.copy(ZIPS / f'{SLUG}.{TO}.zip', rel / 'package.zip')
    (rel / 'acceptance.json').write_text(json.dumps({'checks': acceptance}))
    return rel


GOOD = lambda: [{'name': 'home-200', 'url': f'http://127.0.0.1:{PORT}/', 'contains': ['<html']}, {'name': 'php-plugin-active', 'wp_eval': f'$a=get_option("active_plugins");$n=0;foreach($a as $p){{if(strpos($p,"{SLUG}/")===0)$n++;}}echo $n>0?1:0;'},
                {'name': 'php-no-fatal', 'wp_eval': 'echo class_exists("WooCommerce")?1:0;'}]
BAD = lambda: GOOD() + [{'name': 'still-on-baseline-version', 'expect': FROM, 'wp_eval': f'require_once ABSPATH."wp-admin/includes/plugin.php";foreach(get_plugins() as $k=>$v){{if(strpos($k,"{SLUG}/")===0)echo $v["Version"];}}'}]  # passes on the baseline, fails after the upgrade


def run(rel, cmd='deploy', **env):
    e = {**os.environ, 'ARCHDEPLOY_LAB': '1', 'ARCHDEPLOY_HOME': str(HOME), **env}
    r = subprocess.run([sys.executable, str(D / 'vendor_deploy.py'), cmd, str(rel), '--site', str(SITE)], capture_output=True, text=True, env=e)
    out = (r.stdout.strip().splitlines() or [''])[-1]; return r.returncode, out


def steps(rel):
    f = rel / 'execution.json'; return [s['step'] for s in json.loads(f.read_text())['steps']] if f.exists() else []


report = {'lab': LAB, 'slug': SLUG, 'from': FROM, 'to': TO, 'scope': 'file ops on host mirror; PHP/DB/HTTP real in the lab container', 'scenarios': {}}
try:
    reset_lab(); rel = make_release('a', GOOD()); rc, out = run(rel)
    report['scenarios']['happy'] = {'rc': rc, 'out': out[:200], 'lab_version': version_in_lab(), 'active': active(), 'steps': steps(rel), 'ok': rc == 0 and version_in_lab() == TO and active()}
    reset_lab(); shutil.rmtree(HOME); HOME.mkdir(); rel = make_release('b', GOOD()); rc, out = run(rel, VENDOR_DEPLOY_FAULT='after-exchange')
    blocked = run(rel)[1]; rc2, out2 = run(rel, 'recover')
    report['scenarios']['killed-after-swap'] = {'kill_rc': rc, 'second_deploy_blocked': 'deploy aberto' in blocked, 'recover_rc': rc2, 'lab_version': version_in_lab(), 'active': active(), 'steps': steps(rel), 'ok': rc == -9 and 'deploy aberto' in blocked and rc2 == 0 and version_in_lab() == FROM and active()}
    reset_lab(); shutil.rmtree(HOME); HOME.mkdir(); rel = make_release('c', BAD()); rc, out = run(rel)
    report['scenarios']['failed-acceptance'] = {'rc': rc, 'out': out[:300], 'lab_version': version_in_lab(), 'active': active(), 'steps': steps(rel), 'ok': rc == 1 and 'revertido e verificado' in out and version_in_lab() == FROM and active()}
    reset_lab(); shutil.rmtree(HOME); HOME.mkdir(); (SITE / 'wp-content/plugins' / SLUG / 'drift.php').write_text('<?php // changed in production\n'); rel = make_release('d', GOOD()); rc, out = run(rel)
    report['scenarios']['inventory-mismatch'] = {'rc': rc, 'out': out[:300], 'ok': rc == 1 and 'drift.php' in out}
finally:
    report['all_ok'] = bool(report['scenarios']) and len(report['scenarios']) == 4 and all(s['ok'] for s in report['scenarios'].values())
    Path(sys.argv[1]).write_text(json.dumps(report, indent=1, ensure_ascii=False)); print(json.dumps({k: (v['ok'] if isinstance(v, dict) else v) for k, v in {**report['scenarios'], 'all_ok': report['all_ok']}.items()}))
    shutil.rmtree(T, ignore_errors=True)
