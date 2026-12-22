#!/usr/bin/env python3
"""Release gate G3 (MUNDO-190): atestado ASSINADO que liga candidato, runtime e evidências.

Modelo de ameaça: manifesto, candidate/ e evidence/ são editáveis por quem monta o pacote. Hashes dentro do
manifesto podem ser recalculados junto com evidência adulterada, então NÃO bastam. A integridade vem de uma
assinatura Ed25519 (chave privada fora do repositório, ~/.config/archgti/release-gate-ed25519.pem, 0600) cuja
chave pública está fixada neste arquivo. O atestado cobre: hash canônico do manifesto (plugins, arquivos,
adapters, smoke, migração), hash do mapa final de arquivos de cada plugin, os gate.json dos três perfis,
o runtime qualificado, o ambiente (production|lab) e a validade (not_after).

Uso (assinar):  release_gate.py sign <release-dir> --tree <plugin> --plugin NOME --label ROTULO
O archdeploy chama verify() em preflight e de novo imediatamente antes de publicar. Sem atestado válido: não publica.
"""
import re, argparse, datetime, hashlib, json, os, pathlib, shutil, subprocess, sys, tempfile

HERE = pathlib.Path(__file__).resolve().parent
VQA = HERE.parents[1] / '2026-12-06-archpanel-production/visual-qa'
PROFILES = ('desktop', 'mobile', 'webkit')
MAX_AGE = 86400
PERF_ENFORCED_FROM = '2026-12-19T00:00:00Z'  # attestations issued before this carry no performance evidence (rc.40 and older) and stay verifiable
# rc.40 (release 20261219T010108Z) was signed and deployed after the date above but before the rule existed. Only that exact
# attestation (sha256 of its signed bytes) is exempt; its evidence is never edited or re-signed.
PERF_PRE_ENFORCEMENT = frozenset({'57cc17b224a68b5e01e69369c902a2b886b261920d8ddf17df3a0dea73deb22f'})
PERF = HERE.parents[0] / 'archpanel2/tests/performance.json'  # medição do gate de desempenho do painel (tests/perf.mjs)
KEY_PATH = pathlib.Path(os.path.expanduser('~/.config/archgti/release-gate-ed25519.pem'))
PROD_PUBKEY = """-----BEGIN PUBLIC KEY-----
MCowBQYDK2VwAyEAtMCsJ077hCJZu+X5nP58RRFGMvvOW+R6hxNRaECHV3c=
-----END PUBLIC KEY-----
"""
# Explicit per-plugin qualification policy (MUNDO-190). A plugin absent from QUALIFIABLE cannot be signed: there is NO generic bypass.
# The G3 run hashes only the archgti-panel2 runtime (src/assets/dist/main file), so its gate.json proves nothing about any other plugin.
# Core and every other independently deployed plugin therefore need their own qualification (see DEPLOY.md, "Qualification requirements").
QUALIFIABLE = {'archgti-panel2', 'archgti-mundom-core', 'archgti-conversion-engine', 'archgti-marketing-engine', 'delirevey', 'mundo-m-header', 'account-manager', 'mundo-m-auth-form'}
# Per-plugin policy: gate profiles, where each profile's gate.json lives, and which runtime it must be bound to.
# archgti-mundom-core: storefront Visual QA (archcore-studio/visual-qa, one Chromium run over 14 widths) bound to the core runtime hash
# (src, assets, templates, main file) recorded at the start AND end of the run. No WebKit profile exists for it: that is stated, not hidden.
CORE_VQA = HERE.parents[0] / 'archcore-studio/visual-qa/reports'
POLICY = {
    'archgti-panel2': {'profiles': ('desktop', 'mobile', 'webkit'), 'gate': '{label}-{p}/gate.json', 'tops': ('src', 'assets', 'dist', 'archgti-panel2.php')},
    'archgti-mundom-core': {'profiles': ('chromium',), 'gate': '{label}/gate.json', 'tops': ('src', 'assets', 'templates', 'archgti-mundom-core.php')},
}
# Server-side/storefront plugins without a panel-style visual run (DEPLOY.md "Qualification requirements"): three profiles, each a gate.json produced by
# plugin_gate.py (lint + suites on HPOS, the same suites on CPT, and real-browser flows) and bound to the plugin's own runtime hash.
PLUGIN_GATES = HERE.parents[0] / 'plugin-gates'
SUITE_PROFILES = ('hpos', 'cpt', 'browser')
SUITE_PLUGINS = {'archgti-conversion-engine': (('assets', 'includes'), 'archgti-conversion-engine.php'),
                 'archgti-marketing-engine': (('assets', 'includes'), 'archgti-marketing-engine.php'),
                 'delirevey': (('includes',), 'index.php'),
                 'mundo-m-header': (('assets', 'ui'), 'index.php'),
                 'mundo-m-auth-form': (('assets', 'includes'), 'index.php'),
                 # Account Manager (MUNDO-227..230): the runtime hash covers the RELEASE-CONTRACT tree (tools/release_contract.py output: no tests/evidence/legal/dev files).
                 'account-manager': (('assets', 'connector', 'engine', 'includes', 'ui'), 'custom-account-shortcodes.php')}
