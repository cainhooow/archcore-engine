#!/usr/bin/env python3
"""Qualificação do Account Manager (MUNDO-227..230): gera os gate.json dos perfis engine/connector/rollback em cro-claude/plugin-gates.

    account_manager_gate.py <rótulo> --contract <saida de release_contract.py build> --prod-base <cópia da produção do account-manager>

Todos os perfis são ligados ao hash de runtime da ÁRVORE DO CONTRATO DE RELEASE (a que será publicada), não da árvore de desenvolvimento.
Sem bypass: cada perfil só passa se todas as etapas passarem. O modo continua off e o Google desligado em qualquer cenário.
"""
import argparse, re, hashlib, json, os, pathlib, subprocess, sys, tempfile
sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent)); import release_gate as rg

ROOT = pathlib.Path(__file__).resolve().parents[3]; AM = ROOT / 'account-manager'; FROZEN = os.environ.get('AM_GATE_FROZEN', '')
RUNTIME_DIRS = ('assets', 'connector', 'engine', 'includes', 'ui')


def run(cmd, env=None, timeout=1800, cwd=None):
    r = subprocess.run(cmd, capture_output=True, text=True, timeout=timeout, env={**os.environ, **(env or {})}, cwd=cwd)
    return r.returncode, r.stdout + r.stderr


def dev_equals_contract(tree):
    """O que foi testado (árvore de desenvolvimento) é byte a byte o que será publicado, nas partes de execução."""
    errs = []
    for d in ('assets', 'connector', 'includes', 'ui', 'engine/src'):
        rc, out = run(['diff', '-rq', '-x', 'tests', str(AM / d), str(tree / d)])
        if rc != 0: errs.append(f'{d}: desenvolvimento difere do pacote: {out.strip()[:200]}')
    for f in ('custom-account-shortcodes.php', 'engine/composer.lock'):
        if (AM / f).read_bytes() != (tree / f).read_bytes(): errs.append(f'{f}: difere do pacote')
    return errs


def engine_profile(contract, tree, log):
    errs = []
    rc, out = run(['python3', str(AM / 'tools/release_contract.py'), 'verify', str(contract)]); log.append('--- release_contract verify\n' + out[-1500:])
    if rc != 0 or '"verify": "PASS"' not in out: errs.append('contrato de release reprovado')
    e = dev_equals_contract(tree); log.append('--- dev == pacote: ' + ('ok' if not e else '; '.join(e))); errs += e
    # código do pacote + testes do desenvolvimento, em cópia descartável (o pacote não leva testes)
    with tempfile.TemporaryDirectory(prefix='am-claims-') as t:
        t = pathlib.Path(t); t.chmod(0o755); subprocess.run(['cp', '-r', str(tree / 'engine'), str(t / 'engine')], check=True)
        subprocess.run(['cp', '-r', str(AM / 'engine/tests'), str(t / 'engine/tests')], check=True); (t / 'connector').mkdir(); subprocess.run(['cp', '-r', str(AM / 'connector/tests'), str(t / 'connector/tests')], check=True)
        rc, out = run(['docker', 'run', '--rm', '-v', f'{t}:/am:ro', 'php:8.3-cli', 'php', '/am/connector/tests/google-claims.php']); log.append('--- google-claims\n' + out[-1500:])
    if rc != 0: errs.append('validação do ID token do Google falhou')
    rc, out = run(['composer', 'audit', '--locked', '--no-interaction'], cwd=str(tree / 'engine')); log.append('--- composer audit\n' + out[-800:])
    if rc != 0: errs.append('composer audit: advisories ou falha')
    for v in ('8.2', '8.3', '8.5'):
        rc, out = run(['docker', 'run', '--rm', '-v', f'{tree}:/t:ro', f'php:{v}-cli', 'sh', '-c', 'bad=0; for f in $(find /t -name "*.php" ! -name "bootstrap*.php"); do php -l $f >/dev/null 2>&1 || { echo "LINT $f"; bad=1; }; done; exit $bad'])
        log.append(f'--- lint php {v}: rc={rc} {out.strip()[:300]}')
        if rc != 0: errs.append(f'lint PHP {v}')
    name = 'mm-amg-mdb'; pw = hashlib.sha256(os.urandom(8)).hexdigest()[:16]
    run(['docker', 'rm', '-f', name]); run(['docker', 'run', '-d', '--name', name, '--label', 'com.archgti.lab-owner=claude-amgate', '-e', f'MARIADB_ROOT_PASSWORD={pw}', '-e', 'MARIADB_DATABASE=mmid', '-p', '127.0.0.1:33244:3306', 'mariadb:11.4'])
    try:
        for _ in range(60):
            if run(['docker', 'exec', name, 'mariadb', '-uroot', f'-p{pw}', '-e', 'select 1'])[0] == 0: break
            subprocess.run(['sleep', '1'])
        rc, out = run(['bash', 'tests/all.sh'], env={'MMID_DSN': 'mysql:host=127.0.0.1;port=33244;dbname=mmid;charset=utf8mb4', 'MMID_USER': 'root', 'MMID_PASS': pw}, cwd=str(AM / 'engine'))
        log.append('--- engine tests/all.sh\n' + out[-2500:])
        if rc != 0 or 'FAIL' in out.replace('FAIL=0', ''): errs.append('suítes do engine/MariaDB falharam')
    finally:
        run(['docker', 'rm', '-f', name])
    return errs


