#!/usr/bin/env python3
"""Fila de suítes do qualify.sh (MUNDO-190): maior primeiro, um laboratório por suíte, admissão por memória livre.

Evidência: ledger.json guarda, por suíte, a impressão digital de tudo o que ela lê (plugins montados, laboratório, imagens,
navegador, arquivos de teste e seus imports) e o hash das saídas. Só há reaproveitamento (--reuse) com impressão idêntica,
resultado aprovado e saídas intactas; dependência não resolvida inclui a pasta de testes inteira (invalida por excesso, nunca por falta).

    scheduler.py run [--reuse] [--only a,b] [--max 5]
    scheduler.py status
"""
import argparse, hashlib, json, os, pathlib, re, signal, subprocess, sys, time

TESTS = pathlib.Path(__file__).resolve().parent
PANEL = TESTS.parent
PLUGINS = PANEL.parent
E = PLUGINS / '.codex-work/cro-claude/archpanel2'
MIN_FREE_KB = 2_600_000  # um laboratório (web, banco) e um navegador

PHPT = lambda f: f'docker cp tests/{f} "$LAB_NAME-web:/tmp/{f}" && docker exec -u www-data "$LAB_NAME-web" php -d memory_limit=512M /tmp/{f} | tee "$T/{f}.log" && grep -q "^tudo ok" "$T/{f}.log"'
PANEL_UI = 'tests/lab-plugins.sh >/dev/null 2>&1; docker exec "$LAB_NAME-web" sh -c "echo memory_limit=512M > /usr/local/etc/php/conf.d/zz-mem.ini; apache2ctl graceful" >/dev/null 2>&1; r=0; '
CRON = ('docker exec "$LAB_NAME-web" mkdir -p /var/www/html/wp-content/mu-plugins && docker cp tests/cron-registry-type.php "$LAB_NAME-web:/var/www/html/wp-content/mu-plugins/zz-qa-type.php" && '
        'docker cp tests/cron-registry.php "$LAB_NAME-web:/tmp/cr.php" && sleep 3 && docker exec -u www-data "$LAB_NAME-web" php -d memory_limit=512M /tmp/cr.php cron | grep "^tudo ok"')