for _n, (_dirs, _main) in SUITE_PLUGINS.items():
    POLICY[_n] = {'profiles': SUITE_PROFILES, 'gate': '{label}-{p}/gate.json', 'tops': _dirs + (_main,)}
# Account Manager profiles are produced by account_manager_gate.py: engine (lint PHP 8.2/8.3/8.5 + engine suites + real MariaDB + composer audit + contract verify),
# connector (lab suites on the contract tree, MM_IDENTITY_KEY contract), rollback (persistent schema: activate 2.5.0 over 2.4.2, shadow/promote, Migration::rollback, restore 2.4.2, diff).
POLICY['account-manager'] = {'profiles': ('engine', 'connector', 'rollback'), 'gate': '{label}-{p}/gate.json', 'tops': SUITE_PLUGINS['account-manager'][0] + (SUITE_PLUGINS['account-manager'][1],)}
NOT_YET_QUALIFIABLE_MSG = ('{p}: no qualification policy implemented. The G3 gate qualifies only archgti-panel2; a gate bound to this plugin\'s own runtime hash, '
                           'plus the suites listed in DEPLOY.md "Qualification requirements", must exist before it can be signed. No bypass is available.')
PLUGIN_RUNTIME_TOPS = {'archgti-panel2': ('src', 'assets', 'dist', 'archgti-panel2.php'), 'archgti-mundom-core': ('src', 'assets', 'archgti-mundom-core.php'), **{n: d + (m,) for n, (d, m) in SUITE_PLUGINS.items()}}   # manifest lists only changed files; the runtime hash (incl. templates) binds the rest, and preflight pins the baseline   # exatamente o que RUNTIME_JS lê
# Limite de pacote de produção (MUNDO-190, review14): só o que o WordPress executa ou serve. Lista explícita e fail-closed: qualquer entrada de topo fora dela,
# ou qualquer caminho de desenvolvimento (testes, fixtures, provedores de teste, docs, .vscode), recusa a assinatura. Vale para o mapa FINAL (baseline + mudanças).
DEV_PARTS = {'tests', 'test', '.vscode', 'legal', '__pycache__', 'fixtures', 'fixture', 'node_modules', '.git', '.github'}
DEV_SUFFIXES = ('.log', '.map', '.orig', '.rej', '.bak', '.swp', '.patch')
DOC_SUFFIXES = ('.md', '.txt', '.json', '.png', '.svg')   # documentação legítima do usuário: só dados estáticos, nunca código executável (docs/ e README)
BOUNDARY_TOPS = {'archgti-panel2': ('src', 'assets', 'dist', 'archgti-panel2.php'), 'archgti-mundom-core': ('src', 'assets', 'templates', 'archgti-mundom-core.php'),
                 'account-manager': ('assets', 'connector', 'engine', 'includes', 'ui', 'custom-account-shortcodes.php'),
                 'archgti-conversion-engine': ('assets', 'includes', 'archgti-conversion-engine.php'), 'archgti-marketing-engine': ('assets', 'includes', 'archgti-marketing-engine.php'), 'mundo-m-auth-form': ('assets', 'includes', 'index.php')}