def connector_profile(contract, tree, log):
    errs = []
    rc, out = run(['bash', str(AM / 'connector/tests/run-lab.contract.sh')]); log.append('--- run-lab contract\n' + out[-400:])
    if rc != 0: errs.append('run-lab aceita suíte quebrada')
    stage = pathlib.Path(tempfile.mkdtemp(prefix='am-stage-')); (stage / 'plugins').mkdir()
    frozen = pathlib.Path(FROZEN) if FROZEN else ROOT
    for p in ('woocommerce', 'elementor', 'modal-api', 'archgti-panel', 'archgti-mundom-core', 'archgti-conversion-engine', 'archgti-consent', 'archgti-marketing-engine', 'archgti-wishlist', 'archgti-reviews', 'archgti-panel2'):
        (stage / 'plugins' / p).symlink_to(frozen / p)
    (stage / 'plugins/account-manager').symlink_to(tree)
    lab_dir = stage / 'plugins/.codex-work/cro-claude/archpanel2/lab'; lab_dir.parent.mkdir(parents=True); subprocess.run(['cp', '-r', str(ROOT / '.codex-work/cro-claude/archpanel2/lab'), str(lab_dir)])
    (stage / 'plugins/.codex-work/tools').mkdir(parents=True, exist_ok=True)
    env = {'LAB_NAME': 'mm-amg', 'LAB_OWNER': 'claude-amgate', 'LAB_ENV_FILE': '/tmp/mm-amg.env', 'AP2_EXTRA_PLUGINS': 'modal-api account-manager', 'LAB_ORDERS': os.environ.get('AM_GATE_ORDERS', 'hpos')}
    try:
        rc, out = run(['bash', str(lab_dir / 'lab.sh'), 'up'], env=env, timeout=900); log.append('--- lab up rc=%d' % rc)
        if rc != 0: return errs + ['laboratório não subiu']
        W = 'mm-amg-web'; T = AM / 'connector/tests'; url = [l.split('=', 1)[1] for l in open('/tmp/mm-amg.env') if l.startswith('LAB_URL=')][0].strip()
        ip = url.split('//')[1]
        for f in ('lab-ops.php', 'fake-idp.php'): run(['docker', 'cp', str(T / f), f'{W}:/tmp/{"ops.php" if f == "lab-ops.php" else f}'])
        run(['docker', 'exec', W, 'sh', '-c', "sed -i \"s#<?php#<?php define('MM_IDENTITY_KEY','lab-key-0123456789abcdef0123456789abcdef'); define('MM_IDENTITY_LAB_IDP','http://127.0.0.1:8099'); define('WP_ENVIRONMENT_TYPE','local');#\" wp-config.php; printf '%s\\n' '<?php add_filter(\"pre_http_request\", static fn($r,$a,$u)=>str_starts_with((string)$u,\"http://127.0.0.1:8099\")?false:$r, PHP_INT_MAX, 3);' > wp-content/mu-plugins/zz-idp.php; chown www-data wp-content/mu-plugins/zz-idp.php"])
        subprocess.Popen(['docker', 'exec', '-d', W, 'php', '-S', '127.0.0.1:8099', '/tmp/fake-idp.php'])
        run(['docker', 'exec', '-u', 'www-data', W, 'php', '/tmp/ops.php', 'home', url])
        run(['docker', 'exec', W, 'sh', '-c', "printf '%s\\n' '<IfModule mod_rewrite.c>' 'RewriteEngine On' 'RewriteBase /' 'RewriteRule ^index\\.php$ - [L]' 'RewriteCond %{REQUEST_FILENAME} !-f' 'RewriteCond %{REQUEST_FILENAME} !-d' 'RewriteRule . /index.php [L]' '</IfModule>' > .htaccess; chown www-data .htaccess"])
        rc, out = run(['docker', 'exec', '-u', 'www-data', W, 'php', '/tmp/ops.php', 'setup']); log.append('--- ops setup\n' + out[-400:])
        for script in ('run-identity-race.sh', 'identity-http.sh'):
            rc, out = run(['bash', script], env={'LAB': 'mm-amg', 'LAB_HTTP': url}, cwd=str(T), timeout=900); log.append(f'--- {script} rc={rc}\n' + out[-3500:])
            if rc != 0 or re.search(r'^FAIL', out, re.M): errs.append(f'{script} falhou')
        rc, out = run(['bash', 'run-lab.sh'], env={'LAB': 'mm-amg'}, cwd=str(T), timeout=1800); log.append('--- connector run-lab.sh\n' + out[-2500:])
        if rc != 0 or 'FAIL' in out.replace('0 FAIL', ''): errs.append('suítes do conector no laboratório falharam')
    finally:
        run(['bash', str(lab_dir / 'lab.sh'), 'down'], env=env)
    return errs


