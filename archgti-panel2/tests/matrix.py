#!/usr/bin/env python3
"""Calcula a cobertura a partir das evidências, pela regra congelada, e grava CAPABILITY-MATRIX.md."""
import json, pathlib
root = pathlib.Path(__file__).resolve().parent.parent
ev = root.parent / '.codex-work/cro-claude/archpanel2'
matrix = json.loads((root / 'docs/capabilities.json').read_text())
def load(name):
    p = ev / 'tests' / name
    return json.loads(p.read_text())['results'] if p.exists() else []
def passed(*files):
    ok, bad = set(), set()
    for f in files:
        for r in load(f):
            for i in r.get('ids') or [r.get('id')]:
                (ok if r['ok'] else bad).add(i)
    return ok - bad
api = passed('api.json', 'routing.json', 'updates.json', 'compat.json')
ui = passed('browser.json', 'updates.json', 'compat.json')
cpt_api, cpt_ui = passed('cpt/api.json'), passed('cpt/browser.json')
full = lambda f: bool(load(f)) and all(r['ok'] for r in load(f))
mode = (ev / 'tests/storage.json')
storage = json.loads(mode.read_text()) if mode.exists() else {}
qual = {
    'Q01': storage.get('hpos') == 'HPOS' and full('api.json') and full('browser.json'),
    'Q02': storage.get('cpt') == 'CPT' and full('cpt/api.json') and full('cpt/browser.json'),
    'Q03': full('performance.json'), 'Q04': full('rollback.json'),
}
frontend_only = {'F02', 'F04', 'F07', 'F08', 'F09'}  # sem backend próprio
rows, done, missing = [], 0, []
for c in matrix['capabilities']:
    i = c['id']
    a = '—' if i in frontend_only else ('sim' if i in api else 'não')
    b = 'sim' if i in ui else 'não'
    if i in qual: a, b, ok = '—', '—', qual[i]
    else: ok = b == 'sim' and a != 'não'
    done += ok
    if not ok: missing.append(c)
    rows.append((c['area'], i, c['name'], 'sim' if c.get('critical') else '', a, b, 'Concluída' if ok else '**Pendente**'))
total = len(rows)
critical = [c['id'] for c in matrix['capabilities'] if c.get('critical')]
crit_ok = len([i for i in critical if i not in {m['id'] for m in missing}])
pct = done * 100 / total
areas = {}
for r in rows:
    d = areas.setdefault(r[0], [0, 0]); d[0] += r[6] == 'Concluída'; d[1] += 1
out = ['# ArchPanel 2.0 — Matriz de capacidades', '', f'Matriz congelada em {matrix["frozen"]}, antes da implementação. {matrix["rule"]} A captura e inspeção visual estão em `screenshots/`.', '',
    f'**Resultado medido: {done} de {total} ({pct:.1f}%).** Meta: 80% (≥ {-(-total * 8 // 10)}). Críticas: {crit_ok} de {len(critical)}.', '',
    'Esta é a qualificação do próprio implementador em laboratório. Não é aceite independente, nem teste em aparelho físico ou com leitor de tela.', '',
    '## Por área', '', '| Área | Concluídas |', '|---|---|'] + [f'| {k} | {v[0]}/{v[1]} |' for k, v in areas.items()]
out += ['', '## Pendentes', ''] + [f'- **{m["id"]}** {m["name"]}' for m in missing]
out += ['', '## Detalhe', '', '| ID | Área | Capacidade | Crítica | API | Navegador | Situação |', '|---|---|---|---|---|---|---|'] + [f'| {r[1]} | {r[0]} | {r[2]} | {r[3]} | {r[4]} | {r[5]} | {r[6]} |' for r in rows]
(ev / 'CAPABILITY-MATRIX.md').write_text('\n'.join(out) + '\n')
summary = {'done': done, 'total': total, 'percent': round(pct, 1), 'critical': f'{crit_ok}/{len(critical)}', 'missing': [m['id'] for m in missing]}
perf_file = ev / 'tests/performance.json'
if perf_file.is_file(): summary['runtime_sha256'] = json.loads(perf_file.read_text()).get('runtime_sha256')  # liga a matriz ao runtime que o assinador exige
verdict = ev / 'tests/verdict.json'
pending = json.loads(verdict.read_text())['pending'] if verdict.is_file() else ['agendador não executado']
(ev / 'tests/matrix.json').unlink(missing_ok=True)
if pending:
    print('REPROVADO: suítes sem evidência válida:', ', '.join(pending)); raise SystemExit(1)
(ev / 'tests/matrix.json').write_text(json.dumps(summary, indent=1))
print(summary)
# MUNDO-190: capacidade crítica sem prova reprova a qualificação (falha fechada).
if crit_ok < len(critical):
    print('REPROVADO: críticas pendentes:', ', '.join(i for i in summary['missing'] if i in critical)); raise SystemExit(1)
