#!/usr/bin/env python3
"""Make historical deployment scripts non-operational while preserving them byte-for-byte as evidence (MUNDO-190).

Each legacy script X is renamed to X.legacy-evidence (mode 0444, sha256 recorded in LEGACY-QUARANTINE.json) and X is replaced by a stub
that exits 2 and points to the canonical entrypoint. Idempotent. The sole production entrypoint is deploy/archdeploy.py, which verifies
a signed Ed25519 G3 attestation (see DEPLOY.md). Usage: quarantine_legacy.py [--root <.codex-work>]
"""
import hashlib, json, os, sys
from pathlib import Path

ROOT = Path(sys.argv[sys.argv.index('--root') + 1]) if '--root' in sys.argv else Path(__file__).resolve().parents[2]
CANON = 'plugins/.codex-work/cro-claude/deploy/archdeploy.py (signed G3 attestation required)'
LEGACY = [
    '2026-12-05-claude-completion/archdeploy.py', '2026-12-08-rc19/archdeploy.py', '2026-12-08-rc20/archdeploy.py', '2026-12-08-rc21/archdeploy.py',
    '2026-12-08-rc22/archdeploy.py', '2026-12-08-rc23/archdeploy.py', '2026-12-09-rc24/archdeploy.py',
    'cro-claude/w8/deploy-before/archdeploy.py', 'cro-claude/w9/deploy-before/archdeploy.py',
    'cro-claude/w8/deploy-before/rehearsal.sh', 'cro-claude/w9/deploy-before/rehearsal.sh',
    'cro-claude/release.py', 'cro-claude/publish.sh', '2026-11-28-sequential-batch/release.py',
    '2026-11-27-core/deploy.sh', '2026-11-27-core/deploy-native.sh', '2026-11-27-core/deploy-native-followup.sh', '2026-11-27-core/deploy-native-complete.sh',
]


def stub(path):
    msg = f'NON-OPERATIONAL legacy deployment script (kept as evidence: {path.name}.legacy-evidence). Use {CANON}.'
    if path.suffix == '.py': return f'#!/usr/bin/env python3\nimport sys\nsys.exit({msg!r})\n'
    return f'#!/bin/sh\necho {msg!r} >&2\nexit 2\n'


def main():
    manifest_path = ROOT / 'cro-claude/deploy/LEGACY-QUARANTINE.json'
    manifest = json.loads(manifest_path.read_text()) if manifest_path.exists() else {'canonical_entrypoint': CANON, 'entries': {}}
    for rel in LEGACY:
        p = ROOT / rel; ev = p.with_name(p.name + '.legacy-evidence')
        if ev.exists(): continue
        if not p.is_file() or p.is_symlink(): print('skip (absent):', rel); continue
        data = p.read_bytes(); manifest['entries'][rel] = {'sha256': hashlib.sha256(data).hexdigest(), 'bytes': len(data), 'evidence_file': ev.name}
        os.replace(p, ev); os.chmod(ev, 0o444); p.write_text(stub(p)); os.chmod(p, 0o644)   # stub is not executable by bit
        print('quarantined:', rel)
    manifest_path.write_text(json.dumps(manifest, indent=1, sort_keys=True))


if __name__ == '__main__': main()
