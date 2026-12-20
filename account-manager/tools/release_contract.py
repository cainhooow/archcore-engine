#!/usr/bin/env python3
"""Contrato de release canônico do Account Manager (MUNDO-30/227-230).

    release_contract.py build <saida-nova> [--tree <plugin>]   monta pacote executável + contract.json + zip determinístico
    release_contract.py verify <saida>                         reconfere pacote contra o contrato (impressão digital, exclusões, classmap)

O pacote contém SOMENTE tempo de execução: lista de inclusão fechada, vendor reconstruído do composer.lock com
--no-dev --classmap-authoritative. Testes, IdP falso, evidências, rascunhos legais, ferramentas e arquivos de
desenvolvimento nunca entram. A impressão digital cobre a ÁRVORE INTEIRA (caminho + sha256 de cada arquivo).
"""
import argparse, hashlib, json, os, pathlib, re, shutil, subprocess, sys, zipfile

INCLUDE = ['custom-account-shortcodes.php', 'includes', 'ui', 'assets', 'connector', 'engine/src', 'engine/composer.json', 'engine/composer.lock']
FORBIDDEN_PARTS = {'tests', 'test', 'Tests', 'evidence', 'legal', 'tools', '.vscode', '.git', 'docs', 'examples'}
FORBIDDEN_NAMES = re.compile(r'(fake-idp|lab-ops|lab-visual|lab-google|lab-checkout|lab-passkey|panel-admin|run-lab|\.md$|\.log$|\.orig$|\.bak$|\.zip$|\.map$|\.env|phpunit|phpstan\.neon|\.py$|\.cjs$)', re.I)
VENDOR_DROP = {'tests', 'Tests', 'test', 'doc', 'docs', 'examples', '.github'}
KEY_CONTRACT = {
    'constant': 'MM_IDENTITY_KEY', 'location': 'wp-config.php or server environment, never in database, repository or package',
    'off_mode_without_key': 'allowed; no engine code loads and nothing changes',
    'google_secret_without_key': 'refused: the secret is sealed only with this key (32+ characters) and nothing is written without it',
    'persistence': 'generate once (32+ random bytes), store in the operator secret manager and in an offline backup SEPARATE from the database backup',
    'loss': 'sealed Google client secret becomes unrecoverable: re-enter the Google secret; secrets saved before 2.5.2 must also be re-entered once; TOTP seeds sealed with the engine secret depend on the DB secret (mm_identity_secret) which must be backed up WITH the database',
    'rotation': 'not supported in place; changing the value invalidates the sealed Google secret (re-enter it)',
}

def sha(p): return hashlib.sha256(p.read_bytes()).hexdigest()
def canon(o): return json.dumps(o, sort_keys=True, separators=(',', ':'), ensure_ascii=False).encode()
def tree_map(root):
    return {str(p.relative_to(root)): sha(p) for p in sorted(root.rglob('*')) if p.is_file() and p.name not in ('contract.json',)}
def fingerprint(m): return hashlib.sha256(canon(sorted(m.items()))).hexdigest()
def run(cmd, cwd=None, env=None): return subprocess.run(cmd, cwd=cwd, check=True, capture_output=True, text=True, env=env)

def violations(files):
    bad = []
    for f in files:
        parts = pathlib.PurePosixPath(f).parts
        top_is_vendor = parts[:2] == ('engine', 'vendor')
        if FORBIDDEN_NAMES.search(parts[-1]) and not (top_is_vendor and parts[-1].endswith(('.md',))) : bad.append(f); continue
        if not top_is_vendor and FORBIDDEN_PARTS & set(parts): bad.append(f); continue
        if top_is_vendor and ({'tests', 'Tests', 'test', 'docs', 'examples', '.github'} & set(parts)): bad.append(f)
    return bad

def classmap_missing(root):
    cm = root / 'engine/vendor/composer/autoload_classmap.php'
    txt = cm.read_text()
    miss = []
    for p in sorted((root / 'engine/src').rglob('*.php')):
        if '/engine/src/' not in txt.replace("$baseDir . '", '/engine/').replace('\\', '/') and False: pass
        if "'/" + str(p.relative_to(root / 'engine')) not in txt: miss.append(str(p.relative_to(root)))
    return miss