def package_boundary(fm, plugin):
    allowed = BOUNDARY_TOPS.get(plugin)
    if allowed is None: raise SystemExit(f'sem limite de pacote definido para {plugin}')
    for path in fm:
        parts = pathlib.PurePosixPath(path).parts
        if set(parts) & DEV_PARTS or path.lower().endswith(DEV_SUFFIXES) or parts[-1].lower().startswith(('test-', 'test_', 'fixture')):
            raise SystemExit(f'development file in production package: {path}')
        if parts[0] == 'docs' or path == 'README.md':
            if not path.lower().endswith(DOC_SUFFIXES): raise SystemExit(f'executable or unknown file in documentation: {path}')
            continue
        if parts[0] not in allowed: raise SystemExit(f'file outside the production package boundary: {path}')


def stage_package(src, out_root):
    """Copia SOMENTE o limite de produção de <src> para <out_root>/<nome> (sem testes, docs, fixtures nem arquivos de desenvolvimento) e revalida. Devolve o caminho."""
    src = pathlib.Path(src).resolve(); plugin = src.name; allowed = BOUNDARY_TOPS.get(plugin)
    if allowed is None: raise SystemExit(f'sem limite de pacote definido para {plugin}')
    dst = pathlib.Path(out_root).resolve() / plugin
    if dst.exists(): raise SystemExit(f'destino já existe: {dst}')
    for top in tuple(allowed) + tuple(t for t in ('docs', 'README.md') if (src / t).exists()):
        node = src / top
        if node.is_file(): files = [node]
        elif node.is_dir(): files = [f for f in node.rglob('*') if f.is_file()]
        elif top in allowed: raise SystemExit(f'{plugin}: entrada obrigatória ausente: {top}')
        else: continue
        for f in files:
            rel = f.relative_to(src); parts = rel.parts
            if set(parts) & DEV_PARTS or str(rel).lower().endswith(DEV_SUFFIXES) or parts[-1].lower().startswith(('test-', 'test_', 'fixture')): continue
            if (parts[0] == 'docs' or str(rel) == 'README.md') and not str(rel).lower().endswith(DOC_SUFFIXES): continue
            (dst / rel).parent.mkdir(parents=True, exist_ok=True); shutil.copyfile(f, dst / rel)
    package_boundary({str(f.relative_to(dst)): 1 for f in dst.rglob('*') if f.is_file()}, plugin)
    return dst


RUNTIME_JS = r"""const fs=require('fs'),path=require('path'),crypto=require('crypto');const HASH=process.argv[1];
const h=crypto.createHash('sha256');const walk=d=>{for(const e of fs.readdirSync(d,{withFileTypes:true}).sort((a,b)=>a.name.localeCompare(b.name))){const f=path.join(d,e.name);if(e.isDirectory())walk(f);else h.update(path.relative(HASH,f)).update(fs.readFileSync(f))}};
const DIRS=(process.argv[2]||'src,assets,dist').split(',');const MAIN=process.argv[3]||'archgti-panel2.php';for(const d of DIRS)walk(path.join(HASH,d));h.update(fs.readFileSync(path.join(HASH,MAIN)));console.log(h.digest('hex'))"""


def sha(b): return hashlib.sha256(b).hexdigest()
def canon(o): return json.dumps(o, sort_keys=True, separators=(',', ':'), ensure_ascii=False).encode()
def iso(t): return t.strftime('%Y-%m-%dT%H:%M:%SZ')
def parse(s): return datetime.datetime.fromisoformat(s.replace('Z', '+00:00'))
def utcnow(): return datetime.datetime.now(datetime.timezone.utc)


def tree_runtime(tree, dirs='src,assets,dist', main='archgti-panel2.php'):
    return subprocess.run(['node', '-e', RUNTIME_JS, str(tree), dirs, main], check=True, capture_output=True, text=True).stdout.strip()


def core_runtime(tree): return tree_runtime(tree, 'src,assets,templates', 'archgti-mundom-core.php')


def manifest_digest(manifest):
    """Tudo que o deploy executa ou publica, exceto o resumo informativo g3."""
    return sha(canon({k: v for k, v in manifest.items() if k not in ('g3', 'attestation')}))


def filemap(spec):
    """Mapa final de arquivos do plugin depois do deploy (baseline + mudanças)."""
    files = dict(spec['baseline'])
    for rel, h in spec['files'].items():
        if h['after'] is None: files.pop(rel, None)
        else: files[rel] = h['after']
    return files


def filemap_digest(spec): return sha(canon(sorted(filemap(spec).items())))


def _openssl(*args):
    return subprocess.run(['openssl', *args], capture_output=True, text=True)