# nome: (modo de pedidos, custo estimado em s, comando, saídas que a matriz lê)
SUITES = {
    'api-hpos': ('hpos', 155, 'HPOS=$(mode); node tests/api.mjs && node tests/routing.mjs; r=$?; phplog api; echo "{\\"hpos\\":\\"$HPOS\\"}" > "$T/storage-hpos.json"; exit $r', ['api.json', 'routing.json', 'storage-hpos.json']),
    'browser-hpos': ('hpos', 296, 'timeout 590 node tests/browser.mjs; r=$?; phplog browser; exit $r', ['browser.json']),
    'api-cpt': ('cpt', 128, 'CPT=$(mode); AP2_MODE=cpt node tests/api.mjs; r=$?; echo "{\\"cpt\\":\\"$CPT\\"}" > "$T/storage-cpt.json"; exit $r', ['cpt/api.json', 'storage-cpt.json']),
    'browser-cpt': ('cpt', 307, 'AP2_MODE=cpt timeout 560 node tests/browser.mjs', ['cpt/browser.json']),
    'updates': ('hpos', 68, 'timeout 590 node tests/updates.mjs', ['updates.json']),
    'compat': ('hpos', 52, 'timeout 300 node tests/compat.mjs', ['compat.json']),
    'native': ('hpos', 92, 'LAB_PASS=$(grep LAB_PASS "$LAB_ENV_FILE" | cut -d= -f2) node tests/native.mjs && node tests/native-browser.mjs; r=$?; phplog native; exit $r', []),
    'studio': ('hpos', 363, 'tests/lab-plugins.sh && timeout 590 node tests/studio.mjs; r=$?; node tests/baseui.mjs || r=1; exit $r', []),
    **{n: ('hpos', c, f'timeout 280 node tests/{n}.cjs', []) for n, c in (('studio-pro', 130), ('studio-parity', 110), ('studio-library', 70), ('studio-zoom', 90), ('studio-viewports', 90), ('native-header-footer', 70))},
    'screens': ('hpos', 398, 'timeout 590 node tests/screens.mjs', []),
    'notify-stock': ('hpos', 111, 'node tests/notify-delivery.mjs && docker cp tests/shared-stock.php "$LAB_NAME-web:/tmp/s.php" && docker exec -u www-data "$LAB_NAME-web" php /tmp/s.php && docker cp tests/search-attribution.php "$LAB_NAME-web:/tmp/a.php" && docker exec -u www-data "$LAB_NAME-web" php /tmp/a.php | tee "$T/search.log" && grep -q "^tudo ok" "$T/search.log" && docker cp tests/notify-prefs.php "$LAB_NAME-web:/tmp/np.php" && docker exec -u www-data "$LAB_NAME-web" php /tmp/np.php', []),
    'lifecycle': ('hpos', 150, 'node tests/pickup-lifecycle.mjs', []),
    'lifecycle-cpt': ('cpt', 176, 'node tests/pickup-lifecycle.mjs', []),
    'risk': ('hpos', 31, 'node tests/pickup-upgrade.mjs && docker cp tests/risk.php "$LAB_NAME-web:/tmp/risk.php" && docker exec -u www-data "$LAB_NAME-web" php /tmp/risk.php', []),
    'notify-upgrade': ('hpos', 28, PHPT('notify-upgrade.php'), []),
    'blocks': ('hpos', 25, PHPT('block-content.php'), []),
    'protected': ('hpos', 27, PHPT('content-protected.php'), []),
    'returns': ('hpos', 62, 'node tests/returns.mjs', []),
    'panel-ui': ('hpos', 190, PANEL_UI + 'for t in revisions workspaces mobile-flows; do timeout 280 node tests/$t.cjs || r=1; done; node tests/store-options.mjs || r=1; exit $r', []),
    'panel-rules': ('hpos', 180, PANEL_UI + 'node tests/vitrine.mjs || r=1; docker exec -i -u www-data "$LAB_NAME-web" php -d memory_limit=512M < tests/help.php || r=1; ' + PHPT('revision-integrity.php') + ' || r=1; ' + PHPT('look-insights.php') + ' || r=1; ' + CRON + ' || r=1; docker exec "$LAB_NAME-web" rm -f /var/www/html/wp-content/mu-plugins/zz-qa-type.php; ' + PHPT('returns-window.php') + ' || r=1; exit $r', []),
    'login-intent': ('hpos', 45, 'LAB_URL=$(sed -n "s/^LAB_URL=//p" "$LAB_ENV_FILE") LAB_PASS=$(grep LAB_PASS "$LAB_ENV_FILE" | cut -d= -f2) timeout 240 node tests/intent-staff.mjs', []),
    'rollback': ('hpos', 101, 'node tests/rollback.mjs', ['rollback.json']),
}
ALONE = {'perf': ('hpos', 158, 'node tests/perf.mjs', ['performance.json'])}  # sensível a tempo: roda sem vizinhos

PREAMBLE = r'''set -u
mode() { docker exec "$LAB_NAME-web" php -r 'require "/var/www/html/wp-load.php"; echo \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled()?"HPOS":"CPT";' 2>/dev/null; }
phplog() { docker exec "$LAB_NAME-web" sh -c 'grep -E "PHP (Fatal|Warning|Notice|Deprecated)" wp-content/debug.log 2>/dev/null' | sed 's/^\[[^]]*\] //' | sort | uniq -c > "$T/php-$1.log"; }
'''

# O primeiro pedido compila o PHP inteiro; sem aquecer, a primeira espera de cada suíte mede o laboratório frio.
WARM = '''u=$(sed -n 's/^LAB_URL=//p' "$LAB_ENV_FILE"); for p in / /wp-login.php /dashboard/ /wp-admin/ /wp-json/; do curl -s -o /dev/null -m 60 "$u$p"; done
'''


def sha_file(p):
    return hashlib.sha256(p.read_bytes()).hexdigest()


