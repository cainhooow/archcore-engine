#!/usr/bin/env python3
"""
archdeploy.py - publicacao fail-closed de plugins proprios (INFRA-02).

    archdeploy.py preflight <release> --site <public_html>   # nao altera nada
    archdeploy.py backup-check <release> --site <public_html>  # backup completo validado, sem publicar
    archdeploy.py deploy    <release> --site <public_html>
    archdeploy.py rollback  <release> --site <public_html>   # tambem recupera deploy interrompido
    archdeploy.py status    <release> --site <public_html>

<release>/manifest.json e candidate/<plugin>/<arquivo> sao criados por mkrelease.py.

Regras:
- backup do banco e dos arquivos e feito e validado DENTRO do mesmo deploy travado, antes da primeira troca;
  qualquer falha aborta sem tocar no site. Nao ha opcao para pular verificacoes.
- um diario (journal.json) e gravado antes de cada mudanca; deploy interrompido bloqueia novos deploys ate o rollback.
- o rollback restaura somente arquivos. O banco NUNCA e restaurado automaticamente (apagaria pedidos novos);
  so sao aceitas migracoes aditivas.

Adaptadores (manifest.adapters ou variaveis ARCHDEPLOY_*) existem para o laboratorio e para os testes.
"""
import argparse, contextlib, ctypes, fcntl, gzip, hashlib, json, os, re, shlex, shutil, signal, subprocess, sys, tarfile, tempfile, time
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
import content_verify

SITE_STATE = '.archdeploy-open'   # na HOME: deploy aberto, de qualquer release
MIN_FREE = 500 * 1024 * 1024
DUMP_END = b'-- Dump completed'


# Arquivo que interpreta a Vitrine em cada plugin e o marcador de cada recurso de visibilidade/colecao que ele sabe ler.
VITRINE_FILES = {
    'archgti-mundom-core': ('src/Layout/Collections.php', {'draft': "'draft'", 'period': "'until'", 'repeat': "'repeat'", 'fill': "'fill'", 'look': "'swaps'", 'schema': 'GUARDED_SCHEMA'}),
    'archgti-panel2': ('src/modules/95-vitrine.php', {'draft': "'draft'", 'period': "'until'", 'repeat': "'repeat'", 'fill': "'fill'", 'look': "'swaps'"}),
}


def vitrine_features(option):
    """Recursos efetivamente usados nas colecoes gravadas."""
    used = {'schema'} if isinstance(option, dict) and option.get('schema') == 2 else set()
    collections = option.get('collections') or [] if isinstance(option, dict) else []
    for c in (collections.values() if isinstance(collections, dict) else collections):
        if c.get('draft'):
            used.add('draft')
        if c.get('from') or c.get('until'):
            used.add('period')
        if (c.get('campaign') or {}).get('repeat'):
            used.add('repeat')
        if c.get('fill'):
            used.add('fill')
        if c.get('optional') or c.get('swaps') or c.get('cover'):
            used.add('look')
    return used


class Abort(Exception):
    pass


def sha(path):
    path = Path(path)
    if not path.is_file():
        return None
    h = hashlib.sha256()
    with path.open('rb') as f:
        for block in iter(lambda: f.read(1 << 20), b''):
            h.update(block)
    return h.hexdigest()


def write_json(path, data):
    """Gravacao atomica e duravel: um diario pela metade nunca existe."""
    path = Path(path)
    tmp = path.with_name(path.name + '.tmp')
    with tmp.open('w') as f:
        json.dump(data, f, indent=2, ensure_ascii=False)
        f.flush()
        os.fsync(f.fileno())
    os.replace(tmp, path)


def run(cmd, what, env=None, timeout=600, stdout=None):
    """Executa e exige saida 0. Nunca inclui o ambiente (credenciais) na mensagem."""
    try:
        r = subprocess.run(cmd, env=env, timeout=timeout, stdout=stdout or subprocess.PIPE, stderr=subprocess.PIPE)
    except (OSError, subprocess.TimeoutExpired) as e:
        raise Abort(f'{what}: nao executou ({type(e).__name__})')
    if r.returncode != 0:
        err = r.stderr.decode(errors='replace').strip().splitlines()
        raise Abort(f'{what}: saida {r.returncode}' + (f' - {err[-1][:300]}' if err else ''))
    return b'' if stdout else r.stdout


