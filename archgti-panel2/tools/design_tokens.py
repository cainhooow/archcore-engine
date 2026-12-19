#!/usr/bin/env python3
"""Framework-independent design tokens shared by ArchPanel (React/Tailwind/Base UI) and Studio (native CSS).
`design/tokens.json` is the source; `--check` verifies both CSS targets carry exactly the same values (no visual change, contract test);
`--write` regenerates the :root blocks. Token name maps differ per target (panel: surface-2/accent-text; studio: soft/on)."""
import json, pathlib, re, sys
ROOT = pathlib.Path(__file__).resolve().parent.parent
SRC = json.loads((ROOT / 'design/tokens.json').read_text())
TARGETS = {'panel': pathlib.Path(__import__('os').environ.get('PANEL_TOKENS', ROOT / 'web/src/ui/tokens.css')), 'studio': ROOT / 'assets/archcore-editor.css'}
def block(css, sel):
    m = re.search(re.escape(sel) + r'\{([^}]*)\}', css)
    return {k.strip(): v.strip() for k, v in (p.split(':', 1) for p in (m.group(1).split(';') if m else []) if p.strip().startswith('--'))}
def check():
    bad = []
    for name, path in TARGETS.items():
        css = path.read_text()
        for theme, sel in (('light', ':root'), ('dark', ':root[data-theme=dark]')):
            have = block(css, sel)
            for token, spec in SRC['tokens'].items():
                var = spec.get('names', {}).get(name)
                if var is None: continue
                want = spec.get(theme, spec.get('value'))
                if theme == 'dark' and 'dark' not in spec and have.get(var) is None: continue  # theme-neutral token lives only in :root
                if have.get(var) != want: bad.append(f'{name}:{theme}:{var} = {have.get(var)!r}, token {token} wants {want!r}')
    return bad
if __name__ == '__main__':
    bad = check()
    print('\n'.join(bad) or 'tokens in sync'); sys.exit(1 if bad else 0)
