#!/usr/bin/env python3
"""Canonical third-party (vendor) plugin release record (MUNDO-46). Third-party plugins are not signable by release_gate, so each update
carries its own evidence chain, verified fail-closed before any production change:

  provenance -> sbom -> advisories -> compat (lab report) -> migration/rollback -> operator approval -> [deploy] -> inventory -> acceptance

  vendor_release.py collect <slug> <version> --zip Z --lab-report R [--advisories A.json] [--out DIR]   build/refresh record.json
  vendor_release.py verify  <record.json> [--stage deploy|accepted]                                     exit 1 + reason if any link is missing/unsound
  vendor_release.py approve <record.json> --by NAME                                                      operator approval (release-specific)

Never edits the vendor package. Advisory applicability is explicit per advisory (applies/not-applicable/accepted-residual + rationale)."""
import argparse, datetime, hashlib, json, pathlib, re, sys, zipfile

PROD_PHP, PROD_WP = '8.5.14', '7.2'
REQUIRED_SMOKE = ('baseline_ok', 'upgrade_ok', 'rollback_ok')


def sha(b): return hashlib.sha256(b).hexdigest()
def now(): return datetime.datetime.now(datetime.timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ')


def inspect_zip(path, slug):
    z = zipfile.ZipFile(path); names = [n for n in z.namelist() if not n.endswith('/')]
    root = names[0].split('/')[0]
    if root != slug: raise SystemExit(f'pacote com raiz {root!r}, esperado {slug!r}')
    header = {}
    for n in names:
        if n.count('/') == 1 and n.endswith('.php'):
            m = re.search(r'^\s*\*?\s*Version:\s*(\S+)', z.read(n).decode(errors='replace')[:4000], re.M)
            if m: header = {'file': n.split('/')[1], 'version': m.group(1)}; break
    comps = []
    for n in names:
        if n.endswith('vendor/composer/installed.json'):
            d = json.loads(z.read(n)); pk = d['packages'] if isinstance(d, dict) else d; dev = set(d.get('dev-package-names', [])) if isinstance(d, dict) else set()
            comps += [{'tree': n.rsplit('/vendor/', 1)[0], 'name': p['name'], 'version': p['version'], 'dev': p['name'] in dev} for p in pk]
    fm = {n: sha(z.read(n)) for n in sorted(names)}
    return header, comps, sha(json.dumps(fm, sort_keys=True).encode()), len(names)


def relative_filemap(path, slug):
    """{relative path inside the plugin folder: sha256}: the same view vendor_deploy takes of an installed plugin directory."""
    z = zipfile.ZipFile(path)
    return {n.split('/', 1)[1]: sha(z.read(n)) for n in z.namelist() if not n.endswith('/') and '/' in n}


def collect(slug, version, zip_path, lab_report, advisories=None, previous=None, official=None, decisions=None, baseline_zip=None):
    zp = pathlib.Path(zip_path); header, comps, fmd, nfiles = inspect_zip(zp, slug)
    lab = json.loads(pathlib.Path(lab_report).read_text()); tgt = next((v for k, v in lab['targets'].items() if k == slug), None)
    rec = {'format': 'archgti-vendor-release/1', 'slug': slug, 'version': version, 'collected_at': now(),
           'provenance': {'source': f'https://downloads.wordpress.org/plugin/{slug}.{version}.zip', 'zip_sha256': sha(zp.read_bytes()), 'files': nfiles, 'filemap_sha256': fmd, 'header': header,
                          'official_sha256': sha(pathlib.Path(official).read_bytes()) if official else None},
           'sbom': {'components': comps, 'runtime_components': sum(1 for c in comps if not c['dev']), 'dev_components_shipped': sum(1 for c in comps if c['dev'])},
           'advisories': advisories or [],
           'migration_decisions': decisions or {},
           'compat': None, 'approval': None, 'deploy': None, 'acceptance': None}
    if tgt:
        rec['compat'] = {'lab_report_sha256': sha(pathlib.Path(lab_report).read_bytes()), 'profile': lab['lab'].get('profile'), 'php': lab['lab']['php'], 'wp': lab['wp'], 'orders_storage': tgt.get('orders_storage_actual') or 'unrecorded',
                         'from': tgt['from'], 'to': tgt['to'], **{k: tgt[k] for k in REQUIRED_SMOKE}, 'tables_added': tgt['tables_added'], 'tables_left_after_rollback': tgt['after_rollback_tables_extra_vs_baseline'],
                         'options_added': len(tgt['options_added']), **({'from_filemap': relative_filemap(baseline_zip, slug), 'from_filemap_sha256': sha(json.dumps(relative_filemap(baseline_zip, slug), sort_keys=True).encode())} if baseline_zip else {}), 'php_fatal': bool(tgt['php_fatal_lines_in_log'].strip())}
    if previous: rec['approval'] = previous.get('approval') if previous.get('provenance', {}).get('zip_sha256') == rec['provenance']['zip_sha256'] else None
    return rec


def problems(rec, stage='deploy'):
    p = []; pr = rec.get('provenance') or {}
    if rec.get('format') != 'archgti-vendor-release/1': p.append('formato desconhecido')
    if not re.fullmatch(r'[0-9a-f]{64}', pr.get('zip_sha256', '')): p.append('procedência: sha256 do pacote ausente')
    if (pr.get('header') or {}).get('version') != rec.get('version'): p.append(f'procedência: cabeçalho do pacote {pr.get("header")} ≠ versão {rec.get("version")}')
    if pr.get('official_sha256') != pr.get('zip_sha256'): p.append('procedência: pacote não confere com download novo de downloads.wordpress.org')
    if not str(pr.get('source', '')).startswith('https://downloads.wordpress.org/') and not rec.get('provenance', {}).get('official_source_note'): p.append('procedência: origem não oficial sem justificativa')
    if rec.get('sbom') is None: p.append('SBOM ausente')
    for a in rec.get('advisories') or []:
        if a.get('applicability') not in ('not-applicable', 'applies-fixed-by-update', 'unresolved-pending-operator', 'accepted-residual') or not str(a.get('rationale', '')).strip(): p.append(f'advisory {a.get("id")} sem classificação/justificativa')
        if a.get('applicability') == 'accepted-residual' and not ((a.get('acceptance') or {}).get('by') and (a.get('acceptance') or {}).get('at') and (a.get('acceptance') or {}).get('advisory') == a.get('id')):
            p.append(f'advisory {a.get("id")}: aceite de risco exige by/at/advisory do operador (nunca presumido)')
        if a.get('applicability') == 'unresolved-pending-operator' and stage in ('deploy', 'accepted') and not (rec.get('approval') or {}).get('acknowledges_unresolved'):
            p.append(f'advisory {a.get("id")} sem correção por atualização: a aprovação do operador precisa reconhecê-lo explicitamente (approve --ack-unresolved)')
    c = rec.get('compat')
    if not c: p.append('qualificação de compatibilidade ausente')
    else:
        for k in REQUIRED_SMOKE:
            if c.get(k) is not True: p.append(f'compatibilidade: {k} não passou')
        if c.get('php_fatal'): p.append('compatibilidade: fatal de PHP no log do laboratório')
        undecided = [t for t in c.get('tables_left_after_rollback', []) if not str((rec.get('migration_decisions') or {}).get(t, '')).strip()]
        if undecided: p.append('migração: tabelas remanescentes após rollback exigem decisão explícita ' + ','.join(undecided))
        if c.get('profile') != 'prod85' or not str(c.get('php', '')).startswith('PHP ' + PROD_PHP) or str(c.get('wp')) != PROD_WP: p.append(f'paridade: laboratório não é PHP {PROD_PHP}/WP {PROD_WP} (profile {c.get("profile")})')
        if c.get('to') != f'{rec["slug"]}.{rec["version"]}': p.append('compatibilidade: o laboratório testou outra versão')
    if stage in ('deploy', 'accepted') and c and not c.get('from_filemap_sha256'): p.append('compatibilidade: sem impressão digital oficial do baseline (collect --baseline-zip)')
    ap = rec.get('approval')
    if stage in ('deploy', 'accepted') and not (ap and ap.get('by') and ap.get('zip_sha256') == pr.get('zip_sha256')): p.append('aprovação do operador ausente ou de outro pacote')
    if stage == 'accepted':
        d, a = rec.get('deploy'), rec.get('acceptance')
        if not d or d.get('inventory_after') is not True or d.get('version_live') != rec.get('version'): p.append('implantação/inventário pós-deploy não comprovados')
        if not a or not a.get('checks') or not all(a['checks'].values()): p.append('aceite pós-deploy ausente ou com falha')
    return p


def main(argv=None):
    ap = argparse.ArgumentParser(); sub = ap.add_subparsers(dest='cmd', required=True)
    c = sub.add_parser('collect'); c.add_argument('slug'); c.add_argument('version'); c.add_argument('--zip', required=True); c.add_argument('--lab-report', required=True); c.add_argument('--advisories'); c.add_argument('--baseline-zip', help='zip OFICIAL da versão instalada em produção (baseline testado)'); c.add_argument('--decisions', help='JSON {tabela: decisão} para tabelas que ficam após rollback'); c.add_argument('--official', required=True, help='download recente de downloads.wordpress.org para comparar o sha256'); c.add_argument('--out', required=True)
    v = sub.add_parser('verify'); v.add_argument('record'); v.add_argument('--stage', default='deploy', choices=('compat', 'deploy', 'accepted'))
    a = sub.add_parser('approve'); a.add_argument('record'); a.add_argument('--by', required=True); a.add_argument('--ack-unresolved', action='store_true', help='o operador reconhece advisories sem correção por atualização (não é aceite de risco)')
    x = ap.parse_args(argv)
    if x.cmd == 'collect':
        out = pathlib.Path(x.out); out.mkdir(parents=True, exist_ok=True); f = out / f'{x.slug}-{x.version}.json'
        prev = json.loads(f.read_text()) if f.is_file() else None
        rec = collect(x.slug, x.version, x.zip, x.lab_report, json.loads(pathlib.Path(x.advisories).read_text()) if x.advisories else (prev or {}).get('advisories'), prev, x.official, json.loads(pathlib.Path(x.decisions).read_text()) if x.decisions else (prev or {}).get('migration_decisions'), x.baseline_zip)
        f.write_text(json.dumps(rec, indent=1)); print(f); return 0
    f = pathlib.Path(x.record); rec = json.loads(f.read_text())
    if x.cmd == 'approve':
        rec['approval'] = {'by': x.by, 'at': now(), 'zip_sha256': rec['provenance']['zip_sha256'], 'scope': f'{rec["slug"]} {rec["version"]} somente (um por vez)', 'acknowledges_unresolved': bool(x.ack_unresolved)}
        f.write_text(json.dumps(rec, indent=1)); print('aprovado', rec['slug'], rec['version']); return 0
    pr = problems(rec, 'deploy' if x.stage == 'compat' else x.stage) if x.stage != 'compat' else [q for q in problems(rec, 'compat')]
    if pr: print('RECUSADO:\n - ' + '\n - '.join(pr)); return 1
    print('OK', rec['slug'], rec['version'], x.stage); return 0


if __name__ == '__main__':
    sys.exit(main())
