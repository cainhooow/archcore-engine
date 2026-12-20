#!/usr/bin/env python3
"""Monta e ASSINA o pacote de um plugin qualificado por suítes (CE, Marketing Engine, Delirevey). Sem os 3 gates não existe pacote.

    build_plugin.py <plugin> <rótulo-do-gate> --base <cópia da produção do plugin> --out <pasta-nova> [--tree <plugin>]

A árvore publicada exclui tests/ (a produção não os tem). O smoke confere versão e funções-chave depois da troca.
"""
import argparse, datetime, hashlib, json, pathlib, shutil, sys
sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent)); import release_gate as rg

SMOKE = {
    'archgti-conversion-engine': ("echo AGCE_VERSION==='{v}' && function_exists('agce_ck_recovery_link') && function_exists('agce_ja_order') ? 'CE_OK' : 'FAIL';", 'CE_OK', 'AGCE_VERSION', 'archgti-conversion-engine.php'),
    'archgti-marketing-engine': ("echo AGME_VERSION==='{v}' && function_exists('agme_checkout_scan') && function_exists('agme_checkout_audience') ? 'ME_OK' : 'FAIL';", 'ME_OK', 'AGME_VERSION', 'archgti-marketing-engine.php'),
    'mundo-m-header': ("echo INTELIJ_PLUGIN_VERSION==='{v}' && class_exists('AdvancedHeaderPlugin') ? 'HDR_OK' : 'FAIL';", 'HDR_OK', 'INTELIJ_PLUGIN_VERSION', 'index.php'),
    'account-manager': ("echo CAS_VERSION==='{v}' && is_file(WP_PLUGIN_DIR.'/account-manager/engine/vendor/autoload.php') && is_file(WP_PLUGIN_DIR.'/account-manager/connector/Connector.php') && get_option('mm_identity_mode','off')==='off' && empty(((array)get_option('mm_identity_google',[]))['on']) && !class_exists('\\MundoMasculino\\Identity\\Wp\\Connector',false) ? 'AM_OK' : 'FAIL';", 'AM_OK', 'CAS_VERSION', 'custom-account-shortcodes.php'),
    'mundo-m-auth-form': ("$d=get_file_data(WP_PLUGIN_DIR.'/mundo-m-auth-form/index.php',['v'=>'Version']); echo $d['v']==='{v}' && class_exists('AuthFormMundoM12') && class_exists('MundoMAuthGuard') && shortcode_exists('mundomauth') ? 'AUTH_OK' : 'FAIL';", 'AUTH_OK', None, 'index.php'),
    'delirevey': ("echo function_exists('delirevey_resolve') && function_exists('delirevey_session_bairro_for') ? 'DLV_OK' : 'FAIL';", 'DLV_OK', None, 'index.php'),
}
ap = argparse.ArgumentParser(); ap.add_argument('plugin'); ap.add_argument('label'); ap.add_argument('--base', required=True); ap.add_argument('--out', required=True)
ap.add_argument('--tree'); ap.add_argument('--key'); ap.add_argument('--environment', default='production'); a = ap.parse_args()
name = a.plugin; tree = pathlib.Path(a.tree or pathlib.Path(__file__).resolve().parents[3] / name); base = pathlib.Path(a.base); out = pathlib.Path(a.out)
if out.exists(): sys.exit('a pasta de saída já existe: o pacote é imutável')
if name not in SMOKE: sys.exit('plugin sem política de suíte')
hsh = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
files = lambda root: {str(p.relative_to(root)): hsh(p) for p in root.rglob('*') if p.is_file() and 'tests' not in p.relative_to(root).parts and '__pycache__' not in p.parts}
before, after = files(base), files(tree)
changed = {f: {'before': before.get(f), 'after': after.get(f)} for f in sorted(set(before) | set(after)) if before.get(f) != after.get(f)}
if not changed: sys.exit('nenhuma diferença em relação à produção')
for f, h in changed.items():
    if h['after']:
        d = out / 'candidate' / name / f; d.parent.mkdir(parents=True, exist_ok=True); shutil.copy(tree / f, d)
import re
expr, expect, const, main = SMOKE[name]
version = re.search(r'Version:\s*(\S+)', (tree / main).read_text()).group(1)
manifest = {'release': datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ'), 'plugins': {name: {'baseline': before, 'files': changed, 'new': not before}},
            'migration': {'type': 'none'}, 'smoke': [{'wp_eval': expr.format(v=version), 'expect': expect}]}
(out / 'evidence').mkdir(parents=True, exist_ok=True); (out / 'manifest.json').write_text(json.dumps(manifest, indent=1))
try:
    manifest['g3'] = rg.sign(manifest, out, name, tree, a.label, a.environment, key=a.key)
except SystemExit as e:
    shutil.rmtree(out, ignore_errors=True); sys.exit(f'RELEASE RECUSADA: {e}')
(out / 'manifest.json').write_text(json.dumps(manifest, indent=1))
print(json.dumps({'release': manifest['release'], 'plugin': name, 'version': version, 'arquivos': len(changed), 'g3': manifest['g3']}))
