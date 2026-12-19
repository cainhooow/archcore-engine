#!/usr/bin/env python3
"""Post-deploy content verification (MUNDO-234): proves what NORMAL cached URLs serve, not what a purge hook returned.

For each URL (no query string, no cache-busting) it fetches the HTML, then every same-site stylesheet and script the page references, and checks
the release markers that the Core ships (meta `agm-release`, CSS custom property `--agm-release`, JS `agmRelease`). It does this against the
public edge (CDN) and, when given, the origin, and requires both to agree. Pure logic: `fetch(url, via)` is injected, so every failure mode
(stale HTML, stale aggregated CSS/JS, partial invalidation, origin/CDN disagreement, provider/network failure) is unit-testable.

States per URL/layer: ok | stale | error. Nothing is ever "verified" because a purge was requested or acknowledged.
"""
import re
from urllib.parse import urljoin, urlparse

MAX_ASSETS = 16
RE_META = re.compile(r'<meta\s+name=["\']agm-release["\']\s+content=["\']([^"\']*)["\']', re.I)
RE_LINK = re.compile(r'<link\b[^>]*>', re.I)
RE_SCRIPT = re.compile(r'<script\b[^>]*\bsrc=["\']([^"\']+)["\']', re.I)
RE_HREF = re.compile(r'\bhref=["\']([^"\']+)["\']', re.I)


def css_marker(release):
    return re.compile(r'--agm-release\s*:\s*["\']?' + re.escape(release) + r'["\']?(?![\w.\-])')


def js_marker(release):
    return re.compile(r'agmRelease\s*=\s*["\']' + re.escape(release) + r'["\']')


def assets(html, base):
    host = urlparse(base).hostname
    css, js = [], []
    for tag in RE_LINK.findall(html):
        if re.search(r'rel=["\'][^"\']*stylesheet', tag, re.I) or re.search(r'\bas=["\']style', tag, re.I):
            m = RE_HREF.search(tag)
            if m:
                css.append(urljoin(base, m.group(1).replace('&#038;', '&').replace('&amp;', '&')))
    for src in RE_SCRIPT.findall(html):
        js.append(urljoin(base, src.replace('&#038;', '&').replace('&amp;', '&')))
    same = lambda u: urlparse(u).hostname == host
    dedupe = lambda xs: list(dict.fromkeys(xs))
    return dedupe([u for u in css if same(u)])[:MAX_ASSETS], dedupe([u for u in js if same(u)])[:MAX_ASSETS]


RE_ANY_CSS = re.compile(r'--agm-release\s*:\s*["\']?([\w.\-]+)')
RE_ANY_JS = re.compile(r'agmRelease\s*=\s*["\']([\w.\-]+)["\']')
CACHED_HEADERS = (('x-litespeed-cache', 'hit'), ('cf-cache-status', 'hit'), ('x-cache', 'hit'))


def _shared_cache(r):
    """Why a response looks shared-cacheable (None if it does not). Private routes must never be."""
    h = {k.lower(): v.lower() for k, v in (r.get('headers') or {}).items()}
    for name, bad in CACHED_HEADERS:
        if bad in h.get(name, ''):
            return f'servida do cache ({name}: {h[name]})'
    cc = h.get('cache-control', '')
    if 'public' in cc and 'no-cache' not in cc and 'private' not in cc:
        return 'com Cache-Control público'
    return None


def resolve(entries, fetch, via='cdn'):
    """Entries with `discover: {from, pattern}` take their URL from a page that is itself verified (ex.: first product link in /shop/), so a sold-out
    or removed product never makes a good deploy look stale. Returns (entries_with_url, skipped_names)."""
    out, skipped = [], []
    for e in entries:
        if isinstance(e, dict) and 'discover' in e and 'url' not in e:
            r = fetch(e['discover']['from'], via)
            m = re.search(e['discover']['pattern'], (r or {}).get('body', '')) if r and r.get('status') == 200 else None
            if not m:
                skipped.append(e.get('name', '?')); continue
            e = {**e, 'url': m.group(1)}
        out.append(e)
    return out, skipped


def normalize(entry):
    """A spec URL is a plain string (HTML+CSS+JS all required: storefront default) or a route contract:
    {url, name, assets: {css|js: 'required'|'absent'}, private: bool, html_markers: [str]}. 'absent' = absent BY DESIGN (the route does not load that
    asset): it is satisfied only if no referenced asset carries any release marker; a marker of another release is stale, never 'absent'."""
    if isinstance(entry, str):
        return {'url': entry, 'name': entry, 'assets': {'css': 'required', 'js': 'required'}, 'private': False, 'html_markers': [], 'status': [200]}
    a = {'css': 'required', 'js': 'required', **entry.get('assets', {})}
    return {'url': entry['url'], 'name': entry.get('name', entry['url']), 'assets': a, 'private': bool(entry.get('private')), 'html_markers': list(entry.get('html_markers', [])),
            'status': list(entry.get('status', [200]))}


