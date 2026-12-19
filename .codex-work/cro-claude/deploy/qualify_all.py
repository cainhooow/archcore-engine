#!/usr/bin/env python3
"""Qualificação canônica numa só linha de comando (MUNDO-190). Estende o pipeline existente (qa.sh, qualify.sh, labs, gates); não o substitui.
  qualify_all.py preflight --root <raiz-do-candidato>
  qualify_all.py run       --root <raiz> [--stages a,b] [--id EXEC] [--force]
  qualify_all.py ready     --root <raiz>      (todas as evidências vigentes? imprime JSON, exit 1 se não)
  qualify_all.py cleanup   --root <raiz> --id EXEC
Regras: um ID de execução, logs estruturados (events.jsonl), um estágio só vale com rc==0 E asserções reais >= mínimo E zero falhas; evidência reutilizável SOMENTE com a mesma
impressão digital (manifesto + executores + entradas + fixtures); qualquer mudança nas entradas invalida o estágio. Caminhos derivados da raiz; contêineres com namespace da execução."""
import argparse, glob, hashlib, json, os, pathlib, re, signal, subprocess, sys, time

HERE = pathlib.Path(__file__).resolve().parent
sys.path.insert(0, str(HERE))
MANIFEST_REL = 'plugins/.codex-work/cro-claude/qualification/lab-manifest.json'


def sha(b): return hashlib.sha256(b).hexdigest()


def load_manifest(root):
    p = root / MANIFEST_REL
    if not p.is_file(): raise SystemExit(f'manifesto ausente: {p}')
    m = json.loads(p.read_text())
    if m.get('version') != 1: raise SystemExit('versão de manifesto não suportada')
    return m, sha(p.read_bytes())


def header_version(path):
    t = path.read_text(errors='replace')[:6000]
    for pat in (r'^\s*\*?\s*Version:\s*([^\s]+)', r"define\(\s*'[A-Z0-9_]*VERSION'\s*,\s*'([^']+)'"):
        m = re.search(pat, t, re.M)
        if m: return m.group(1)
    return None


def vkey(v): return [int(x) if x.isdigit() else x for x in re.split(r'[.\-+]', v or '0')]


def docker(*a, check=False):
    return subprocess.run(['docker', *a], capture_output=True, text=True, check=check)