def _pubkey(lab):
    if not lab: return PROD_PUBKEY
    path = os.environ.get('ARCHDEPLOY_LAB_PUBKEY')
    if not path or not pathlib.Path(path).is_file(): raise ValueError('modo laboratório sem chave pública de laboratório')
    return pathlib.Path(path).read_text()


def lab_mode(): return os.environ.get('ARCHDEPLOY_LAB') == '1'


def validate_report(g, plugin, label, profile, now):
    if plugin not in ('account-manager', 'archgti-panel2', 'archgti-mundom-core'):
        return
    expected = label if plugin == 'archgti-mundom-core' else f'{label}-{profile}'
    if g.get('label') != expected or g.get('pass') is not True or g.get('partial'):
        raise ValueError('incomplete gate or incorrect label')
    if any(type(g.get(k)) is not int or g[k] <= 0 for k in ('routes', 'files')):
        raise ValueError('missing coverage')
    if any(g.get(k) for k in ('errors', 'failures', 'jsErrors', 'httpErrors')) or parse(g['date']) > now:
        raise ValueError('failed or future gate')
    digest = g.get('reports_sha256')
    if not isinstance(digest, str) or len(digest) != 64 or any(c not in '0123456789abcdef' for c in digest):
        raise ValueError('invalid reports digest')
    if plugin == 'account-manager' and (g.get('plugin') != plugin or g.get('profile') != profile):
        raise ValueError('incorrect identity profile')


def collect(label, tree, out_dir, runtime=tree_runtime, max_age=MAX_AGE, vqa=VQA, plugin='archgti-panel2'):
    """Valida os 3 perfis de <label> contra a árvore e copia os gate.json para <out_dir>/evidence."""
    want = runtime(tree); ev = {}
    out = pathlib.Path(out_dir) / 'evidence'; shutil.rmtree(out, ignore_errors=True); out.mkdir(parents=True)
    for p in POLICY[plugin]['profiles']:
        f = pathlib.Path(vqa) / POLICY[plugin]['gate'].format(label=label, p=p)
        if not f.is_file(): raise SystemExit(f'G3 ausente: {f}')
        if (pathlib.Path(vqa) / 'gate.cjs').is_file() and plugin == 'archgti-panel2':
            subprocess.run(['node', str(pathlib.Path(vqa) / 'gate.cjs'), str(f.parent)], check=True, capture_output=True)
        g = json.loads(f.read_text()); g.setdefault('routes', 0); age = (utcnow() - parse(g['date'])).total_seconds()
        if not g.get('pass') or g.get('errors') or g.get('failures'): raise SystemExit(f'G3 {p} reprovado')
        validate_report(g, plugin, label, p, utcnow())
        if age > max_age: raise SystemExit(f'G3 {p} vencido')
        if g['runtime_sha256'] != want: raise SystemExit(f'G3 {p} qualificou outro runtime (candidato {want[:12]} ≠ gate {g["runtime_sha256"][:12]})')
        shutil.copy(f, out / f'{p}.gate.json')
        ev[p] = {'date': g['date'], 'routes': g['routes'], 'files': g['files'], 'reports_sha256': g['reports_sha256'], 'gate_sha256': sha(f.read_bytes())}
    return want, ev


