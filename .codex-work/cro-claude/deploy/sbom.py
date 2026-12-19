#!/usr/bin/env python3
"""SBOM exato de um pacote de release assinado (rel-*/candidate): componentes Composer de cada vendor/composer/installed.json
(runtime vs dev) + cabeçalho de cada plugin + sha256 do manifesto. Somente leitura, sem rede.
Uso: sbom.py <rel-dir> [> sbom.json]"""
import hashlib, json, pathlib, re, sys
rel = pathlib.Path(sys.argv[1]).resolve(); cand = rel / 'candidate'
man = json.loads((rel / 'manifest.json').read_text())
out = {'format': 'archgti-sbom/1', 'release': man.get('release'), 'manifest_sha256': hashlib.sha256((rel / 'manifest.json').read_bytes()).hexdigest(), 'plugins': {}, 'components': []}
for plug in sorted(p for p in cand.iterdir() if p.is_dir()):
    hdr = {}
    for f in plug.glob('*.php'):
        t = f.read_text(errors='replace')[:4000]
        m = re.search(r'^\s*\*?\s*Version:\s*(\S+)', t, re.M)
        if m: hdr = {'file': f.name, 'version': m.group(1)}; break
    files = [p for p in plug.rglob('*') if p.is_file()]
    out['plugins'][plug.name] = {**hdr, 'files': len(files)}
    for inst in plug.rglob('vendor/composer/installed.json'):
        d = json.loads(inst.read_text()); pk = d['packages'] if isinstance(d, dict) else d
        dev = set(d.get('dev-package-names', [])) if isinstance(d, dict) else set()
        for p in pk:
            out['components'].append({'plugin': plug.name, 'tree': str(inst.parent.parent.parent.relative_to(cand)), 'name': p['name'], 'version': p['version'], 'dev': p['name'] in dev,
                                      'dist_sha': (p.get('dist') or {}).get('shasum') or (p.get('source') or {}).get('reference')})
json.dump(out, sys.stdout, indent=1)