def rollback_profile(contract, tree, log, prod_base):
    rc, out = run(['bash', str(AM / 'connector/tests/schema-rollback.sh'), str(prod_base), str(tree)], timeout=1800); log.append('--- schema-rollback.sh\n' + out[-3500:])
    return [] if rc == 0 and 'falhas: 0' in out else ['rollback do schema persistente falhou']


def checks_in(text):
    """Verificações reais registradas no relatório ('OK <n> verificações', linhas PASS, 'falhas: 0 de <n>'); 0 se não houver nenhuma, e então o gate é recusado (nunca o tamanho do log)."""
    n = sum(int(m) for m in re.findall(r'^OK (\d+) ', text, re.M)) + len(re.findall(r'^PASS\b', text, re.M)) + sum(int(m) for m in re.findall(r'falhas: 0 de (\d+)', text))
    n += sum(int(m) for m in re.findall(r'^(\d+) verificações, 0 falhas', text, re.M)) + sum(int(a) for a, b in re.findall(r'(\d+)/(\d+) checks passed', text) if a == b)
    return n

def main():
    ap = argparse.ArgumentParser(); ap.add_argument('label'); ap.add_argument('--contract', required=True); ap.add_argument('--prod-base', required=True); ap.add_argument('--only')
    a = ap.parse_args(); contract = pathlib.Path(a.contract).resolve(); tree = contract / 'account-manager'
    runtime = rg.tree_runtime(tree, ','.join(RUNTIME_DIRS), 'custom-account-shortcodes.php'); results = {}
    for prof, fn in (('engine', engine_profile), ('connector', connector_profile), ('rollback', None)):
        if a.only and prof != a.only: continue
        log = [f'runtime {runtime}', f'contract {contract.name}']
        errors = fn(contract, tree, log) if fn else rollback_profile(contract, tree, log, pathlib.Path(a.prod_base).resolve())
        d = rg.PLUGIN_GATES / f'{a.label}-{prof}'; d.mkdir(parents=True, exist_ok=True); text = '\n'.join(log); (d / 'report.log').write_text(text)
        gate = {'label': f'{a.label}-{prof}', 'plugin': 'account-manager', 'profile': prof, 'date': rg.iso(rg.utcnow()), 'pass': not errors, 'errors': errors, 'failures': [],
                'routes': checks_in(text), 'files': sum(1 for _ in tree.rglob('*') if _.is_file()), 'reports_sha256': hashlib.sha256(text.encode()).hexdigest(), 'runtime_sha256': runtime}
        (d / 'gate.json').write_text(json.dumps(gate, indent=1)); results[prof] = errors; print(prof, 'PASS' if not errors else 'FAIL ' + '; '.join(errors), flush=True)
    sys.exit(0 if all(not e for e in results.values()) else 1)


if __name__ == '__main__':
    main()