def perf_evidence(perf, tree, label, waiver=None, runtime=None):
    """Gate de desempenho do painel é obrigatório: todas as checagens aprovadas, sobre o dist do candidato. Reprovação só passa com dispensa
    explícita, desta release e destas checagens (aprovada pelo operador), que fica gravada no atestado assinado."""
    f = pathlib.Path(perf)
    if not f.is_file(): raise SystemExit(f'gate de desempenho ausente: {f}')
    d = json.loads(f.read_text())
    want = (runtime or tree_runtime)(tree)  # o MESMO hash de runtime do G3 (src+assets+dist+arquivo principal): PHP que muda o que carrega também invalida a medição
    if d.get('runtime_sha256') != want: raise SystemExit(f'o gate de desempenho mediu outro runtime (medido {str(d.get("runtime_sha256"))[:12]} ≠ candidato {want[:12]})')
    ver = (lambda t: __import__('re').search(r'Version:\s*(\S+)', t).group(1))((pathlib.Path(tree) / 'archgti-panel2.php').read_text())
    if d.get('version') != ver: raise SystemExit(f'o gate de desempenho mediu a versão {d.get("version")}, o candidato é {ver}')
    if (utcnow() - parse(d['at'])).total_seconds() > MAX_AGE: raise SystemExit('gate de desempenho vencido')
    failed = sorted(k for k, v in d['checks'].items() if not v.get('ok'))
    if not failed: return {'sha256': sha(f.read_bytes()), 'failed': [], 'waiver': None}, f
    w = json.loads(pathlib.Path(waiver).read_text()) if waiver else None
    if not w: raise SystemExit('gate de desempenho reprovado (' + ', '.join(failed) + '): sem dispensa explícita desta release')
    if w.get('release_label') != label or sorted(w.get('checks', [])) != failed or not str(w.get('reason', '')).strip() or w.get('operator_approved') is not True:
        raise SystemExit('dispensa inválida: precisa nomear esta release, exatamente as checagens reprovadas, o motivo e operator_approved=true')
    return {'sha256': sha(f.read_bytes()), 'failed': failed, 'waiver': {k: w[k] for k in ('release_label', 'checks', 'reason', 'operator_approved')}}, f


def qualification_evidence(matrix, want):
    """A matriz de capacidades do qualify.sh é obrigatória: completa, sem pendências e do mesmo runtime (MUNDO-190, falha fechada)."""
    f = pathlib.Path(matrix)
    if not f.is_file(): raise SystemExit(f'matriz de qualificação ausente: {f}')
    d = json.loads(f.read_text())
    if d.get('runtime_sha256') != want: raise SystemExit('a matriz de qualificação é de outro runtime')
    crit = str(d.get('critical', '')).split('/')
    if d.get('missing') != [] or not d.get('total') or d.get('done') != d.get('total') or len(crit) != 2 or crit[0] != crit[1]:
        raise SystemExit(f'qualificação incompleta: {d.get("done")}/{d.get("total")}, críticas {d.get("critical")}, pendentes {d.get("missing")}')
    return {'sha256': sha(f.read_bytes())}, f


def _tree_filemap(tree, tops):
    tree = pathlib.Path(tree)
    return {str(p.relative_to(tree)): sha(p.read_bytes()) for t in tops for p in ([tree / t] if (tree / t).is_file() else (tree / t).rglob('*')) if p.is_file()}


def core_release_markers(tree):
    """CSS/JS do Core levam a release gravada à mão (MUNDO-234); fora de sincronia, o deploy só falharia depois de trocar os arquivos."""
    tree = pathlib.Path(tree); main = (tree / 'archgti-mundom-core.php')
    if not main.is_file(): return
    m = re.search(r"ARCHGTI_MUNDOM_VERSION'\s*,\s*'([^']+)'", main.read_text())
    for rel, rx in (('assets/frontend/commerce.css', r'--agm-release:\s*"([^"]*)"'), ('assets/frontend/commerce.js', r'agmRelease="([^"]*)"')):
        f = tree / rel
        if not m or not f.is_file(): continue
        got = re.search(rx, f.read_text())
        if not got or got.group(1) != m.group(1): raise SystemExit(f'marcador de release de {rel} ({got and got.group(1)}) difere da versão do Core ({m.group(1)})')