class Release:
    def __init__(self, release, site):
        self.dir = Path(release).resolve()
        self.site = Path(site).resolve()
        self.manifest = json.loads((self.dir / 'manifest.json').read_text())
        self.id = self.manifest['release']
        self.plugins = self.manifest['plugins']
        self.adapters = self.manifest.get('adapters', {})
        self.journal_path = self.dir / 'journal.json'
        self.backup_dir = self.dir / 'backup'
        self.state_file = Path(os.environ.get('ARCHDEPLOY_HOME', str(Path.home()))) / SITE_STATE

    # ---- util ---------------------------------------------------------------
    def plugin_root(self, name):
        if '/' in name or name.startswith('.'):
            raise Abort(f'nome de plugin invalido: {name}')
        return self.site / 'wp-content' / 'plugins' / name

    def files(self):
        for plugin, spec in self.plugins.items():
            for rel, hashes in spec['files'].items():
                if rel.startswith('/') or '..' in Path(rel).parts:
                    raise Abort(f'caminho invalido: {rel}')
                yield plugin, rel, hashes

    def adapter(self, key):
        value = os.environ.get('ARCHDEPLOY_' + key.upper()) or self.adapters.get(key)
        if value and os.environ.get('ARCHDEPLOY_LAB') != '1':
            raise Abort(f'adaptador "{key}" so e aceito em modo laboratorio (ARCHDEPLOY_LAB=1)')
        return shlex.split(value) if isinstance(value, str) else value

    def wp(self, *args, what):
        base = self.adapter('wp') or ['wp', '--path=' + str(self.site)]
        return run(base + list(args), what)

    def journal(self, state, **extra):
        data = json.loads(self.journal_path.read_text()) if self.journal_path.exists() else {'release': self.id, 'history': []}
        data.update(extra)
        data['state'] = state
        data['history'].append({'state': state, 'at': time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime())})
        write_json(self.journal_path, data)

    def state(self):
        return json.loads(self.journal_path.read_text())['state'] if self.journal_path.exists() else 'new'

    # ---- credenciais --------------------------------------------------------
    @contextlib.contextmanager
    def db(self):
        """(prefixo de comando do dump, prefixo do cliente, nome do banco, ambiente). Senha so no ambiente do filho."""
        if self.adapter('db_dump'):
            yield self.adapter('db_dump'), self.adapter('db_client'), self.adapters.get('db_name', os.environ.get('ARCHDEPLOY_DB_NAME', 'wp')), None
            return
        get = lambda key: self.wp('config', 'get', key, what='leitura do wp-config').decode().strip()
        name, user, password, host = get('DB_NAME'), get('DB_USER'), get('DB_PASSWORD'), get('DB_HOST')
        args = ['-u' + user]
        host, _, port = host.partition(':')
        if port.startswith('/'):
            args += ['--socket=' + port]
        else:
            args += ['-h' + host] + (['-P' + port] if port else [])
        dump = shutil.which('mariadb-dump') or shutil.which('mysqldump')
        client = shutil.which('mariadb') or shutil.which('mysql')
        if not dump or not client:
            raise Abort('mariadb-dump/mysql indisponivel no servidor')
        yield [dump] + args, [client] + args, name, dict(os.environ, MYSQL_PWD=password)

    # ---- verificacoes (nao alteram o site) ----------------------------------
    def check_open(self):
        if self.state_file.exists():
            other = self.state_file.read_text().strip()
            raise Abort(f'ha um deploy interrompido ({other}); execute rollback dele antes')

    def check_g3(self):
        """G3 obrigatorio, sem flag que o dispense: atestado assinado ligando manifesto, arquivos e evidencias (MUNDO-190)."""
        here = Path(__file__).resolve().parent
        if self.dir == here or here in self.dir.parents or self.dir in here.parents:
            raise Abort('G3 obrigatorio: release_gate deve ficar fora da pasta da release')
        sys.path.insert(0, str(here))
        try:
            import release_gate
            if Path(release_gate.__file__).resolve().parent != here:
                raise Abort('G3 obrigatorio: release_gate de origem inesperada')
            release_gate.verify(self.manifest, self.dir)
        except (ValueError, ImportError, KeyError, OSError) as e:
            raise Abort(f'G3 obrigatorio: {e}')

    def check_candidate(self):
        self.check_g3()
        count = 0
        for plugin, rel, h in self.files():
            count += 1
            if h['after'] is None:
                continue
            candidate = self.dir / 'candidate' / plugin / rel
            if sha(candidate) != h['after']:
                raise Abort(f'candidato divergente: {plugin}/{rel}')
            if candidate.suffix == '.php':
                run(['php', '-l', str(candidate)], f'sintaxe PHP de {plugin}/{rel}')
        if not count:
            raise Abort('manifesto sem arquivos')

    def check_drift(self):
        """Todo arquivo do plugin (inclusive documentacao) deve ser o esperado, ou a divergencia declarada por hash."""
        for plugin, spec in self.plugins.items():
            root = self.plugin_root(plugin)
            if not root.is_dir():
                if spec.get('new'):
                    continue
                raise Abort(f'plugin ausente no site: {plugin}')
            expected = dict(spec['baseline'])
            accepted = spec.get('accepted_drift', {})
            current = {str(p.relative_to(root)): sha(p) for p in root.rglob('*') if p.is_file()}
            wrong = sorted(f for f in set(expected) | set(current)
                           if current.get(f) != expected.get(f) and not (f in accepted and accepted[f] == current.get(f)))
            if wrong:
                raise Abort(f'producao difere da base em {plugin}: ' + ', '.join(wrong[:8]))
            for rel, h in spec['files'].items():
                if current.get(rel) != h['before']:
                    raise Abort(f'alteracao concorrente: {plugin}/{rel}')

    def check_writable(self):
        parent = self.site / 'wp-content' / 'plugins'
        probe = parent / f'.archdeploy-probe-{os.getpid()}'
        try:
            probe.mkdir()
            probe.rmdir()
        except OSError:
            raise Abort('sem permissao de escrita na pasta de plugins')

    def check_disk(self):
        size = sum(p.stat().st_size for plugin in self.plugins for p in self.plugin_root(plugin).rglob('*') if p.is_file())
        need = max(int(self.manifest.get('min_free_bytes', MIN_FREE)), size * 4)
        for path in (self.dir, self.site):
            free = shutil.disk_usage(path).free
            if free < need:
                raise Abort(f'espaco insuficiente em {path}: {free} < {need}')

    def check_migration(self):
        m = self.manifest.get('migration') or {'type': 'none'}
        if m.get('type') not in ('none', 'additive'):
            raise Abort('somente migracoes aditivas sao publicadas por esta ferramenta')
        if m.get('type') == 'additive' and not (m.get('option') and 'from' in m and 'to' in m and m.get('tables')):
            raise Abort('migracao aditiva exige option, from, to e tables')
        if m.get('type') == 'additive':
            current = self.wp('option', 'get', m['option'], what='leitura da versao do esquema').decode().strip()
            if current not in (str(m['from']), str(m['to'])):
                raise Abort(f'esquema atual {current}; esperado {m["from"]}')
        return m

    def preflight(self):
        self.check_open()
        self.check_candidate()
        self.check_drift()
        self.check_content_downgrade()
        self.check_writable()
        self.check_disk()
        self.check_migration()
        self.wp('eval', 'echo 1;', what='WordPress nao carrega antes do deploy')
        with self.db() as (dump, client, name, env):
            run(client + ['-N', '-e', 'SELECT 1', name], 'conexao com o banco', env=env)

    # ---- backups ------------------------------------------------------------
    def backup_database(self):
        target = self.backup_dir / 'database.sql.gz'
        with self.db() as (dump, client, name, env):
            tables = run(client + ['-N', '-e', 'SHOW FULL TABLES WHERE Table_type="BASE TABLE"', name], 'lista de tabelas', env=env)
            tables = [line.split('\t')[0] for line in tables.decode().splitlines() if line.strip()]
            if not tables:
                raise Abort('banco sem tabelas: backup recusado')
            raw = self.backup_dir / 'database.sql.partial'
            with raw.open('wb') as out:
                os.chmod(raw, 0o600)
                run(dump + ['--single-transaction', '--quick', '--hex-blob', '--default-character-set=utf8mb4', name], 'backup do banco', env=env, stdout=out)
        try:
            if raw.stat().st_size == 0:
                raise Abort('backup do banco vazio')
            with raw.open('rb') as f:
                f.seek(max(0, raw.stat().st_size - 400))
                if DUMP_END not in f.read():
                    raise Abort('backup do banco truncado (sem marca de conclusao)')
            found = set()
            with raw.open('rb') as f, gzip.open(target, 'wb') as z:
                for line in f:
                    if line.startswith(b'CREATE TABLE '):
                        found.add(line.split(b'`')[1].decode())
                    z.write(line)
            os.chmod(target, 0o600)
        finally:
            raw.unlink(missing_ok=True)
        missing = [t for t in tables if t not in found]
        if missing:
            raise Abort('backup sem tabelas: ' + ', '.join(missing[:8]))
        required = self.manifest.get('required_tables', [])
        absent = [t for t in required if not any(x.endswith(t) for x in found)]
        if absent:
            raise Abort('tabelas obrigatorias ausentes: ' + ', '.join(absent))
        with gzip.open(target, 'rb') as z:   # CRC de ponta a ponta
            while z.read(1 << 20):
                pass
        return {'file': target.name, 'sha256': sha(target), 'bytes': target.stat().st_size, 'tables': len(found)}

    def backup_files(self):
        out = {}
        for plugin in self.plugins:
            root = self.plugin_root(plugin)
            if not root.is_dir():
                out[plugin] = {'new': True}
                continue
            current = {str(p.relative_to(root)): sha(p) for p in root.rglob('*') if p.is_file()}
            target = self.backup_dir / f'{plugin}.tar.gz'
            with tarfile.open(target, 'w:gz') as tar:
                tar.add(root, arcname=plugin)
            # Relido do disco: o backup so vale se cada arquivo bate com o original.
            seen = {}
            with tarfile.open(target, 'r:gz') as tar:
                for m in tar.getmembers():
                    if m.isfile():
                        seen[m.name.split('/', 1)[1]] = hashlib.sha256(tar.extractfile(m).read()).hexdigest()
            if seen != current:
                raise Abort(f'backup de arquivos nao confere: {plugin}')
            out[plugin] = {'file': target.name, 'sha256': sha(target), 'files': current}
        return out

    def backup(self):
        if self.backup_dir.exists():
            raise Abort('ja existe backup nesta release; gere uma release nova (backup antigo nao e reaproveitado)')
        self.backup_dir.mkdir(mode=0o700)
        info = {'database': self.backup_database(), 'files': self.backup_files()}
        write_json(self.backup_dir / 'integrity.json', info)
        return info

    # ---- troca de arquivos --------------------------------------------------
    @staticmethod
    def swap(source, target):
        target.parent.mkdir(parents=True, exist_ok=True)
        tmp = target.with_name(target.name + '.deploy.tmp')
        shutil.copyfile(source, tmp)
        os.chmod(tmp, 0o644)
        os.replace(tmp, target)

    def fault(self, point):
        """Falhas provocadas, somente para os testes isolados."""
        wanted = os.environ.get('ARCHDEPLOY_FAULT', '') if os.environ.get('ARCHDEPLOY_LAB') == '1' else ''
        if wanted == point:
            raise Abort(f'falha provocada em {point}')
        if wanted == 'kill:' + point:
            os.kill(os.getpid(), signal.SIGKILL)

    def side(self, plugin, kind):
        """Pasta de apoio ao lado do plugin (mesmo disco; o WordPress ignora nomes iniciados por ponto)."""
        return self.plugin_root(plugin).parent / f'.archdeploy-{kind}-{self.id}-{plugin}'

    def stage(self, plugin):
        """Copia completa do plugin atual, onde as mudancas sao montadas fora do ar."""
        root, stage = self.plugin_root(plugin), self.side(plugin, 'new')
        shutil.rmtree(stage, ignore_errors=True)
        if root.is_dir():
            shutil.copytree(root, stage)
        else:
            stage.mkdir(mode=0o755)
        return stage

    @staticmethod
    def atomic_swap(a, b):
        """renameat2(RENAME_EXCHANGE): troca as duas pastas num unico passo. False se o sistema nao oferecer."""
        if os.environ.get('ARCHDEPLOY_LAB') == '1' and os.environ.get('ARCHDEPLOY_FAULT', '').endswith('swapped-out'):
            return False   # exercita o caminho de duas renomeacoes
        try:
            rename = ctypes.CDLL(None, use_errno=True).renameat2
        except (OSError, AttributeError):
            return False
        at_fdcwd, rename_exchange = -100, 2
        return rename(at_fdcwd, os.fsencode(a), at_fdcwd, os.fsencode(b), rename_exchange) == 0

    def exchange(self, plugin):
        """Troca a pasta inteira por renomeacao: o site nunca carrega metade de uma versao."""
        root, old = self.plugin_root(plugin), self.side(plugin, 'old')
        if root.is_dir() and self.atomic_swap(self.side(plugin, 'new'), root):
            shutil.rmtree(self.side(plugin, 'new'), ignore_errors=True)   # agora contem a versao anterior
            return
        if root.is_dir():
            os.rename(root, old)
        self.fault('swapped-out')
        os.rename(self.side(plugin, 'new'), root)
        shutil.rmtree(old, ignore_errors=True)

    def heal(self):
        """Desfaz restos de uma troca interrompida."""
        for plugin in self.plugins:
            root, old = self.plugin_root(plugin), self.side(plugin, 'old')
            if not root.is_dir() and old.is_dir():
                os.rename(old, root)
            shutil.rmtree(old, ignore_errors=True)
            shutil.rmtree(self.side(plugin, 'new'), ignore_errors=True)

    def apply(self):
        files = list(self.files())   # valida todos os caminhos antes de criar qualquer coisa
        i = 0
        for plugin in self.plugins:
            stage = self.stage(plugin)
            for name, rel, h in files:
                if name != plugin:
                    continue
                target = stage / rel
                if h['after'] is None:
                    target.unlink(missing_ok=True)
                else:
                    self.swap(self.dir / 'candidate' / plugin / rel, target)
                if sha(target) != h['after']:
                    raise Abort(f'arquivo montado diverge: {plugin}/{rel}')
                self.fault(f'file:{i}')
                i += 1
            self.exchange(plugin)

    def migrate(self):
        m = self.check_migration()
        if m['type'] == 'none':
            return
        # Carregar o WordPress executa a instalacao aditiva do plugin.
        self.wp('eval', 'echo 1;', what='migracao')
        self.fault('migration')
        current = self.wp('option', 'get', m['option'], what='versao do esquema apos migrar').decode().strip()
        if current != str(m['to']):
            raise Abort(f'migracao nao chegou a versao {m["to"]} (esta {current})')
        with self.db() as (dump, client, name, env):
            tables = run(client + ['-N', '-e', 'SHOW TABLES', name], 'verificacao de tabelas', env=env).decode().split()
        missing = [t for t in m['tables'] if not any(x.endswith(t) for x in tables)]
        if missing:
            raise Abort('tabelas da migracao ausentes: ' + ', '.join(missing))

    def smoke(self):
        self.wp('eval', 'echo 1;', what='WordPress apos deploy')
        for i, check in enumerate(self.manifest.get('smoke', [])):
            if 'wp_eval' in check:
                out = self.wp('eval', check['wp_eval'], what=f'smoke {i}').decode()
            elif 'url' in check:
                out = run(['curl', '-sS', '--fail', '--max-time', '30', '-A', 'archdeploy', check['url']], f'smoke {check["url"]}').decode(errors='replace')
            else:
                raise Abort('smoke test sem wp_eval ou url')
            if check.get('expect', '') not in out:
                raise Abort(f'smoke {i}: resultado inesperado')
        self.fault('smoke')

    # ---- conteudo servido (MUNDO-234) ----------------------------------------
    def _fetch(self, cv):
        """Busca URL NORMAL (sem query, sem cabecalho de contorno de cache). via='origin' fixa o IP de origem com --resolve."""
        def fetch(url, via):
            hdr = tempfile.NamedTemporaryFile(delete=False)
            hdr.close()
            cmd = ['curl', '-sS', '--max-time', '25', '-A', 'archdeploy-content-verify', '-D', hdr.name, '-w', '\n%{http_code}']
            if via == 'origin':
                cmd += ['--resolve', cv['origin_resolve']]
            try:
                out = subprocess.run(cmd + [url], capture_output=True, timeout=40).stdout.decode(errors='replace')
            except Exception:
                return None
            body, _, code = out.rpartition('\n')
            headers = {}
            try:
                for line in open(hdr.name, errors='replace').read().split('\r\n'):
                    k, sep, v = line.partition(':')
                    if sep:
                        headers[k.strip().lower()] = headers.get(k.strip().lower(), '') + v.strip() + ';'
            finally:
                os.unlink(hdr.name)
            return {'status': int(code) if code.strip().isdigit() else 0, 'body': body, 'headers': headers}
        return fetch

    def _kick(self, cv):
        """Paginas em cache nao executam PHP: sem uma requisicao nao cacheada a release nunca inicia sua sincronizacao nem entrega fila de expurgo."""
        url = cv.get('kick_url') or (content_verify.normalize(cv['urls'][0])['url'].rstrip('/') + '/wp-admin/admin-ajax.php')
        try:
            subprocess.run(['curl', '-sS', '-o', os.devnull, '--max-time', '25', '-A', 'archdeploy-content-verify', url], capture_output=True, timeout=40)
        except Exception:
            pass

    def verify_content(self):
        """Pos-deploy: o que as URLs normais servem (CDN e origem) precisa ser da release. Falha fecha o deploy (rollback)."""
        cv = self.manifest.get('content_verify')
        if not cv:
            return
        layers = ('cdn', 'origin') if cv.get('origin_resolve') else ('cdn',)
        wait, poll, fallbacks = int(cv.get('wait_s', 90)), int(cv.get('poll_s', 6)), 0
        deadline = time.time() + wait
        fetch = self._fetch(cv)
        entries, skipped = content_verify.resolve(cv['urls'], fetch, 'cdn')
        done, rows = set(), {}
        while True:
            self._kick(cv)
            # Uma rota que ja foi comprovada fresca em todas as camadas nao e buscada de novo (sem rajada na borda; rotas privadas sao conferidas uma vez).
            pending = [e for e in entries if content_verify.normalize(e)['url'] not in done]
            res = content_verify.verify(pending, cv['release'], fetch, layers)
            for r in res['rows']:
                rows[r['url']] = r
                if r['ok']:
                    done.add(r['url'])
            allrows = [rows[content_verify.normalize(e)['url']] for e in entries if content_verify.normalize(e)['url'] in rows]
            res = {'release': cv['release'], 'ok': len(done) == len(entries), 'partial': any(r['partial'] for r in allrows), 'rows': allrows}
            if res['ok']:
                self.journal('content-verified', content=content_verify.summary(res)[:8], fallback_purges=fallbacks, skipped=skipped)
                return
            if time.time() >= deadline:
                if cv.get('fallback_purge') and fallbacks < 1:
                    # ultimo recurso automatizado e limitado: um unico expurgo total, depois nova verificacao. Nunca um laco.
                    self.wp('litespeed-purge', 'all', what='expurgo de contingencia')
                    fallbacks += 1
                    done.clear()
                    deadline = time.time() + max(poll * 3, wait // 3)
                    continue
                self.journal('content-stale', content=content_verify.summary(res)[:12], partial=res['partial'])
                raise Abort('conteudo servido nao e da release ' + cv['release'] + (' (invalidacao parcial)' if res['partial'] else '') + ': ' + ' | '.join(content_verify.summary(res)[:4]))
            time.sleep(poll)

    def verify_reverted(self):
        """Depois do rollback: as URLs normais nao podem mais servir a release revertida (mesmo criterio, invertido)."""
        cv = self.manifest.get('content_verify')
        if not cv:
            return
        layers = ('cdn', 'origin') if cv.get('origin_resolve') else ('cdn',)
        deadline, fallbacks = time.time() + int(cv.get('wait_s', 90)), 0
        while True:
            fetch = self._fetch(cv)
            res = content_verify.verify(cv['urls'], cv['release'], fetch, layers)
            served_new = [r for r in res['rows'] for v in r['layers'].values() if v['state'] == 'ok']
            if not served_new:
                self.journal('rollback-content-verified', fallback_purges=fallbacks)
                return
            if time.time() >= deadline:
                if cv.get('fallback_purge') and fallbacks < 1:
                    self.wp('litespeed-purge', 'all', what='expurgo de contingencia (rollback)')
                    fallbacks += 1
                    deadline = time.time() + int(cv.get('rollback_wait_s', 30))
                    continue
                self.journal('rollback-content-stale')
                raise Abort('rollback concluido, mas as URLs normais ainda servem a release revertida ' + cv['release'])
            time.sleep(int(cv.get('poll_s', 6)))

    def restore(self):
        """Volta exatamente ao estado anterior. Recusa se um arquivo tiver um terceiro conteudo (edicao de outra pessoa)."""
        info = json.loads((self.backup_dir / 'integrity.json').read_text())
        self.heal()
        for plugin, b in info['files'].items():
            if not b.get('new') and sha(self.backup_dir / b['file']) != b['sha256']:
                raise Abort(f'backup de {plugin} corrompido; restauracao manual necessaria')
        for plugin, rel, h in self.files():
            if sha(self.plugin_root(plugin) / rel) not in (h['before'], h['after']):
                raise Abort(f'{plugin}/{rel} mudou depois do deploy; nao sobrescrevo')
        with tempfile.TemporaryDirectory(dir=self.dir) as tmp:
            for plugin, b in info['files'].items():
                if not b.get('new'):
                    with tarfile.open(self.backup_dir / b['file'], 'r:gz') as tar:
                        tar.extractall(tmp, filter='data')
            for plugin in self.plugins:
                if not self.plugin_root(plugin).is_dir() or all(sha(self.plugin_root(name) / rel) == h['before'] for name, rel, h in self.files() if name == plugin):
                    continue   # nada publicado neste plugin: nao ha o que regravar
                stage = self.stage(plugin)
                for name, rel, h in self.files():
                    if name != plugin:
                        continue
                    target = stage / rel
                    target.with_name(target.name + '.deploy.tmp').unlink(missing_ok=True)
                    if h['before'] is None:
                        target.unlink(missing_ok=True)
                    else:
                        self.swap(Path(tmp) / plugin / rel, target)
                    if sha(target) != h['before']:
                        raise Abort(f'restauracao nao confere: {plugin}/{rel}')
                self.exchange(plugin)
        self.wp('eval', 'echo 1;', what='WordPress apos restauracao')

    # ---- trava de downgrade: conteudo oculto da Vitrine ---------------------
    def guard_content_downgrade(self):
        """Rollback: recusa voltar para um codigo que nao entende rascunho/periodo/look ja gravados. Antes de qualquer alteracao."""
        def target(plugin, rel, info):
            with tarfile.open(self.backup_dir / info['files'][plugin]['file'], 'r:gz') as tar:
                return tar.extractfile(f'{plugin}/{rel}').read().decode(errors='replace')
        watched = [p for p in self.plugins if p in VITRINE_FILES and VITRINE_FILES[p][0] in self.plugins[p]['files']]
        if not watched:
            return   # o arquivo que interpreta a Vitrine nao muda
        info = json.loads((self.backup_dir / 'integrity.json').read_text())
        pairs = {}
        for plugin in watched:
            rel = VITRINE_FILES[plugin][0]
            if info['files'][plugin].get('new'):
                continue
            live = self.plugin_root(plugin) / rel
            pairs[plugin] = (live.read_text(errors='replace') if live.is_file() else '',
                             '' if self.plugins[plugin]['files'][rel]['before'] is None else target(plugin, rel, info))
        self.refuse_blind_target(pairs, 'rollback')

    def check_content_downgrade(self):
        """Publicacao: um pacote mais antigo que o instalado tambem e um downgrade."""
        pairs = {}
        for plugin, rel, h in self.files():
            if plugin in VITRINE_FILES and rel == VITRINE_FILES[plugin][0]:
                live = self.plugin_root(plugin) / rel
                if live.is_file():
                    pairs[plugin] = (live.read_text(errors='replace'), '' if h['after'] is None else (self.dir / 'candidate' / plugin / rel).read_text(errors='replace'))
        self.refuse_blind_target(pairs, 'publicacao')

    def refuse_blind_target(self, pairs, action):
        """Decide pelo que o CODIGO DE DESTINO sabe ler, nao pelo numero da versao. So SQL + php CLI (vale com o WordPress quebrado)."""
        lost = {}
        for plugin, (current, target) in pairs.items():
            gone = {f for f, marker in VITRINE_FILES[plugin][1].items() if marker in current and marker not in target}
            if gone:
                lost[plugin] = gone
        if not lost:
            return
        used = vitrine_features(self.vitrine_option())
        unsafe = {p: sorted(g & used) for p, g in lost.items() if g & used}
        if unsafe:
            names = {'draft': 'rascunho', 'period': 'periodo de exibicao', 'repeat': 'campanha recorrente', 'fill': 'preenchimento automatico',
                     'look': 'pecas opcionais/substitutas de look', 'schema': 'formato protegido da Vitrine'}
            detail = '; '.join(f'{p}: ' + ', '.join(names[f] for f in g) for p, g in unsafe.items())
            raise Abort(f'{action} bloqueado(a): a Vitrine usa recursos que a versao de destino ignora ({detail}). Conteudo oculto ficaria publico ou sumiria. '
                        'Corrija para frente (nova versao) ou remova esses recursos na Vitrine antes')

    def vitrine_option(self):
        with self.db() as (dump, client, name, env):
            def sql(query):
                return run(client + ['-N', '-B', '-e', query, name], 'guarda da Vitrine', env=env).decode().split()
            tables = [t for t in sql('SHOW TABLES') if t.endswith('options') and t[:-7] + 'posts' in sql('SHOW TABLES')]
            if len(tables) != 1 or not re.fullmatch(r'[A-Za-z0-9_]+', tables[0]):
                raise Abort('rollback bloqueado: nao identifiquei a tabela de opcoes para conferir a Vitrine')
            value = sql(f"SELECT HEX(option_value) FROM `{tables[0]}` WHERE option_name='archcore_vitrine'")
        if not value:
            return {}
        decode = 'echo json_encode(unserialize(hex2bin($argv[1]), ["allowed_classes" => false]), JSON_THROW_ON_ERROR);'
        data = json.loads(run(['php', '-r', decode, value[0]], 'leitura da Vitrine').decode())
        if not isinstance(data, dict):
            raise Abort('rollback bloqueado: Vitrine gravada em formato inesperado')
        return data

    # ---- trava de downgrade (R3) -------------------------------------------
    def guard_rollback(self):
        """Exclusoes em andamento ('purging') so o codigo novo sabe concluir: o anterior nao as varre. Congela o trabalhador
        (mesma trava do conector) e recusa o rollback enquanto houver conta pendente. So SQL: vale mesmo com o WordPress quebrado.
        Devolve a funcao que solta a trava."""
        self.guard_content_downgrade()
        if 'account-manager' not in self.plugins:   # derivado dos plugins assinados: nao ha chave a esquecer
            return lambda: None
        with self.db() as (dump, client, name, env):
            def sql(query):
                return run(client + ['-N', '-B', '-e', query, name], 'guarda de rollback', env=env).decode().split()
            found = [t for t in sql('SHOW TABLES') if t.endswith('mmid_accounts')]
        if not found:
            return lambda: None   # motor de identidade nunca instalado: nada em andamento
        if len(found) != 1 or not re.fullmatch(r'[A-Za-z0-9_]+', found[0]):
            raise Abort('rollback bloqueado: tabelas de identidade ambiguas')
        prefix = found[0][:-len('mmid_accounts')]
        options, mine = prefix + 'options', f'{int(time.time()) + 3000}:rollback{os.getpid()}'
        key = 'mm_identity_purge_lock'

        def query(text):
            with self.db() as (dump, client, name, env):
                return run(client + ['-N', '-B', '-e', text, name], 'guarda de rollback', env=env).decode().strip()

        def release():
            query(f"DELETE FROM `{options}` WHERE option_name='{key}' AND option_value='{mine}'")

        query(f"INSERT INTO `{options}` (option_name, option_value, autoload) VALUES ('{key}', '{mine}', 'no') ON DUPLICATE KEY UPDATE "
              f"option_value = IF(SUBSTRING_INDEX(option_value, ':', 1) + 600 <= UNIX_TIMESTAMP(), VALUES(option_value), option_value)")
        if query(f"SELECT option_value FROM `{options}` WHERE option_name='{key}'") != mine:
            raise Abort('rollback bloqueado: exclusao de conta em execucao agora; tente novamente depois')
        pending = int(query(f"SELECT COUNT(*) FROM `{found[0]}` WHERE status='purging'"))
        mode = query(f"SELECT option_value FROM `{options}` WHERE option_name='mm_identity_mode'") or 'off'
        if pending:
            release()
            raise Abort(f'rollback bloqueado: {pending} exclusao(oes) em andamento. Com a versao nova instalada, conclua com '
                        'wp eval "\\MundoMasculino\\Identity\\Wp\\Connector::purge();" depois desligue a identidade e repita o rollback')
        if mode != 'off':   # o codigo anterior apaga sem duas fases e sem reter pedidos: nunca deixa-lo com o trabalhador ligado
            release()
            raise Abort(f'rollback bloqueado: identidade em modo {mode}; desligue (mm_identity_mode=off) antes')
        return release

    # ---- comandos -----------------------------------------------------------
    def deploy(self):
        if self.state() not in ('new', 'aborted'):
            raise Abort(f'release no estado "{self.state()}"; gere outra')
        self.preflight()
        info = self.backup()   # qualquer excecao aqui: nada foi alterado
        self.fault('before-apply')
        self.check_g3()        # o atestado pode vencer durante o backup
        self.check_drift()     # o backup pode demorar: confere de novo
        self.state_file.write_text(str(self.dir) + '\n')
        self.journal('applying', backup={'database': info['database']})
        try:
            self.apply()
            self.journal('migrating')
            self.migrate()
            self.journal('smoke')
            self.smoke()
            self.journal('content')
            self.verify_content()
        except BaseException as error:
            try:
                release = self.guard_rollback()
            except BaseException as blocked:
                # o codigo novo fica no ar e o deploy segue aberto: rollback manual depois de drenar
                self.journal('rollback-blocked', error=str(error)[:300], guard=str(blocked)[:300])
                raise Abort(f'deploy falhou ({error}) e nao foi revertido: {blocked}')
            self.journal('rolling-back', error=str(error)[:500])
            self.restore()
            release()
            self.state_file.unlink(missing_ok=True)
            self.journal('rolled-back')
            try:
                self.verify_reverted()
            except Abort as stale:
                raise Abort(f'deploy revertido: {error}; {stale}')
            raise Abort(f'deploy revertido: {error}')
        self.state_file.unlink(missing_ok=True)
        self.journal('deployed')

    def backup_check(self):
        """Faz e valida o backup completo (banco e arquivos) sem publicar nada; apaga a copia ao terminar."""
        self.preflight()
        self.backup_dir = self.dir / 'backup-check'
        shutil.rmtree(self.backup_dir, ignore_errors=True)
        started = time.time()
        try:
            info = self.backup()
        finally:
            shutil.rmtree(self.backup_dir, ignore_errors=True)
        summary = {'at': time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime()), 'seconds': round(time.time() - started, 1),
                   'database': info['database'], 'files': {p: len(b.get('files', {})) for p, b in info['files'].items()}}
        write_json(self.dir / 'backup-check.json', summary)
        print(json.dumps(summary, ensure_ascii=False))

    def rollback(self):
        state = self.state()
        if state in ('new', 'aborted', 'rolled-back'):
            self.state_file.unlink(missing_ok=True) if self.owns_state() else None
            raise Abort(f'nada a reverter (estado "{state}")')
        if self.state_file.exists() and not self.owns_state():
            raise Abort('o deploy aberto pertence a outra release')
        release = self.guard_rollback()
        self.journal('rolling-back')
        self.restore()
        release()
        self.state_file.unlink(missing_ok=True)
        self.journal('rolled-back')
        self.verify_reverted()

    def accept(self, smoke_from):
        """Fecha um deploy aberto em 'rollback-blocked' quando o codigo novo e o desejado e o smoke assinado estava errado.
        Exige: dono do estado, arquivos publicados IDENTICOS ao manifesto, e um smoke vindo de OUTRA release assinada com os mesmos hashes de arquivos."""
        if self.state() != 'rollback-blocked' or not self.owns_state():
            raise Abort('accept so vale para o deploy aberto desta release em rollback-blocked')
        self.check_g3()
        other = Path(smoke_from).resolve()
        if other == self.dir or not (other / 'manifest.json').exists():
            raise Abort('--smoke-from deve ser outra release assinada')
        om = json.loads((other / 'manifest.json').read_text())
        files = lambda m: {p: s['files'] for p, s in m['plugins'].items()}
        if files(om) != files(self.manifest) or not om.get('smoke'):
            raise Abort('a release do smoke deve ter exatamente os mesmos arquivos e um smoke')
        check = subprocess.run([sys.executable, str(Path(__file__).resolve().parent / 'verify_inventory.py'), str(self.dir), str(self.site)], capture_output=True, text=True)
        if check.returncode != 0:
            raise Abort('o site nao tem exatamente os arquivos assinados: ' + check.stdout[-300:])
        self.manifest = {**self.manifest, 'smoke': om['smoke']}
        self.journal('accepting', smoke_from=om['release'])
        self.smoke()
        self.verify_content()
        self.state_file.unlink(missing_ok=True)
        self.journal('deployed', accepted_with_smoke_from=om['release'])

    def owns_state(self):
        return self.state_file.exists() and self.state_file.read_text().strip() == str(self.dir)