def sha_tree(root, skip=('node_modules', '.git', '__pycache__', 'web', 'tests')):
    h = hashlib.sha256()
    for d, dirs, files in os.walk(root):
        dirs[:] = sorted(x for x in dirs if not (x in skip and pathlib.Path(d) == root) and x not in ('node_modules', '.git', '__pycache__'))
        for f in sorted(files):
            p = pathlib.Path(d) / f
            h.update(str(p.relative_to(root)).encode() + b'\0')
            h.update(p.read_bytes() if p.is_file() else b'?')
    return h.hexdigest()


def test_inputs(command, tests=TESTS):
    """Arquivos de teste que o comando usa, seguindo imports relativos; qualquer referência não resolvida devolve a pasta inteira."""
    refs = re.findall(r'tests/([\w./-]+\.(?:mjs|cjs|js|php|sh|py))', command)
    if 'tests/$t.cjs' in command:
        for loop in re.findall(r'for t in ([\w -]+); do', command):
            refs += [f'{t}.cjs' for t in loop.split()]
    elif '$t' in command and 'tests/' in command:
        return None
    seen, queue = set(), list(refs)
    while queue:
        f = queue.pop()
        if f in seen:
            continue
        p = tests / f
        if not p.is_file():
            return None
        seen.add(f)
        text = p.read_text(errors='replace')
        for m in re.findall(r'''(?:from|import\(|require\()\s*['"](\./[\w./-]+)['"]''', text) + ['./' + x for x in re.findall(r'tests/([\w./-]+\.(?:mjs|cjs|php|sh))', text)]:
            queue.append(os.path.normpath(os.path.join(os.path.dirname(f), m)))
    return sorted(seen) or None


def environment_fingerprint():
    h = {}
    lab = (E / 'lab/lab.sh').read_text()
    mounted = re.search(r'LIST="\$\{AP2_EXTRA_PLUGINS:-\} ([^"]+)"', lab)
    names = (os.environ.get('AP2_EXTRA_PLUGINS', '').split() + (mounted.group(1).split() if mounted else []) + ['archgti-panel2'])
    if not mounted:
        raise SystemExit('lab.sh sem lista de plugins reconhecível: impressão digital impossível')
    for n in sorted(set(names)):
        h['plugin:' + n] = sha_tree(PLUGINS / n)
    h['web'] = sha_tree(PANEL / 'web/src') + sha_file(PANEL / 'web/package-lock.json')
    h['lab'] = sha_tree(E / 'lab', skip=()) if False else hashlib.sha256(b''.join(p.read_bytes() for p in sorted((E / 'lab').glob('*')) if p.is_file() and p.name != '.env')).hexdigest()
    for image in ('wordpress:php8.3-apache', 'mariadb:11.4'):
        r = subprocess.run(['docker', 'image', 'inspect', '-f', '{{.Id}}', image], capture_output=True, text=True)
        if r.returncode:
            raise SystemExit('imagem de laboratório ausente: ' + image)
        h['image:' + image] = r.stdout.strip()
    browsers = pathlib.Path(os.environ.get('PLAYWRIGHT_BROWSERS_PATH') or pathlib.Path.home() / '.cache/ms-playwright')
    h['browsers'] = ','.join(sorted(p.name for p in browsers.glob('*'))) if browsers.is_dir() else 'unknown'
    h['scheduler'] = sha_file(TESTS / 'scheduler.py')  # mudou o executor, nada anterior vale
    h['docs'] = sha_tree(PANEL / 'docs', skip=())
    return h


def fingerprint(name, spec, env, tests=TESTS):
    orders, _, command, _ = spec
    inputs = test_inputs(command, tests)
    files = {f: sha_file(tests / f) for f in inputs} if inputs else {'*': sha_tree(tests, skip=())}
    return hashlib.sha256(json.dumps({'env': env, 'name': name, 'orders': orders, 'command': command, 'preamble': PREAMBLE, 'tests': files}, sort_keys=True).encode()).hexdigest()