def sign(manifest, rel_dir, plugin, tree, label, environment='production', key=None, issued_at=None, runtime=None, vqa=None, validity=MAX_AGE, required_tops=None, perf=None, waiver=None):
    """Recusa assinar se: plugin não é o único do manifesto, árvore real ≠ mapa do manifesto, G3 reprovado/vencido/de outro runtime."""
    if environment not in ('production', 'lab'): raise SystemExit('ambiente inválido')
    if runtime is None: runtime = core_runtime if plugin == 'archgti-mundom-core' else (lambda t, _p=plugin: tree_runtime(t, ','.join(SUITE_PLUGINS[_p][0]), SUITE_PLUGINS[_p][1])) if plugin in SUITE_PLUGINS else tree_runtime
    if vqa is None: vqa = CORE_VQA if plugin == 'archgti-mundom-core' else PLUGIN_GATES if plugin in SUITE_PLUGINS else VQA
    if plugin not in POLICY and environment == 'lab': POLICY.setdefault(plugin, POLICY['archgti-panel2'])
    if environment == 'production' and plugin not in QUALIFIABLE: raise SystemExit(NOT_YET_QUALIFIABLE_MSG.format(p=plugin))
    if set(manifest['plugins']) != {plugin}: raise SystemExit(f'o G3 cobre somente {plugin}; manifesto contém {sorted(manifest["plugins"])}')
    fm = filemap(manifest['plugins'][plugin])
    if environment == 'production': package_boundary(fm, plugin)
    tops = {k.split('/')[0] for k in fm}
    required = PLUGIN_RUNTIME_TOPS.get(plugin, ()) if required_tops is None else required_tops
    if set(required) - tops: raise SystemExit('o manifesto não cobre o que o G3 qualificou: ' + ', '.join(sorted(set(required) - tops)))
    real = _tree_filemap(tree, sorted(tops))
    if real != fm: raise SystemExit('árvore do candidato difere do mapa de arquivos do manifesto: ' + ', '.join(sorted(set(real) ^ set(fm) | {k for k in fm if k in real and real[k] != fm[k]})[:6]))
    if plugin == 'archgti-mundom-core' and environment == 'production': core_release_markers(tree)
    want, ev = collect(label, tree, rel_dir, runtime=runtime, vqa=vqa, plugin=plugin)
    perf_ev = None
    if environment == 'production' and plugin == 'archgti-panel2':
        perf_ev, perf_file = perf_evidence(perf or PERF, tree, label, waiver, runtime=runtime); shutil.copy(perf_file, pathlib.Path(rel_dir) / 'evidence' / 'performance.json')
        qual_ev, qual_file = qualification_evidence(pathlib.Path(perf or PERF).parent / 'matrix.json', want); shutil.copy(qual_file, pathlib.Path(rel_dir) / 'evidence' / 'matrix.json')
    issued = issued_at or utcnow()
    oldest = min(parse(e['date']) for e in ev.values())
    body = {'v': 1, 'environment': environment, 'release': manifest['release'], 'issued_at': iso(issued),
            'not_after': iso(min(issued + datetime.timedelta(seconds=validity), oldest + datetime.timedelta(seconds=MAX_AGE))),
            'manifest_sha256': manifest_digest(manifest), 'plugins': {plugin: filemap_digest(manifest['plugins'][plugin])},
            'g3': {'plugin': plugin, 'label': label, 'runtime_sha256': want, 'profiles': ev}}
    if perf_ev: body['perf'] = perf_ev; body['qualification'] = qual_ev
    evdir = pathlib.Path(rel_dir) / 'evidence'
    data = canon(body)
    (evdir / 'attestation.json').write_bytes(data)
    with tempfile.TemporaryDirectory() as t:
        r = _openssl('pkeyutl', '-sign', '-inkey', str(key or KEY_PATH), '-rawin', '-in', str(evdir / 'attestation.json'), '-out', str(pathlib.Path(t) / 's'))
        if r.returncode: raise SystemExit('falha ao assinar: ' + r.stderr.strip()[:200])
        (evdir / 'attestation.sig').write_bytes((pathlib.Path(t) / 's').read_bytes())
    return {'attestation_sha256': sha(data), 'environment': environment, 'not_after': body['not_after'], 'runtime_sha256': want}