def check_asset_kind(kind, urls, rx, anyrx, mode, release, fetch, via):
    """Returns (state, reason) for CSS or JS of one route under its contract."""
    if mode == 'any':  # asset not contractually fixed for this route (ex.: checkout com sessao): so o HTML dinamico e a regra de cache valem
        return 'ok', ''
    seen, errors = set(), 0
    for u in urls:
        a = fetch(u, via)
        if not a or a.get('status') != 200:
            errors += 1
            continue
        body = a.get('body', '')
        if rx.search(body):
            if mode == 'absent':
                return 'stale', f'{via}: {kind} deveria estar ausente por contrato, mas {u.rsplit("/", 1)[-1]} traz a release'
            return 'ok', ''
        seen.update(anyrx.findall(body))
    if mode == 'absent':
        if seen:
            return 'stale', f'{via}: {kind} ausente por contrato, mas há marcador de outra release ({", ".join(sorted(seen))})'
        return ('error', f'{via}: {kind} ausente por contrato, mas {errors} arquivos não puderam ser lidos') if errors else ('ok', '')
    if seen:
        return 'stale', f'{via}: {kind} referenciado com a release {", ".join(sorted(seen))}, esperado {release}'
    return ('stale' if not errors else 'error'), f'{via}: {kind} referenciado não contém a release {release} ({len(urls)} arquivos, {errors} erros)'


def check_layer(url, release, fetch, via, contract=None):
    """One URL through one layer ('cdn' | 'origin'). Returns {'state', 'reason'}."""
    c = normalize(contract if contract is not None else url)
    r = fetch(url, via)
    if r and r.get('status') in c['status'] and r.get('status') != 200:
        # Redirect by design (ex.: checkout anonimo com carrinho vazio): sem corpo para conferir; so a regra de nao ser servido de cache compartilhado vale.
        bad = _shared_cache(r)
        return {'state': 'error', 'reason': f'{via}: rota {c["name"]} (redirecionamento) {bad}'} if bad and c['private'] else {'state': 'ok', 'reason': f'{via}: rota {c["name"]} responde {r["status"]} por contrato'}
    if not r or r.get('status') != 200:
        return {'state': 'error', 'reason': f'{via}: HTML status {r and r.get("status")}'}
    html = r.get('body', '')
    m = RE_META.search(html)
    if not m:
        return {'state': 'stale', 'reason': f'{via}: HTML sem marcador de release (cache anterior ao marcador)'}
    if m.group(1) != release:
        return {'state': 'stale', 'reason': f'{via}: HTML da release {m.group(1)}, esperado {release}'}
    for needle in c['html_markers']:
        if needle not in html:
            return {'state': 'stale', 'reason': f'{via}: HTML sem o trecho esperado da rota {c["name"]}: {needle[:40]}'}
    if c['private']:
        bad = _shared_cache(r)
        if bad:
            return {'state': 'error', 'reason': f'{via}: rota privada {c["name"]} {bad}'}
    css, js = assets(html, url)
    cm, jm = css_marker(release), js_marker(release)
    for kind, urls, rx, anyrx in (('CSS', css, cm, RE_ANY_CSS), ('JS', js, jm, RE_ANY_JS)):
        state, reason = check_asset_kind(kind, urls, rx, anyrx, c['assets'][kind.lower()], release, fetch, via)
        if state != 'ok':
            return {'state': state, 'reason': reason}
    absent = [k.upper() for k, v in c['assets'].items() if v == 'absent']
    return {'state': 'ok', 'reason': f'{via}: HTML+CSS+JS na release {release}' + (f' ({"+".join(absent)} ausente por contrato)' if absent else '')}


def verify(urls, release, fetch, layers=('cdn', 'origin')):
    """All URLs x layers. ok only if every combination is ok; a disagreement between layers is reported as partial invalidation."""
    rows = []
    for entry in urls:
        c = normalize(entry); url = c['url']
        per = {via: check_layer(url, release, fetch, via, c) for via in layers}
        states = {v['state'] for v in per.values()}
        rows.append({'url': url, 'route': c['name'], 'layers': per, 'ok': states == {'ok'}, 'partial': len(states) > 1 and 'ok' in states})
    return {'release': release, 'ok': all(r['ok'] for r in rows), 'partial': any(r['partial'] for r in rows), 'rows': rows}


def summary(result):
    return [f'{r["url"]} [{v["state"]}] {v["reason"]}' for r in result['rows'] for v in r['layers'].values()]