@contextlib.contextmanager
def deploy_lock():
    """Trava compartilhada com os demais agentes."""
    path = Path(os.environ.get('ARCHDEPLOY_HOME', str(Path.home()))) / '.codex-deploy.lock'
    with path.open('a') as handle:
        try:
            fcntl.flock(handle, fcntl.LOCK_EX | fcntl.LOCK_NB)
        except BlockingIOError:
            raise Abort('outro deploy em andamento (trava ocupada)')
        yield


def main(argv=None):
    parser = argparse.ArgumentParser()
    parser.add_argument('command', choices=['preflight', 'backup-check', 'deploy', 'rollback', 'status', 'accept'])
    parser.add_argument('release')
    parser.add_argument('--site', required=True)
    parser.add_argument('--smoke-from', default='')
    args = parser.parse_args(argv)

    def interrupted(number, frame):
        raise KeyboardInterrupt(f'sinal {number}')
    for s in (signal.SIGTERM, signal.SIGHUP, signal.SIGINT):
        signal.signal(s, interrupted)
    try:
        release = Release(args.release, args.site)
        if args.command == 'status':
            print(json.dumps({'release': release.id, 'state': release.state(), 'open': release.state_file.exists()}))
            return 0
        with deploy_lock():
            release.accept(args.smoke_from) if args.command == 'accept' else getattr(release, args.command.replace('-', '_'))()
        print(json.dumps({'result': 'PASS', 'command': args.command, 'release': release.id, 'state': release.state()}))
        return 0
    except (Abort, KeyError, ValueError, OSError, KeyboardInterrupt) as error:
        print(json.dumps({'result': 'ABORT', 'command': args.command, 'error': str(error) or type(error).__name__}, ensure_ascii=False))
        return 1


if __name__ == '__main__':
    sys.exit(main())