def reusable(record, fp, results):
    """Fail-closed: qualquer campo ausente, resultado reprovado, impressão diferente ou saída alterada invalida."""
    try:
        if record['rc'] != 0 or record['fingerprint'] != fp:
            return False
        return all(sha_file(results / f) == h for f, h in record['outputs'].items())
    except (KeyError, TypeError, OSError):
        return False


def cpu_busy(window=1.0):
    """Fração de CPU ocupada (0..1) numa janela curta, lida de /proc/stat. Sem leitura, assume ocioso."""
    def sample():
        try:
            f = [int(x) for x in open('/proc/stat').readline().split()[1:]]
            return sum(f) - f[3] - f[4], sum(f)  # ocupado = total - idle - iowait
        except (OSError, ValueError, IndexError):
            return 0, 0
    b0, t0 = sample(); time.sleep(window); b1, t1 = sample()
    return (b1 - b0) / (t1 - t0) if t1 > t0 else 0.0


CPU_BUSY_MAX, LOAD_PER_CORE_MAX = 0.80, 2.0  # admissão: não inicia outro laboratório com a CPU saturada ou a fila de execução longa


def cpu_ok():
    return cpu_busy(0.6) <= CPU_BUSY_MAX and os.getloadavg()[0] <= LOAD_PER_CORE_MAX * (os.cpu_count() or 1)


def why_invalid(record, fp, results):
    """Motivo curto e sem dados sensíveis da invalidação (mesma regra de reusable, mas dizendo qual falhou)."""
    try:
        if record['rc'] != 0:
            return 'previous-failure'
        if record['fingerprint'] != fp:
            return 'inputs-changed'
        return 'output-changed' if any(sha_file(results / f) != h for f, h in record['outputs'].items()) else 'unknown'
    except (KeyError, TypeError, OSError):
        return 'evidence-missing'


def swap_in_rate(window=2.0):
    """Páginas/s lidas da swap numa janela curta. Swap cheia de páginas frias não atrapalha; swap sendo lida de volta (thrashing) atrapalha qualquer laboratório, mesmo sozinho."""
    def sample():
        try:
            return next(int(l.split()[1]) for l in open('/proc/vmstat') if l.startswith('pswpin '))
        except (OSError, StopIteration, ValueError):
            return 0
    a = sample(); time.sleep(window); return (sample() - a) / window


WAIT_MS, WAIT_PRESSURE_MS, SWAPIN_HIGH = 8000, 24000, 200  # páginas/s  # espera por elemento: ociosa x sob pressão (limitada, nunca ilimitada)


def wait_ms():
    return WAIT_PRESSURE_MS if swap_in_rate() > SWAPIN_HIGH else WAIT_MS


def free_kb():
    return int(re.search(r'MemAvailable:\s+(\d+)', pathlib.Path('/proc/meminfo').read_text()).group(1))