def preflight(root, manifest, ns=None):
    """Lista de problemas (vazia = ok). Nunca inicia nada."""
    errs, info = [], {}
    plugins = root / 'plugins'
    if not plugins.is_dir(): return [f'raiz do candidato sem plugins/: {root}'], info
    for slug, main in manifest['candidate_plugins'].items():
        f = next((d / slug / main for d in [plugins, *plugins.parents] if (d / slug / main).is_file()), plugins / slug / main)
        if not f.is_file(): errs.append(f'plugin do candidato ausente: {slug}/{main}')
        else: info[slug] = header_version(f)
    for slug, main in manifest['required_plugins'].items():
        f = next((d / slug / main for d in [plugins, *plugins.parents] if (d / slug / main).is_file()), plugins / slug / main)
        if not f.is_file(): errs.append(f'dependência ausente ou caminho incorreto: {slug}/{main}')
        elif slug == 'woocommerce':
            v = header_version(f); info['woocommerce'] = v
            if vkey(v) < vkey(manifest['woocommerce_min']): errs.append(f'WooCommerce {v} < {manifest["woocommerce_min"]}')
    fx = root / 'plugins/.codex-work/cro-claude' / manifest['fixtures']['storefront']
    for name in manifest['fixture_files']:
        if not (fx / name).is_file(): errs.append(f'fixture incompleta: {name}')
    for rel in manifest.get('required_files', []):
        if not (root / rel).is_file(): errs.append(f'arquivo obrigatório ausente: {rel}')
    sums = fx / 'bundle/SHA256SUMS'
    if sums.is_file():
        for line in sums.read_text().splitlines():
            digest, name = line.split(None, 1); f = fx / 'bundle' / name.strip().lstrip('*')
            if not f.is_file() or sha(f.read_bytes()) != digest: errs.append(f'bundle adulterado ou ausente: {name.strip()}')
    # executores com caminho fixo (laboratório de outro candidato ou do repositório) invalidam a execução
    qa = root / 'plugins/.codex-work/2026-12-06-archpanel-production/visual-qa'
    for f in list(qa.glob('*.sh')) + list((root / 'plugins/.codex-work/cro-claude/qualification').rglob('*.sh')):
        t = f.read_text(errors='replace')
        pat = r'/\.codex-work/(final\d|2026-12-\d\d-[a-z0-9-]+/visual-qa)|mm-f\d' + ('' if 'qualification' in f.parts else '|mm-acs')
        if re.search(pat, t) and f.name != 'qa.sh':
            errs.append(f'caminho/nome de laboratório fixo em {f.relative_to(root)}')
    # instantâneo do G3 coerente com a árvore do candidato
    from release_gate import tree_runtime, core_runtime
    snap = root / 'plugins/.codex-work/qa-snapshot'
    if snap.is_dir():
        for slug, fn in (('archgti-panel2', lambda t: tree_runtime(t)), ('archgti-mundom-core', core_runtime)):
            if (snap / slug).is_dir() and (plugins / slug).is_dir():
                try: a, b = fn(snap / slug), fn(plugins / slug)
                except Exception: errs.append(f'instantâneo ou candidato ilegível: {slug}'); continue
                if a != b: errs.append(f'instantâneo velho: {slug} (snapshot {a[:12]} != candidato {b[:12]})')
    else: errs.append('instantâneo do QA ausente (rode snapshot.sh)')
    for img in manifest['images'].values():
        if docker('image', 'inspect', img).returncode: errs.append(f'imagem Docker ausente: {img}')
    # navegadores do laboratório (Chromium + WebKit, Playwright fixado); sem dispensa
    import browser_env
    errs += ['navegadores: ' + e for e in browser_env.check()]
    if ns:
        names = docker('ps', '-a', '--format', '{{.Names}}').stdout.split() + docker('network', 'ls', '--format', '{{.Name}}').stdout.split()
        clash = [n for n in names if n.startswith(ns + '-') or n == ns]
        if clash: errs.append('contêiner/rede em conflito com o namespace ' + ns + ': ' + ', '.join(clash[:3]))
    return errs, info


def fingerprint(root, manifest, mhash, stage, info):
    h = hashlib.sha256(); h.update(mhash.encode()); h.update(json.dumps(stage, sort_keys=True).encode())
    for r in manifest['runners']:
        p = root / 'plugins/.codex-work' / r
        p = p if p.is_file() else root / r
        h.update(r.encode()); h.update(sha(p.read_bytes()).encode() if p.is_file() else b'-')
    files = set()
    for pat in stage.get('inputs', []):
        for base in (root,):
            files.update(pathlib.Path(x) for x in glob.glob(str(base / pat), recursive=True) if os.path.isfile(x))
    for f in sorted(files): h.update(str(f.relative_to(root)).encode()); h.update(sha(f.read_bytes()).encode())
    if stage.get('fixtures'):
        fx = root / 'plugins/.codex-work/cro-claude' / manifest['fixtures']['storefront']
        for name in manifest['fixture_files']:
            if (fx / name).is_file(): h.update(sha((fx / name).read_bytes()).encode())
    return h.hexdigest()


COUNT = [(re.compile(r'^OK (\d+) ', re.M), lambda m: int(m.group(1))), (re.compile(r'^PASS\b', re.M), lambda m: 1), (re.compile(r'"passed":\s*(\d+)'), lambda m: int(m.group(1))),
         (re.compile(r'^Ran (\d+) tests?', re.M), lambda m: int(m.group(1))), (re.compile(r'^ASSERT routes=(\d+) files=(\d+)', re.M), lambda m: int(m.group(2))),
         (re.compile(r'^FIXTURE .*"passed":(\d+)', re.M), lambda m: int(m.group(1)))]
