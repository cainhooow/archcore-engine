#!/usr/bin/env python3
"""Somente leitura: o inventário publicado é EXATAMENTE o do manifesto assinado? (baseline + arquivos alterados)
    verify_inventory.py <pasta-da-release> <raiz-do-site> [--before]   # --before: confere a linha de base antes do deploy
"""
import hashlib, json, pathlib, sys
rel, site = pathlib.Path(sys.argv[1]), pathlib.Path(sys.argv[2]); before = '--before' in sys.argv
m = json.loads((rel / 'manifest.json').read_text()); bad = 0
for plugin, spec in m['plugins'].items():
    want = dict(spec.get('baseline') or {})
    for f, h in spec['files'].items():
        v = h['before' if before else 'after']
        want.pop(f, None) if v is None else want.__setitem__(f, v)
    root = site / 'wp-content/plugins' / plugin
    have = {str(p.relative_to(root)): hashlib.sha256(p.read_bytes()).hexdigest() for p in root.rglob('*') if p.is_file()}
    diff = {'missing': sorted(set(want) - set(have)), 'extra': sorted(set(have) - set(want)), 'changed': sorted(f for f in set(want) & set(have) if want[f] != have[f])}
    bad += sum(map(len, diff.values()))
    print(json.dumps({'plugin': plugin, 'expected': len(want), 'found': len(have), **{k: v[:10] for k, v in diff.items()}, 'counts': {k: len(v) for k, v in diff.items()}}))
sys.exit(1 if bad else 0)
