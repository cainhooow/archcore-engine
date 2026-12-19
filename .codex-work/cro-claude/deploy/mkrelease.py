#!/usr/bin/env python3
"""
mkrelease.py <saida> --plugin <pasta-local> --base <copia-fiel-da-producao> [--plugin ... --base ...] [--extra spec.json]

Monta <saida>/manifest.json e <saida>/candidate/ com TODOS os arquivos que diferem da base (codigo e documentacao).
A base e a copia da producao: se a producao mudar depois, o preflight aborta.
spec.json (opcional) acrescenta migration, smoke, required_tables, min_free_bytes.
Gate Visual QA obrigatorio (desde 06/12/2026) para plugins que pintam a vitrine (STOREFRONT): --visual-gate reports/<rotulo>/gate.json
aprovado (pass=true) e com menos de 24 h. Dispensa so com --no-visual-gate "<motivo>", que fica gravado no manifest.
"""
import argparse, hashlib, json, shutil, sys, time
from datetime import datetime, timezone
from pathlib import Path


STOREFRONT = {'archgti-mundom-core', 'archgti-conversion-engine', 'archgti-wishlist', 'archgti-reviews', 'archgti-consent',
              'archgti-marketing-engine', 'archgti-cart-checkout-ui', 'archgti-product-catalog-ui', 'mundo-m-header', 'mundo-m-cart'}


def tree(root):
    return {str(p.relative_to(root)): hashlib.sha256(p.read_bytes()).hexdigest() for p in root.rglob('*') if p.is_file()} if root.is_dir() else {}


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('out')
    parser.add_argument('--plugin', action='append', required=True)
    parser.add_argument('--base', action='append', required=True)
    parser.add_argument('--extra')
    parser.add_argument('--visual-gate')
    parser.add_argument('--no-visual-gate')
    a = parser.parse_args()
    out = Path(a.out)
    if out.exists():
        sys.exit('a pasta de saida ja existe')
    if len(a.plugin) != len(a.base):
        sys.exit('informe uma --base para cada --plugin')
    manifest = {'release': time.strftime('%Y%m%dT%H%M%SZ', time.gmtime()), 'plugins': {}}
    for local, base in zip(map(Path, a.plugin), map(Path, a.base)):
        name = local.resolve().name
        before, after = tree(base), tree(local)
        files = {f: {'before': before.get(f), 'after': after.get(f)} for f in sorted(set(before) | set(after)) if before.get(f) != after.get(f)}
        if not files:
            continue
        for f, h in files.items():
            if h['after']:
                target = out / 'candidate' / name / f
                target.parent.mkdir(parents=True, exist_ok=True)
                shutil.copyfile(local / f, target)
        manifest['plugins'][name] = {'baseline': before, 'files': files, 'new': not before}
    if not manifest['plugins']:
        sys.exit('nenhuma diferenca em relacao a base')
    storefront = sorted(set(manifest['plugins']) & STOREFRONT)
    if storefront:
        if a.no_visual_gate:
            print('AVISO: --no-visual-gate nao torna a release publicavel; o archdeploy exige atestado G3 assinado (MUNDO-190).', file=sys.stderr)
            manifest['visual_gate'] = {'waived': a.no_visual_gate, 'plugins': storefront}
        else:
            if not a.visual_gate:
                sys.exit('gate Visual QA obrigatorio para ' + ', '.join(storefront) + ': informe --visual-gate reports/<rotulo>/gate.json')
            gate_path = Path(a.visual_gate)
            gate = json.loads(gate_path.read_text())
            age = (datetime.now(timezone.utc) - datetime.fromisoformat(gate['date'].replace('Z', '+00:00'))).total_seconds()
            if not gate.get('pass') or age > 86400:
                sys.exit('gate Visual QA reprovado ou com mais de 24 h: ' + str(gate_path))
            manifest['visual_gate'] = {'label': gate['label'], 'date': gate['date'], 'reports_sha256': gate['reports_sha256'],
                                       'gate_sha256': hashlib.sha256(gate_path.read_bytes()).hexdigest(), 'waived': gate.get('waived'), 'plugins': storefront}
    if a.extra:
        manifest.update(json.loads(Path(a.extra).read_text()))
    out.mkdir(parents=True, exist_ok=True)
    (out / 'manifest.json').write_text(json.dumps(manifest, indent=2))
    for name, spec in manifest['plugins'].items():
        removed = [f for f, h in spec['files'].items() if h['after'] is None]
        print(f'{name}: {len(spec["files"])} arquivo(s), {len(removed)} removido(s)')


if __name__ == '__main__':
    main()