FAIL = [re.compile(r'^FAIL\b', re.M), re.compile(r'^falhas: [1-9]', re.M), re.compile(r'^FAILED', re.M), re.compile(r'(\d+) de \d+ falharam', re.M),
        re.compile(r'^ASSERT .*failures=[1-9]', re.M), re.compile(r'^ASSERT .*(js|http)=[1-9]', re.M)]


def parse(text):
    n = sum(f(m) for rx, f in COUNT for m in rx.finditer(text))
    bad = sum(len(rx.findall(text)) for rx in FAIL)
    return n, bad


def load_evidence(path, stage):
    """Evidência só vale se for JSON íntegro, aprovada e com asserções reais acima do mínimo do estágio."""
    try:
        r = json.loads(path.read_text())
        ok = r.get('passed') is True and r.get('rc') == 0 and not r.get('failures') and int(r['assertions']) >= int(stage['min_assertions'])
        return r if ok else None
    except (OSError, ValueError, KeyError, TypeError): return None


def run_stage(root, manifest, stage, runid, ns, log_dir, ev, info):
    cmd = stage['cmd'].format(root=root, ns=ns, core_version=(info.get('archgti-mundom-core') or 'x').replace('1.2.0-', ''))
    env = dict(os.environ, QUALIFY_ROOT=str(root), QUALIFY_NS=ns + '-' + stage['id'][:6], QUALIFY_EXEC=runid, LAB_OWNER='qualify-' + runid)
    log = log_dir / f'{stage["id"]}.log'; t0 = time.time()
    ev({'event': 'start', 'stage': stage['id']})
    with open(log, 'w') as fh:
        proc = subprocess.Popen(['bash', '-c', cmd], stdout=fh, stderr=subprocess.STDOUT, env=env, start_new_session=True)
        def stop(*_):   # execução interrompida: derruba o grupo inteiro do estágio (nada de filhos órfãos); a limpeza por rótulo/prefixo roda em seguida
            try: os.killpg(proc.pid, signal.SIGTERM)
            except ProcessLookupError: pass
            raise KeyboardInterrupt
        old = signal.signal(signal.SIGTERM, stop)
        try: rc = proc.wait()
        except KeyboardInterrupt:
            try: os.killpg(proc.pid, signal.SIGTERM)
            except ProcessLookupError: pass
            proc.wait(); ev({'event': 'interrupted', 'stage': stage['id']}); raise
        finally: signal.signal(signal.SIGTERM, old)
    text = log.read_text(errors='replace'); n, bad = parse(text)
    ok = rc == 0 and bad == 0 and n >= stage['min_assertions']
    res = {'stage': stage['id'], 'rc': rc, 'assertions': n, 'failures': bad, 'min_assertions': stage['min_assertions'], 'passed': ok, 'seconds': round(time.time() - t0, 1), 'log': str(log)}
    ev({'event': 'end', **res}); return res


