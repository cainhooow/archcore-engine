#!/usr/bin/env python3
"""Qualificação de plugins sem G3 visual de painel (CE, Marketing Engine, Delirevey): gera os gate.json dos perfis hpos/cpt/browser.

    plugin_gate.py <rótulo> <plugin> [--live <árvore do plugin montada nos laboratórios>]

Cada perfil só passa se TODAS as etapas passarem; o gate.json fica ligado ao hash do runtime do plugin (release_gate.tree_runtime)
e o hash é conferido contra a árvore realmente montada nos laboratórios (o que foi testado é o que será publicado).
Laboratórios de teste existentes e proprietários: HPOS = mm-acs-web; CPT = mm-ap2d-cpt-web (nunca criados nem removidos aqui).
"""
import datetime, hashlib, json, os, pathlib, subprocess, sys, tempfile
sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent)); import release_gate as rg

ROOT = pathlib.Path(__file__).resolve().parents[3]          # plugins/
TESTS = ROOT / 'archgti-panel2/tests'; DTESTS = ROOT / 'delirevey/tests'
LABS = {'hpos': {'c': 'mm-acs-web', 'ip': '172.25.0.3', 'product': '118'}, 'cpt': {'c': 'mm-ap2d-cpt-web', 'ip': '172.28.0.3', 'product': '511'}}
# Laboratórios próprios da execução: GATE_HPOS / GATE_CPT = "contêiner,ip,produto".
for _k in LABS:
    if os.environ.get(f'GATE_{_k.upper()}'): LABS[_k] = dict(zip(('c', 'ip', 'product'), os.environ[f'GATE_{_k.upper()}'].split(',')))


def mounted_tree(c, plugin):
    r = subprocess.run(['docker', 'inspect', c, '--format', '{{range .Mounts}}{{.Source}}|{{.Destination}}{{println}}{{end}}'], capture_output=True, text=True)
    for line in r.stdout.splitlines():
        src, _, dst = line.partition('|')
        if dst == f'/var/www/html/wp-content/plugins/{plugin}': return pathlib.Path(src)
    return None
PHP = {'archgti-conversion-engine': ['checkout-recovery.php', 'search-attribution.php', 'identity.php', 'stock-display.php'], 'archgti-marketing-engine': ['checkout-recovery.php', 'search-attribution.php'], 'delirevey': ['shipping-eligibility.php'], 'mundo-m-header': ['header-search.php'], 'mundo-m-auth-form': ['auth-suite.php']}
BROWSER = {'archgti-conversion-engine': [('node', str(TESTS / 'checkout-abandonment.mjs')), ('node', str(ROOT / 'archgti-conversion-engine/tests/core-autocomplete-click.mjs'))], 'archgti-marketing-engine': [('node', str(TESTS / 'marketing-flow-editor.mjs'))],
           'delirevey': [('node', str(DTESTS / 'browser-simulator.mjs'))],
           'mundo-m-header': [('node', str(ROOT / 'mundo-m-header/tests/autocomplete-click.mjs'))],
           'mundo-m-auth-form': [('node', str(ROOT / 'mundo-m-auth-form/tests/auth-browser.mjs'))]}


def run(cmd, env=None, timeout=900):
    import os
    r = subprocess.run(cmd, capture_output=True, text=True, timeout=timeout, env={**os.environ, **(env or {})})
    return r.returncode, (r.stdout + r.stderr)


def php_suite(lab, name):
    own = {'identity.php': ROOT / 'archgti-conversion-engine/tests', 'stock-display.php': ROOT / 'archgti-conversion-engine/tests', 'header-search.php': ROOT / 'mundo-m-header/tests', 'auth-suite.php': ROOT / 'mundo-m-auth-form/tests'}
    src = (own.get(name, TESTS) / name).read_text().replace('172.25.0.3', lab['ip'])
    if name == 'search-attribution.php': src = src.replace('118', lab['product']).replace(',119,', ',0,')
    with tempfile.NamedTemporaryFile('w', suffix='.php', delete=False) as t: t.write(src)
    import os; os.chmod(t.name, 0o644)
    subprocess.run(['docker', 'cp', t.name, f"{lab['c']}:/tmp/gate-suite.php"], check=True)
    rc, out = run(['docker', 'exec', '-u', 'www-data', lab['c'], 'php', '/tmp/gate-suite.php'])
    return rc == 0 and 'FAIL' not in out and ('tudo ok' in out or 'ok' in out), out


def storage(lab):
    rc, out = run(['docker', 'exec', '-u', 'www-data', lab['c'], 'php', '-r', f'$_SERVER["HTTP_HOST"]="{lab["ip"]}"; require "/var/www/html/wp-load.php"; echo get_option("woocommerce_custom_orders_table_enabled");'])
    return out.strip().splitlines()[-1] if out.strip() else ''


