#!/usr/bin/env python3
"""Gera o candidato instalável, o manifesto e os SHA-256."""
import argparse, hashlib, json, pathlib, re, sys, zipfile, datetime, subprocess
# Data de cada arquivo = hora do build: com data fixa o opcache não percebe a troca de versão e executa código antigo.
STAMP = datetime.datetime.now(datetime.timezone.utc).timetuple()[:6]
root = pathlib.Path(__file__).resolve().parent.parent
args = argparse.ArgumentParser()
args.add_argument('--visual-gate')
args.add_argument('--defer-gate', action='store_true', help='pacote só para os laboratórios; sem --bind não vale como qualificado')
args.add_argument('--bind', action='store_true', help='liga um pacote já montado ao gate.json, exigindo o mesmo runtime')
args.add_argument('--out')
a = args.parse_args()
sys.path.insert(0, str(root.parent / '.codex-work/cro-claude/deploy'))
from release_gate import tree_runtime
def qualified_gate():
    gate_file = pathlib.Path(a.visual_gate).resolve()
    subprocess.run(['node', str(root.parent / '.codex-work/2026-12-06-archpanel-production/visual-qa/gate.cjs'), str(gate_file.parent)], check=True)
    if gate_file.name != 'gate.json':
        raise SystemExit('Informe o gate.json gerado para esta coleta.')
    gate = json.loads((gate_file.parent / 'gate.json').read_text())
    if not gate.get('pass') or (datetime.datetime.now(datetime.timezone.utc) - datetime.datetime.fromisoformat(gate['date'].replace('Z','+00:00'))).total_seconds() > 86400:
        raise SystemExit('Gate Visual QA obrigatório ausente, vencido ou reprovado.')
    # O mesmo runtime precisa passar nos três perfis: computador, celular (Chromium) e WebKit.
    # Exact-artifact binding: the tree being packaged must be the runtime the gate qualified.
    if tree_runtime(root) != gate['runtime_sha256']:
        raise SystemExit('Árvore a empacotar difere do runtime qualificado pelo G3 (rebuild/edição depois do gate).')
    base = gate_file.parent.name.rsplit('-', 1)[0]
    for profile in ('desktop', 'mobile', 'webkit'):
        other = gate_file.parent.parent / f'{base}-{profile}'
        subprocess.run(['node', str(gate_file.parent.parent / 'gate.cjs'), str(other)], check=True)
        if json.loads((other / 'gate.json').read_text())['runtime_sha256'] != gate['runtime_sha256']:
            raise SystemExit(f'Perfil {profile} qualificou um runtime diferente.')
    return gate
if not a.visual_gate and not a.defer_gate:
    raise SystemExit('--visual-gate é obrigatório (ou --defer-gate para um pacote de laboratório)')
gate = qualified_gate() if a.visual_gate else None
summary_of = lambda g: {k: g[k] for k in ['date', 'pass', 'files', 'routes', 'runtime_sha256', 'reports_sha256']}
out = pathlib.Path(a.out) if a.out else root.parent / '.codex-work/cro-claude/archpanel2/release' / re.search(r'Version: (\S+)', (root / 'archgti-panel2.php').read_text()).group(1)
version = re.search(r"Version: (\S+)", (root / 'archgti-panel2.php').read_text()).group(1)
files = sorted(p for d in ('src', 'assets', 'dist', 'docs') for p in (root / d).rglob('*') if p.is_file()) + [root / 'archgti-panel2.php']
target = out / f'archgti-panel2-{version}.zip'
# Historical release artifacts are immutable: never overwrite (bump the version instead).
if a.bind:
    m = json.loads((out / 'manifest.json').read_text()); sha = lambda b: hashlib.sha256(b).hexdigest()
    if not gate or m.get('runtime_sha256') != gate['runtime_sha256'] or sha((out / m['package']).read_bytes()) != m['sha256']:
        raise SystemExit('pacote e gate não descrevem o mesmo runtime')
    m['visual_gate'] = summary_of(gate); (out / 'manifest.json').write_text(json.dumps(m, indent=1, ensure_ascii=False))
    lines = [l for l in (out / 'SHA256SUMS').read_text().splitlines() if not l.endswith('  manifest.json')] + [f'{sha((out / "manifest.json").read_bytes())}  manifest.json']
    (out / 'SHA256SUMS').write_text('\n'.join(lines) + '\n'); print('pacote ligado ao gate', gate['runtime_sha256'][:12]); raise SystemExit(0)
if out.exists() and any(out.iterdir()):
    raise SystemExit(f'Destino já existe e não é vazio: {out}. Artefatos de release são imutáveis; incremente a versão.')
out.mkdir(parents=True, exist_ok=True)
with zipfile.ZipFile(target, 'w', zipfile.ZIP_DEFLATED) as z:
    for p in files:
        info = zipfile.ZipInfo('archgti-panel2/' + p.relative_to(root).as_posix(), date_time=STAMP)
        info.external_attr = 0o644 << 16
        z.writestr(info, p.read_bytes(), zipfile.ZIP_DEFLATED)
sha = lambda b: hashlib.sha256(b).hexdigest()
(out / 'manifest.json').write_text(json.dumps({'plugin': 'archgti-panel2', 'version': version, 'built_at': datetime.datetime.now(datetime.timezone.utc).isoformat(timespec='seconds'),
    'visual_gate': summary_of(gate) if gate else None, 'runtime_sha256': tree_runtime(root), 'package': target.name, 'sha256': sha(target.read_bytes()), 'files': {p.relative_to(root).as_posix(): sha(p.read_bytes()) for p in files}}, indent=1, ensure_ascii=False))
(out / 'SHA256SUMS').write_text(f'{sha(target.read_bytes())}  {target.name}\n{sha((out / "manifest.json").read_bytes())}  manifest.json\n')
print(target.name, len(files), 'arquivos', target.stat().st_size, 'bytes')
