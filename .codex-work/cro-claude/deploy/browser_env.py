#!/usr/bin/env python3
"""Ambiente de navegadores isolado e fixado para a qualificação (Playwright 1.65.2).
  browser_env.py setup   monta .codex-work/browser-infra/ms-playwright-<ver> sem tocar no SO (sem sudo)
  browser_env.py check   falha fechado: versões, hashes e lançamento real de Chromium e WebKit
  browser_env.py env     imprime PLAYWRIGHT_BROWSERS_PATH para `eval $(...)`
WebKit do Playwright (build Ubuntu 24.04) precisa de ICU 74 e libxml2 2.9 que o host (Arch) não tem. O wrapper MiniBrowser
sobrescreve LD_LIBRARY_PATH, então as bibliotecas vão em sys/lib de uma CÓPIA do bundle; o cache original fica intacto."""
import hashlib, json, os, pathlib, shutil, subprocess, sys, tempfile, urllib.request

HERE = pathlib.Path(__file__).resolve()
WORK = HERE.parents[2]                                   # plugins/.codex-work
PW_VER, REV = '1.65.2', {'chromium': '1255', 'chromium_headless_shell': '1255', 'ffmpeg': '1013', 'webkit': '2388'}
PW_DIR = WORK.parent / 'archgti-panel2/web/node_modules/playwright'
CACHE = pathlib.Path(os.environ.get('PW_CACHE', pathlib.Path.home() / '.cache/ms-playwright'))
ROOT = WORK / 'browser-infra' / f'ms-playwright-{PW_VER}'
MIRROR = 'https://archive.ubuntu.com/ubuntu/'
DEBS = {  # noble-updates, sha256 verificado em 2026-12-18
    'pool/main/i/icu/libicu74_74.2-1ubuntu3.3_amd64.deb': '8f7ffb2b03dbad52edd6244b80ea17a08c6ac72852a0755c799cfa0ad29548d0',
    'pool/main/libx/libxml2/libxml2_2.9.14+dfsg-1.3ubuntu3.10_amd64.deb': 'c5a065f85c1e6f605741e365e40cad71c3ceb0e85e2791400bd35b8896e12ad1'}
LIBS = ('libicu*.so.74*', 'libxml2.so.2*')

def sha(p): return hashlib.sha256(pathlib.Path(p).read_bytes()).hexdigest()

def setup():
    pv = json.loads((PW_DIR / 'package.json').read_text())['version']
    if pv != PW_VER: sys.exit(f'playwright {pv} != {PW_VER} em {PW_DIR}')
    ROOT.mkdir(parents=True, exist_ok=True)
    for k in ('chromium', 'chromium_headless_shell', 'ffmpeg'):
        src, dst = CACHE / f'{k}-{REV[k]}', ROOT / f'{k}-{REV[k]}'
        if not src.is_dir(): sys.exit(f'{src} ausente: rode `npx playwright install {k}` (sem --with-deps)')
        if not dst.exists(): dst.symlink_to(src)
    wk, src = ROOT / f'webkit-{REV["webkit"]}', CACHE / f'webkit-{REV["webkit"]}'
    if not src.is_dir(): sys.exit(f'{src} ausente: rode `npx playwright install webkit`')
    if wk.exists(): shutil.rmtree(wk)
    shutil.copytree(src, wk, symlinks=True)
    with tempfile.TemporaryDirectory() as t:
        t = pathlib.Path(t); data = t / 'x'; data.mkdir()
        for rel, want in DEBS.items():
            f = t / pathlib.Path(rel).name
            f.write_bytes(urllib.request.urlopen(MIRROR + rel, timeout=120).read())
            if sha(f) != want: sys.exit(f'sha256 divergente em {f.name}')
            d = t / 'd'; d.mkdir(exist_ok=True); subprocess.run(['ar', 'x', str(f)], cwd=d, check=True)
            subprocess.run(f'zstd -dc {d}/data.tar.zst | tar -x -C {data}', shell=True, check=True); shutil.rmtree(d)
        for v in ('gtk', 'wpe'):
            dst = wk / f'minibrowser-{v}/sys/lib'
            for pat in LIBS:
                for so in (data / 'usr/lib/x86_64-linux-gnu').glob(pat): shutil.copy2(so, dst / so.name, follow_symlinks=False)
    pathlib.Path(ROOT / 'FINGERPRINT.json').write_text(json.dumps(fingerprint(), indent=1))
    print('ok', ROOT)

def fingerprint():
    libs = sorted((ROOT / f'webkit-{REV["webkit"]}/minibrowser-wpe/sys/lib').glob('lib*'))
    return {'playwright': PW_VER, 'revisions': REV, 'debs': DEBS,
            'webkit_libs_sha256': {p.name: sha(p) for p in libs if p.is_file() and not p.is_symlink()},
            'node': subprocess.run(['node', '-v'], capture_output=True, text=True).stdout.strip()}

SMOKE = """const p=require(process.argv[1]);(async()=>{const o={};for(const n of ['chromium','webkit']){const b=await p[n].launch();
const pg=await b.newPage();await pg.goto('data:text/html,<h1>ok</h1>');o[n]=[b.version(),await pg.textContent('h1')];await b.close()}
console.log(JSON.stringify(o))})().catch(e=>{console.log('ERR '+e.message.split('\\n')[0]);process.exit(1)})"""

def check():
    """Lista de problemas (vazia = pronto)."""
    errs = []
    try: pv = json.loads((PW_DIR / 'package.json').read_text())['version']
    except Exception: return [f'playwright ausente em {PW_DIR}']
    if pv != PW_VER: errs.append(f'playwright {pv} != {PW_VER}')
    fp = ROOT / 'FINGERPRINT.json'
    if not fp.is_file(): return errs + ['ambiente de navegadores não montado (rode browser_env.py setup)']
    cur = fingerprint(); old = json.loads(fp.read_text())
    for k in ('playwright', 'revisions', 'debs', 'webkit_libs_sha256'):
        if cur[k] != old[k]: errs.append(f'fingerprint divergente: {k}')
    if errs: return errs
    r = subprocess.run(['node', '-e', SMOKE, str(PW_DIR)], capture_output=True, text=True, timeout=120, env={**os.environ, 'PLAYWRIGHT_BROWSERS_PATH': str(ROOT)})
    if r.returncode: errs.append('lançamento real falhou: ' + (r.stdout or r.stderr).strip()[:200])
    return errs

if __name__ == '__main__':
    c = sys.argv[1] if len(sys.argv) > 1 else 'check'
    if c == 'setup': setup()
    elif c == 'env': print(f'export PLAYWRIGHT_BROWSERS_PATH={ROOT}')
    else:
        e = check(); print(json.dumps({'ready': not e, 'errors': e})); sys.exit(1 if e else 0)