def main():
    label, plugin = sys.argv[1], sys.argv[2]
    live = pathlib.Path(sys.argv[4] if len(sys.argv) > 4 and sys.argv[3] == '--live' else ROOT / plugin)
    dirs, main_file = rg.SUITE_PLUGINS[plugin]
    runtime = rg.tree_runtime(live, ','.join(dirs), main_file)
    lint = [f for f in live.rglob('*.php') if 'tests' not in f.relative_to(live).parts]
    bad = [str(f) for f in lint if subprocess.run(['php', '-l', str(f)], capture_output=True).returncode]
    results = {}
    conc = None
    if plugin == 'archgti-conversion-engine':  # MUNDO-224: corridas reais em MariaDB descartável (build corrigido deve passar)
        conc = run(['bash', str(live / 'tests/concurrency/run.sh')], timeout=900)
    for prof in rg.SUITE_PROFILES:
        errors, log, n = [], [f'runtime {runtime}', f'lint: {len(lint)} arquivos, {len(bad)} com erro'], len(lint)
        errors += [f'lint: {b}' for b in bad]
        if conc is not None:
            n += 1; log.append(f'--- tests/concurrency/run.sh\n{conc[1][-2500:]}')
            if conc[0] != 0 or 'FAIL' in conc[1]: errors.append('concurrency suite falhou')
        if prof in ('hpos', 'cpt'):
            lab = LABS[prof]; mode = storage(lab); log.append(f'laboratório {lab["c"]}: custom_orders_table={mode!r}')
            src = mounted_tree(lab['c'], plugin)   # fail-closed: o laboratório precisa montar exatamente o runtime qualificado
            if src is None or rg.tree_runtime(src, ','.join(dirs), main_file) != runtime: errors.append(f'{lab["c"]} não monta o runtime candidato ({src})')
            if (prof == 'hpos') != (mode == 'yes'): errors.append(f'armazenamento do laboratório não é {prof}: {mode!r}')
            extra = []
            if plugin == 'delirevey':  # a regra sintética do laboratório cobre a mesma faixa de CEP do teste
                run(['docker', 'exec', '-u', 'www-data', lab['c'], 'php', '-r', f'$_SERVER["HTTP_HOST"]="{lab["ip"]}"; require "/var/www/html/wp-load.php"; foreach(get_posts(["post_type"=>"motorista_regra","numberposts"=>-1,"post_status"=>"publish","title"=>"LAB zona 11900"]) as $r) wp_update_post(["ID"=>$r->ID,"post_status"=>"draft"]);'])
            for name in PHP[plugin]:
                ok, out = php_suite(lab, name); n += 1; log.append(f'--- {name}\n{out[-2500:]}')
                if not ok: errors.append(f'{name} falhou')
            if plugin == 'delirevey':
                run(['docker', 'exec', '-u', 'www-data', lab['c'], 'php', '-r', f'$_SERVER["HTTP_HOST"]="{lab["ip"]}"; require "/var/www/html/wp-load.php"; foreach(get_posts(["post_type"=>"motorista_regra","numberposts"=>-1,"post_status"=>"draft","title"=>"LAB zona 11900"]) as $r) {{ wp_update_post(["ID"=>$r->ID,"post_status"=>"publish"]); update_post_meta($r->ID,"_bairros_responsaveis",["Centro","Jardim Ribeira"]); }}'])
        else:
            envs = [{'STORE': f"http://{l['ip']}", 'LAB_WEB': l['c'], 'TERM_Q': t} for l, t in ((LABS['hpos'], ''), (LABS['cpt'], 'item'))] if plugin in ('mundo-m-header', 'mundo-m-auth-form') else [{'STORE': f"http://{LABS['hpos']['ip']}", 'LABC': LABS['hpos']['c'], 'LABIP': LABS['hpos']['ip'], 'LAB_PRODUCT': os.environ.get('LAB_PRODUCT', ''), 'LAB_VARIATION': os.environ.get('LAB_VARIATION', '')}]
            envs = [{k: v for k, v in e.items() if v} for e in envs]
            for cmd, env in [(c, e) for c in BROWSER[plugin] for e in envs]:
                rc, out = run(list(cmd), env=env, timeout=1500); n += 1; log.append(f'--- {" ".join(cmd)}\n{out[-3000:]}')
                if rc != 0 or 'FAIL' in out: errors.append(f'{cmd[-1]} falhou')
        d = rg.PLUGIN_GATES / f'{label}-{prof}'; d.mkdir(parents=True, exist_ok=True)
        text = '\n'.join(log); (d / 'report.log').write_text(text)
        gate = {'label': f'{label}-{prof}', 'plugin': plugin, 'profile': prof, 'date': rg.iso(rg.utcnow()), 'pass': not errors, 'errors': errors, 'failures': [],
                'routes': n, 'files': len(lint), 'reports_sha256': hashlib.sha256(text.encode()).hexdigest(), 'runtime_sha256': runtime}
        (d / 'gate.json').write_text(json.dumps(gate, indent=1)); results[prof] = (gate['pass'], errors)
    print(json.dumps({'plugin': plugin, 'runtime': runtime[:12], 'results': {k: v[0] for k, v in results.items()}, 'errors': {k: v[1] for k, v in results.items() if v[1]}}))
    sys.exit(0 if all(v[0] for v in results.values()) else 1)


if __name__ == '__main__':
    main()