class Run:
    def __init__(self, results, lab_script, env_fp, table, alone, tests=TESTS, slots=4, min_free=MIN_FREE_KB, cwd=PANEL, observer=None, events=None):
        self.results, self.lab, self.env_fp, self.table, self.alone, self.tests, self.cwd = results, str(lab_script), env_fp, table, alone, tests, cwd
        self.slots, self.min_free = slots, min_free
        self.run_id = f'q{os.getpid()}-{int(time.time())}'
        self.observer = observer  # só leitura (ArchGate); nunca muda resultado nem veredito
        self.events = events      # idem: início, reuso, invalidação e fim da execução
        self.ledger_file = results / 'ledger.json'
        self.ledger = json.loads(self.ledger_file.read_text()) if self.ledger_file.is_file() else {}
        self.running = {}

    def save(self):
        tmp = self.ledger_file.with_suffix('.tmp'); tmp.write_text(json.dumps(self.ledger, indent=1)); tmp.replace(self.ledger_file)

    def start(self, name, spec):
        orders, _, command, outputs = spec
        for f in outputs:  # saída antiga nunca vale como resultado desta execução
            (self.results / f).unlink(missing_ok=True)
        (self.results / 'logs').mkdir(parents=True, exist_ok=True)
        lab = f'mm-ap2q-{self.run_id}-{name}'
        env = dict(os.environ, LAB_NAME=lab, LAB_ENV_FILE=f'/tmp/{lab}.env', LAB_OWNER=self.run_id, LAB_ORDERS=orders, T=str(self.results), AP2_WAIT=str(wait_ms()), AP2_PKG=os.environ.get('AP2_PKG', '1'))
        script = PREAMBLE + f'"{self.lab}" down >/dev/null 2>&1; "{self.lab}" up >/dev/null 2>&1 || {{ echo "FAIL lab-up"; exit 90; }}\n' + WARM + f'(\n{command}\n)\nrc=$?\n"{self.lab}" down >/dev/null 2>&1; exit $rc\n'
        log = (self.results / 'logs' / f'{name}.log').open('w')
        self.ledger.pop(name, None); self.save()
        self.emit('check.started', name)
        self.running[name] = (subprocess.Popen(['bash', '-c', script], cwd=self.cwd, env=env, stdout=log, stderr=subprocess.STDOUT, start_new_session=True), time.time(), spec, lab, env, log)

    def finish(self, name):
        proc, started, spec, lab, env, log = self.running.pop(name)
        log.close()
        rc = proc.returncode
        outputs = {f: sha_file(self.results / f) for f in spec[3] if (self.results / f).is_file()}
        if rc == 0 and len(outputs) != len(spec[3]):
            rc = 91  # terminou "bem" sem produzir a evidência declarada
        self.ledger[name] = {'fingerprint': fingerprint(name, spec, self.env_fp, self.tests), 'rc': rc, 'seconds': round(time.time() - started), 'outputs': outputs, 'at': int(time.time()), 'wait_ms': int(env['AP2_WAIT'])}
        self.save()
        print(f'{"ok  " if rc == 0 else "FAIL"} {name} rc={rc} {self.ledger[name]["seconds"]}s', flush=True)
        self.observe(name)

    def observe(self, name):
        if not self.observer:
            return
        try:  # a sequência é do executor, persistida ao lado do ledger
            counter = self.results / 'archgate-seq'
            seq = (int(counter.read_text()) if counter.is_file() else 0) + 1
            counter.write_text(str(seq))
            self.observer(self.run_id, seq, name, json.loads(json.dumps(self.ledger[name])))  # cópia profunda
        except Exception as error:
            print(f'observação indisponível: {type(error).__name__}', flush=True)

    def emit(self, kind, name=None, **detail):
        """Evento de execução para o ArchGate (observe_event). Só leitura: falha ou ausência nunca muda o resultado."""
        if not self.events:
            return
        try:
            counter = self.results / 'archgate-seq'
            seq = (int(counter.read_text()) if counter.is_file() else 0) + 1
            counter.write_text(str(seq))
            self.events(self.run_id, seq, kind, name, json.loads(json.dumps(detail)))
        except Exception as error:
            print(f'evento indisponível: {type(error).__name__}', flush=True)

    def stop(self, *_):
        for name, (proc, _s, _spec, _lab, env, _log) in list(self.running.items()):
            try:
                os.killpg(proc.pid, signal.SIGTERM)
            except ProcessLookupError:
                pass
            subprocess.run([self.lab, 'down'], env=env, capture_output=True)
        print('interrompido: retome com --reuse', flush=True)
        sys.exit(130)

    def queue(self, names, table, slots):
        pending = sorted(names, key=lambda n: -self.history.get(n, table[n][1]))
        while pending or self.running:
            while pending and len(self.running) < slots and (not self.running or (free_kb() > self.min_free and swap_in_rate(0.5) <= SWAPIN_HIGH and cpu_ok())):
                n = pending.pop(0); self.start(n, table[n]); time.sleep(self.stagger)
            time.sleep(self.tick)
            for n in [n for n, v in self.running.items() if v[0].poll() is not None]:
                self.finish(n)

    stagger, tick = 3, 1

    def execute(self, reuse=False, only=None):
        hist = self.results.parent / 'suite-durations.json'
        self.history = json.loads(hist.read_text()) if hist.is_file() else {}
        everything = {**self.table, **self.alone}
        if only and set(only) - set(everything):
            raise SystemExit('suíte desconhecida: ' + ', '.join(sorted(set(only) - set(everything))))
        wanted = [n for n in everything if not only or n in only]
        skipped = [n for n in wanted if reuse and reusable(self.ledger.get(n), fingerprint(n, everything[n], self.env_fp, self.tests), self.results)]
        self.emit('run.started', None, planned=len([n for n in wanted if n not in skipped]), reused=len(skipped))
        for n in skipped:
            print(f'reuse {n} ({self.ledger[n]["fingerprint"][:12]})', flush=True)
            self.emit('check.reused', n, fingerprint=self.ledger[n]['fingerprint'])
        for n in wanted:
            if n not in skipped and self.ledger.get(n):
                self.emit('evidence.invalidated', n, reason=why_invalid(self.ledger[n], fingerprint(n, everything[n], self.env_fp, self.tests), self.results))
        t0 = time.time()
        self.queue([n for n in wanted if n in self.table and n not in skipped], self.table, self.slots)
        self.queue([n for n in wanted if n in self.alone and n not in skipped], self.alone, 1)
        self.history.update({n: r['seconds'] for n, r in self.ledger.items() if r['rc'] == 0})
        hist.write_text(json.dumps(self.history, indent=1))
        # O veredito cobre a tabela inteira, não só o que foi pedido nesta chamada: parcial nunca vira aprovação.
        bad = [n for n, s in everything.items() if not reusable(self.ledger.get(n), fingerprint(n, s, self.env_fp, self.tests), self.results)]
        print(f'suites: {len(everything) - len(bad)}/{len(everything)} válidas em {round(time.time() - t0)}s' + (' · pendentes: ' + ', '.join(bad) if bad else ''), flush=True)
        self.emit('run.completed', None, ok=not bad, failed=len(bad), seconds=round(time.time() - t0))
        (self.results / 'verdict.json').write_text(json.dumps({'ok': not bad, 'pending': bad, 'reused': skipped, 'seconds': round(time.time() - t0), 'at': int(time.time())}, indent=1))
        return 1 if bad else 0