def cmd_run(a):
    root = pathlib.Path(a.root).resolve(); manifest, mhash = load_manifest(root)
    runid = a.id or time.strftime('%Y%m%dT%H%M%S'); ns = 'mmq' + runid[-6:]
    base = root / 'qualification'; run_dir = base / 'runs' / runid; ev_dir = base / 'evidence'
    run_dir.mkdir(parents=True, exist_ok=True); ev_dir.mkdir(exist_ok=True)
    evf = open(run_dir / 'events.jsonl', 'a')
    def ev(d): d = {'t': time.strftime('%FT%TZ', time.gmtime()), 'exec': runid, **d}; evf.write(json.dumps(d) + '\n'); evf.flush(); print(json.dumps(d), flush=True)
    errs, info = preflight(root, manifest, ns)
    if any('instantâneo velho' in e for e in errs):   # instantâneo do G3 desatualizado: renova a partir da árvore do candidato e valida de novo
        snap = root / 'plugins/.codex-work/2026-12-06-archpanel-production/visual-qa/snapshot.sh'
        if snap.is_file():
            r = subprocess.run(['sh', str(snap)], cwd=snap.parent, capture_output=True, text=True); ev({'event': 'snapshot-refresh', 'rc': r.returncode})
            errs, info = preflight(root, manifest, ns)
    ev({'event': 'preflight', 'errors': errs, 'versions': info})
    if errs: print('PREFLIGHT REPROVADO', file=sys.stderr); return 2
    chosen = [s for s in manifest['stages'] if not a.stages or s['id'] in a.stages.split(',')]
    results = []
    for st in chosen:
        fp = fingerprint(root, manifest, mhash, st, info); prev = ev_dir / f'{st["id"]}.{fp[:20]}.json'
        r = None if a.force else load_evidence(prev, st)
        if r:
            ev({'event': 'reused', 'stage': st['id'], 'fingerprint': fp[:12], 'assertions': r['assertions']}); results.append(r); continue
        r = run_stage(root, manifest, st, runid, ns, run_dir, ev, info); r['fingerprint'] = fp; results.append(r)
        (run_dir / f'{st["id"]}.json').write_text(json.dumps(r, indent=1))
        if r['passed']: prev.write_text(json.dumps(r, indent=1))
    sweep(runid, ns)
    ok = all(r['passed'] for r in results); ev({'event': 'done', 'passed': ok}); return 0 if ok else 1


def cmd_ready(a):
    root = pathlib.Path(a.root).resolve(); manifest, mhash = load_manifest(root); errs, info = preflight(root, manifest)
    status = {}
    for st in manifest['stages']:
        fp = fingerprint(root, manifest, mhash, st, info); f = root / 'qualification/evidence' / f'{st["id"]}.{fp[:20]}.json'
        status[st['id']] = (load_evidence(f, st) or {}).get('assertions')
    ready = all(v for v in status.values()) and not errs
    print(json.dumps({'ready': ready, 'preflight': errs, 'stages': status}, indent=1)); return 0 if ready else 1


def cmd_preflight(a):
    root = pathlib.Path(a.root).resolve(); manifest, _ = load_manifest(root); errs, info = preflight(root, manifest, a.ns)
    print(json.dumps({'ok': not errs, 'errors': errs, 'versions': info}, indent=1, ensure_ascii=False)); return 0 if not errs else 2


def sweep(runid, ns):
    """Remove só o que esta execução criou: por rótulo de dono e pelo prefixo de nome do namespace (laboratórios criados sem rótulo). Nunca toca em outros prefixos."""
    removed = []
    ids = docker('ps', '-aq', '--filter', f'label=com.archgti.lab-owner=qualify-{runid}').stdout.split()
    names = [n for n in docker('ps', '-a', '--format', '{{.Names}}').stdout.split() if n.startswith(ns + '-')]
    for t in ids + names:
        if docker('rm', '-fv', t).returncode == 0: removed.append(t)
    nets = docker('network', 'ls', '-q', '--filter', f'label=com.archgti.lab-owner=qualify-{runid}').stdout.split() + [n for n in docker('network', 'ls', '--format', '{{.Name}}').stdout.split() if n.startswith(ns + '-')]
    for n in nets: docker('network', 'rm', n)
    return removed


def cmd_cleanup(a):
    removed = sweep(a.id, 'mmq' + a.id[-6:]); print(json.dumps({'removed': removed}) if removed else 'nada a limpar'); return 0


def main():
    ap = argparse.ArgumentParser(); sp = ap.add_subparsers(dest='c', required=True)
    for n, fn in (('preflight', cmd_preflight), ('run', cmd_run), ('ready', cmd_ready), ('cleanup', cmd_cleanup)):
        p = sp.add_parser(n); p.add_argument('--root', required=True); p.add_argument('--id'); p.add_argument('--stages'); p.add_argument('--force', action='store_true'); p.add_argument('--ns'); p.set_defaults(fn=fn)
    a = ap.parse_args(); sys.exit(a.fn(a))


if __name__ == '__main__': main()
