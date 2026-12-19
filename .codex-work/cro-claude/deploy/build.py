#!/usr/bin/env python3
"""Monta e ASSINA o pacote de release do archgti-panel2 (MUNDO-190). Sem G3 válido não existe pacote elegível.

    build.py <rótulo-G3> --prev <release-publicada-anterior> --out <pasta-nova> [--environment production|lab] [--tree <plugin>]

Parte do estado publicado pela release anterior (baseline + mudanças), calcula as diferenças da árvore atual,
copia o candidato, e assina o atestado (release_gate.sign). O pacote só é entregue ao archdeploy se a assinatura sair.
"""
import argparse, datetime, hashlib, json, pathlib, re, shutil, sys
sys.path.insert(0, str(pathlib.Path(__file__).resolve().parent)); import release_gate

ap = argparse.ArgumentParser()
ap.add_argument('label'); ap.add_argument('--prev', required=True); ap.add_argument('--out', required=True)
ap.add_argument('--tree', default=str(pathlib.Path(__file__).resolve().parents[3] / 'archgti-panel2'))
ap.add_argument('--core-version', help='Core version live in production after this deploy (default: keep the pin of the previous release)'); ap.add_argument('--environment', default='production'); ap.add_argument('--perf'); ap.add_argument('--waiver'); ap.add_argument('--key'); ap.add_argument('--vqa', default=str(release_gate.VQA))
a = ap.parse_args()
name = 'archgti-panel2'; tree = pathlib.Path(a.tree); out = pathlib.Path(a.out); prev = pathlib.Path(a.prev)
if out.exists(): sys.exit('a pasta de saída já existe: o pacote é imutável')
old = json.loads((prev / 'manifest.json').read_text()); sha = lambda p: hashlib.sha256(p.read_bytes()).hexdigest()
info = old['plugins'][name]; published = dict(info['baseline'])
for f, v in info['files'].items():
    if v['after'] is None: published.pop(f, None)
    else: published[f] = v['after']
tops = sorted({k.split('/')[0] for k in published} | set(release_gate.PLUGIN_RUNTIME_TOPS[name]))
current = {}
for top in tops:
    src = tree / top
    for p in ([src] if src.is_file() else src.rglob('*') if src.is_dir() else []):
        if p.is_file(): current[str(p.relative_to(tree))] = p
changed = {}
for rel in sorted(set(current) | set(published)):
    h = sha(current[rel]) if rel in current else None
    if published.get(rel) != h:
        changed[rel] = {'before': published.get(rel), 'after': h}
        if h:
            d = out / 'candidate' / name / rel; d.parent.mkdir(parents=True, exist_ok=True); shutil.copy(current[rel], d)
if not changed: sys.exit('nenhuma diferença em relação à release anterior')
core_version = a.core_version or re.search(r"ARCHGTI_MUNDOM_VERSION==='([^']+)'", json.dumps(old['smoke'])).group(1)  # smoke pins the Core version LIVE in production (not the unreleased local tree)
version = re.search(r"define\('ARCHPANEL2_VERSION', '([^']+)'", (tree / 'archgti-panel2.php').read_text()).group(1)
oldv = re.search(r"ARCHPANEL2_VERSION==='([^']+)'", json.dumps(old['smoke'])).group(1)
tag = lambda v: 'AP2_RC' + re.search(r'rc\.(\d+)', v).group(1) + '_OK'
manifest = {'release': datetime.datetime.now(datetime.timezone.utc).strftime('%Y%m%dT%H%M%SZ'),
            'plugins': {name: {'baseline': published, 'files': changed, 'new': False}}, 'migration': old.get('migration', {'type': 'none'}),
            'smoke': json.loads(re.sub(r"ARCHGTI_MUNDOM_VERSION==='[^']+'", "ARCHGTI_MUNDOM_VERSION==='" + core_version + "'", json.dumps(old['smoke']).replace(oldv, version).replace(tag(oldv), tag(version))))}
out.mkdir(parents=True, exist_ok=True); (out / 'evidence').mkdir()
(out / 'manifest.json').write_text(json.dumps(manifest, indent=1))
try:
    manifest['g3'] = release_gate.sign(manifest, out, name, tree, a.label, a.environment, key=a.key, vqa=pathlib.Path(a.vqa), perf=a.perf, waiver=a.waiver)
except SystemExit as e:
    shutil.rmtree(out, ignore_errors=True); sys.exit(f'RELEASE RECUSADA (G3): {e}')
(out / 'manifest.json').write_text(json.dumps(manifest, indent=1))
print(json.dumps({'release': manifest['release'], 'version': version, 'arquivos': len(changed), 'g3': manifest['g3']}))