def archgate_observer():
    """Adaptador opcional do ArchGate, ao lado do repositório; ausente ou quebrado, a qualificação segue igual."""
    path = PANEL.parent.parent / 'ArchGate' / 'scheduler_adapter.py'
    try:
        import importlib.util
        spec = importlib.util.spec_from_file_location('archgate_adapter', path); module = importlib.util.module_from_spec(spec); spec.loader.exec_module(module)
        return module.observe_finish, getattr(module, 'observe_event', None)
    except Exception:
        return None, None


def main():
    ap = argparse.ArgumentParser(); ap.add_argument('action', choices=['run', 'status']); ap.add_argument('--reuse', action='store_true'); ap.add_argument('--only'); ap.add_argument('--max', type=int, default=4)
    a = ap.parse_args()
    results = E / 'tests'; results.mkdir(parents=True, exist_ok=True)
    if a.action == 'status':
        ledger = json.loads((results / 'ledger.json').read_text()) if (results / 'ledger.json').is_file() else {}
        live = subprocess.run(['docker', 'ps', '--format', '{{.Names}}'], capture_output=True, text=True).stdout.split()
        for n in {**SUITES, **ALONE}:
            r = ledger.get(n); running = any(x.startswith('mm-ap2q-') and x.endswith(f'-{n}-web') for x in live)
            print(f'{n:22} {"RODANDO" if running else "—" if not r else ("ok " if r["rc"] == 0 else "FALHOU ") + str(r["seconds"]) + "s"}')
        return 0
    finish_hook, event_hook = archgate_observer()
    run = Run(results, E / 'lab/lab.sh', environment_fingerprint(), SUITES, ALONE, slots=a.max, observer=finish_hook, events=event_hook)
    signal.signal(signal.SIGINT, run.stop); signal.signal(signal.SIGTERM, run.stop)
    return run.execute(a.reuse, a.only.split(',') if a.only else None)


if __name__ == '__main__':
    sys.exit(main())