def build(out, tree):
    out = pathlib.Path(out); tree = pathlib.Path(tree).resolve()
    if out.exists(): sys.exit('saida ja existe: pacote imutavel')
    pkg = out / 'account-manager'; pkg.mkdir(parents=True)
    for item in INCLUDE:
        src = tree / item
        if src.is_file(): (pkg / item).parent.mkdir(parents=True, exist_ok=True); shutil.copy2(src, pkg / item)
        else:
            for p in src.rglob('*'):
                if p.is_file():
                    rel = p.relative_to(tree)
                    if FORBIDDEN_PARTS & set(rel.parts[1:]) or FORBIDDEN_NAMES.search(p.name): continue
                    (pkg / rel).parent.mkdir(parents=True, exist_ok=True); shutil.copy2(p, pkg / rel)
    eng = pkg / 'engine'
    run(['composer', 'install', '--no-dev', '--classmap-authoritative', '--no-interaction', '--no-scripts', '--no-progress'], cwd=eng, env={**os.environ, 'COMPOSER_ROOT_VERSION': '1.0.0'})
    for d in list((eng / 'vendor').rglob('*')):
        if d.is_dir() and d.name in VENDOR_DROP and d.exists(): shutil.rmtree(d, ignore_errors=True)
    shutil.rmtree(eng / 'vendor/bin', ignore_errors=True)
    for p in (eng / 'vendor').rglob('*'):
        if p.is_file() and (p.suffix in ('.md', '.zip') or p.name.startswith(('.git', 'phpunit', 'CHANGELOG', 'UPGRADE')) or p.name in ('composer.lock',)): p.unlink()
    for p in sorted(pkg.rglob('*'), reverse=True):
        os.utime(p, (1700000000, 1700000000))
    header = (pkg / 'custom-account-shortcodes.php').read_text()
    version = re.search(r'Version:\s*(\S+)', header).group(1); rphp = re.search(r'Requires PHP:\s*(\S+)', header).group(1)
    lock = json.loads((eng / 'composer.lock').read_text())
    files = tree_map(pkg)
    audit = subprocess.run(['composer', 'audit', '--locked', '--no-interaction', '--format=json'], cwd=eng, capture_output=True, text=True, env={**os.environ, 'COMPOSER_ROOT_VERSION': '1.0.0'})
    adv = json.loads(audit.stdout or '{}').get('advisories', {})
    contract = {
        'contract': 'account-manager-release/1', 'plugin': 'account-manager', 'version': version, 'requires_php': rphp,
        'defaults': {'mm_identity_mode': 'off', 'google': 'disabled', 'credential_migration': False, 'cutover': False},
        'runtime_dependencies': sorted(f"{p['name']}@{p['version']}" for p in lock['packages']), 'dev_dependencies': sorted(p['name'] for p in lock.get('packages-dev', [])),
        'composer_lock_sha256': sha(eng / 'composer.lock'), 'advisories': adv, 'file_count': len(files),
        'tree_fingerprint': fingerprint(files), 'excluded_by_contract': sorted(FORBIDDEN_PARTS) + ['fake identity providers', 'evidence', 'legal drafts', 'development files'],
        'MM_IDENTITY_KEY': KEY_CONTRACT,
    }
    (out / 'contract.json').write_text(json.dumps(contract, indent=1, ensure_ascii=False))
    z = out / f'account-manager-{version}.zip'
    with zipfile.ZipFile(z, 'w', zipfile.ZIP_DEFLATED) as zf:
        for f in sorted(files):
            zi = zipfile.ZipInfo('account-manager/' + f, (2023, 11, 14, 22, 13, 20)); zi.external_attr = 0o644 << 16; zi.compress_type = zipfile.ZIP_DEFLATED
            zf.writestr(zi, (pkg / f).read_bytes())
    (out / (z.name + '.sha256')).write_text(sha(z) + '  ' + z.name + '\n')
    print(json.dumps({'version': version, 'files': len(files), 'fingerprint': contract['tree_fingerprint'], 'zip': str(z), 'advisories': len(adv)}))
    verify(out)

def verify(out):
    out = pathlib.Path(out); c = json.loads((out / 'contract.json').read_text()); pkg = out / 'account-manager'
    files = tree_map(pkg); errs = []
    if fingerprint(files) != c['tree_fingerprint']: errs.append('impressao digital da arvore difere do contrato')
    errs += ['proibido no pacote: ' + f for f in violations(files)]
    errs += ['classe fora do classmap: ' + m for m in classmap_missing(pkg)]
    if c['dev_dependencies']: errs.append('dependencias de desenvolvimento no lock')
    if c['advisories']: errs.append('avisos de seguranca abertos')
    z = next(out.glob('*.zip')); names = zipfile.ZipFile(z).namelist()
    zfiles = {n[len('account-manager/'):] for n in names if not n.endswith('/')}
    if zfiles != set(files): errs.append('zip difere da arvore')
    if (out / (z.name + '.sha256')).read_text().split()[0] != sha(z): errs.append('sha256 do zip')
    # negative control: o detector precisa reprovar arquivos de desenvolvimento
    ctl = violations(['connector/tests/fake-idp.php', 'legal/termos-de-uso.md', 'engine/tests/run.php', 'connector/tests/evidence/a.png', 'tools/x.sh'])
    if len(ctl) != 5: errs.append('controle negativo do detector falhou')
    print(json.dumps({'verify': 'FAIL' if errs else 'PASS', 'errors': errs}, indent=1)); sys.exit(1 if errs else 0)

if __name__ == '__main__':
    ap = argparse.ArgumentParser(); sp = ap.add_subparsers(dest='cmd', required=True)
    b = sp.add_parser('build'); b.add_argument('out'); b.add_argument('--tree', default=str(pathlib.Path(__file__).resolve().parents[1]))
    v = sp.add_parser('verify'); v.add_argument('out'); a = ap.parse_args()
    build(a.out, a.tree) if a.cmd == 'build' else verify(a.out)