def verify(manifest, rel_dir, now=None):
    """Levanta ValueError se faltar ou divergir qualquer elo. Sem parâmetro que relaxe a verificação."""
    now = now or utcnow(); lab = lab_mode(); evdir = pathlib.Path(rel_dir) / 'evidence'
    att_f, sig_f = evdir / 'attestation.json', evdir / 'attestation.sig'
    if not att_f.is_file() or not sig_f.is_file(): raise ValueError('atestado G3 assinado ausente')
    data = att_f.read_bytes()
    with tempfile.TemporaryDirectory() as t:
        pub = pathlib.Path(t) / 'pub.pem'; pub.write_text(_pubkey(lab))
        r = _openssl('pkeyutl', '-verify', '-pubin', '-inkey', str(pub), '-rawin', '-in', str(att_f), '-sigfile', str(sig_f))
    if r.returncode: raise ValueError('assinatura do atestado G3 inválida')
    try: a = json.loads(data)
    except ValueError: raise ValueError('atestado G3 ilegível')
    if data != canon(a): raise ValueError('atestado G3 fora da forma canônica')
    if a.get('v') != 1: raise ValueError('versão de atestado desconhecida')
    if a.get('environment') != ('lab' if lab else 'production'): raise ValueError(f'atestado de ambiente "{a.get("environment")}" não vale aqui')
    if a['release'] != manifest.get('release'): raise ValueError('atestado de outra release')
    if now > parse(a['not_after']): raise ValueError('atestado G3 vencido')
    if parse(a['issued_at']) > now + datetime.timedelta(minutes=5): raise ValueError('atestado G3 emitido no futuro')
    if a['manifest_sha256'] != manifest_digest(manifest): raise ValueError('manifesto alterado depois da homologação')
    if set(manifest['plugins']) != set(a['plugins']) or set(a['plugins']) != {a['g3']['plugin']}: raise ValueError('plugins do manifesto não são os homologados')
    for name, digest in a['plugins'].items():
        if filemap_digest(manifest['plugins'][name]) != digest: raise ValueError(f'arquivos de {name} diferem do homologado')
    g3 = a['g3']
    profiles = POLICY.get(g3['plugin'], POLICY['archgti-panel2'])['profiles']
    if set(g3['profiles']) != set(profiles): raise ValueError('perfis G3 incompletos')
    for p in profiles:
        f = evdir / f'{p}.gate.json'
        if not f.is_file(): raise ValueError(f'G3 {p} ausente')
        raw = f.read_bytes()
        if sha(raw) != g3['profiles'][p]['gate_sha256']: raise ValueError(f'G3 {p} adulterado')
        g = json.loads(raw)
        validate_report(g, g3['plugin'], g3['label'], p, now)
        if not g.get('pass') or g.get('errors') or g.get('failures') or not g.get('routes'): raise ValueError(f'G3 {p} reprovado')
        if g['runtime_sha256'] != g3['runtime_sha256']: raise ValueError(f'G3 {p} não corresponde ao runtime homologado')
        if (now - parse(g['date'])).total_seconds() > MAX_AGE: raise ValueError(f'G3 {p} vencido')
    if g3['plugin'] == 'archgti-panel2' and a['environment'] == 'production' and parse(a['issued_at']) >= parse(PERF_ENFORCED_FROM) and sha(data) not in PERF_PRE_ENFORCEMENT:
        pe = a.get('perf'); pf = evdir / 'performance.json'
        if not pe or not pf.is_file(): raise ValueError('evidência do gate de desempenho ausente')
        if sha(pf.read_bytes()) != pe['sha256']: raise ValueError('gate de desempenho adulterado')
        failed = sorted(k for k, v in json.loads(pf.read_bytes())['checks'].items() if not v.get('ok'))
        if failed != sorted(pe['failed']): raise ValueError('gate de desempenho divergente do atestado')
        if failed and not (pe['waiver'] and sorted(pe['waiver']['checks']) == failed and pe['waiver']['operator_approved'] is True): raise ValueError('gate de desempenho reprovado sem dispensa assinada')
    return a


def main(argv=None):
    ap = argparse.ArgumentParser(); sub = ap.add_subparsers(dest='cmd', required=True)
    s = sub.add_parser('sign'); s.add_argument('release'); s.add_argument('--plugin', required=True); s.add_argument('--tree', required=True)
    s.add_argument('--label', required=True); s.add_argument('--environment', default='production'); s.add_argument('--key')
    s.add_argument('--perf'); s.add_argument('--waiver', help='JSON de dispensa explícita desta release (release_label, checks, reason, operator_approved)')
    v = sub.add_parser('verify'); v.add_argument('release')
    r = sub.add_parser('runtime'); r.add_argument('tree')  # hash de runtime que o G3 e o gate de desempenho gravam
    a = ap.parse_args(argv)
    if a.cmd == 'runtime': print(tree_runtime(a.tree)); return 0
    rel = pathlib.Path(a.release); m = json.loads((rel / 'manifest.json').read_text())
    if a.cmd == 'sign':
        info = sign(m, rel, a.plugin, a.tree, a.label, a.environment, a.key, perf=a.perf, waiver=a.waiver); m['g3'] = info
        (rel / 'manifest.json').write_text(json.dumps(m, indent=1)); print(json.dumps(info))
    else:
        try: print(json.dumps(verify(m, rel)['not_after']))
        except ValueError as e: print('RECUSADO:', e); return 1
    return 0


if __name__ == '__main__':
    sys.exit(main())
