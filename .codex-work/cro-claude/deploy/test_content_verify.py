"""MUNDO-234: content verification of NORMAL cached URLs (stale HTML, stale aggregated CSS/JS, partial invalidation, provider failure, bounded fallback, rollback)."""
import unittest
from unittest import mock
import archdeploy, content_verify as cv

R = '1.2.0-alpha.36'
OLD = '1.2.0-alpha.35'
HOST = 'https://shop.example'
HOME = HOST + '/'


def page(rel, css='/wp-content/litespeed/css/a.css', js='/wp-content/litespeed/js/a.js'):
    marker = f'<meta name="agm-release" content="{rel}">' if rel else ''
    return f'<html><head>{marker}<link rel="stylesheet" id="x" href="{css}"><link rel="stylesheet" href="https://cdn.other/x.css"></head><body><script src="{js}"></script></body></html>'


def site(html_rel, css_rel, js_rel):
    css = f':root{{--agm-release:"{css_rel}"}}' if css_rel else '.a{color:red}'
    js = f'window.agmRelease="{js_rel}";' if js_rel else 'var a=1;'
    return {HOME: page(html_rel), HOST + '/wp-content/litespeed/css/a.css': css, HOST + '/wp-content/litespeed/js/a.js': js}


def fetcher(layers, calls=None):
    def f(url, via):
        if calls is not None: calls.append((url, via))
        l = layers.get(via)
        if l is None: return None
        body = l.get(url.replace(HOST, HOST) if url in l else url)
        return None if body is None else {'status': 200, 'body': body}
    return f


class Verify(unittest.TestCase):
    def test_all_fresh_both_layers(self):
        r = cv.verify([HOME], R, fetcher({'cdn': site(R, R, R), 'origin': site(R, R, R)}))
        self.assertTrue(r['ok']); self.assertFalse(r['partial'])

    def test_stale_html_is_not_verified_even_if_purge_returned(self):
        r = cv.verify([HOME], R, fetcher({'cdn': site(OLD, OLD, OLD)}), ('cdn',))
        self.assertFalse(r['ok']); self.assertIn('HTML da release ' + OLD, cv.summary(r)[0])

    def test_html_without_marker_is_stale(self):
        r = cv.verify([HOME], R, fetcher({'cdn': site(None, None, None)}), ('cdn',))
        self.assertFalse(r['ok']); self.assertIn('sem marcador', cv.summary(r)[0])

    def test_fresh_html_but_stale_aggregated_css(self):
        r = cv.verify([HOME], R, fetcher({'cdn': site(R, OLD, R)}), ('cdn',))
        self.assertFalse(r['ok']); self.assertIn('CSS referenciado', cv.summary(r)[0])

    def test_fresh_html_and_css_but_stale_js(self):
        r = cv.verify([HOME], R, fetcher({'cdn': site(R, R, OLD)}), ('cdn',))
        self.assertFalse(r['ok']); self.assertIn('JS referenciado', cv.summary(r)[0])

    def test_partial_invalidation_origin_fresh_cdn_stale(self):
        r = cv.verify([HOME], R, fetcher({'cdn': site(OLD, OLD, OLD), 'origin': site(R, R, R)}))
        self.assertFalse(r['ok']); self.assertTrue(r['partial'])

    def test_prefix_release_does_not_match(self):
        r = cv.verify([HOME], R, fetcher({'cdn': site(R, R + '1', R)}), ('cdn',))
        self.assertFalse(r['ok'])

    def test_minified_css_marker_forms(self):
        for body in (f':root{{--agm-release:"{R}"}}', f':root{{--agm-release: "{R}" ;}}', f':root{{--agm-release:{R}}}'):
            self.assertTrue(cv.css_marker(R).search(body), body)

    def test_provider_failure_is_error_not_ok(self):
        r = cv.verify([HOME], R, fetcher({'cdn': None}), ('cdn',))
        self.assertFalse(r['ok']); self.assertEqual(r['rows'][0]['layers']['cdn']['state'], 'error')

    def test_asset_fetch_failure_does_not_pass(self):
        s = site(R, R, R); del s[HOST + '/wp-content/litespeed/css/a.css']
        r = cv.verify([HOME], R, fetcher({'cdn': s}), ('cdn',))
        self.assertFalse(r['ok']); self.assertEqual(r['rows'][0]['layers']['cdn']['state'], 'error')

    def test_only_same_site_assets_and_no_query_strings_added(self):
        calls = []
        cv.verify([HOME], R, fetcher({'cdn': site(R, R, R)}, calls), ('cdn',))
        self.assertTrue(all('?' not in u for u, _ in calls)); self.assertNotIn(('https://cdn.other/x.css', 'cdn'), calls)


def release(manifest, results, purge_log):
    """archdeploy.Release without disk: only what verify_content/verify_reverted touch."""
    r = object.__new__(archdeploy.Release)
    r.manifest = {'content_verify': manifest}
    r.events = []
    r.journal = lambda state, **kw: r.events.append(state)
    r.wp = lambda *a, what: purge_log.append(a)
    r._kick = lambda c: r.events.append('kick')
    seq = iter(results)
    r._fetch = lambda c: (lambda url, via: next(seq))  # not used: verify is patched below
    return r


class Pipeline(unittest.TestCase):
    CV = {'urls': [HOME], 'release': R, 'wait_s': 0, 'poll_s': 0, 'rollback_wait_s': 0, 'fallback_purge': True}

    def run_with(self, fresh_after, fn):
        """fresh_after = number of verify() calls that return stale before one returns ok (None = never)."""
        purge = []; n = {'i': 0}
        def fake(urls, rel, fetch, layers):
            n['i'] += 1
            ok = fresh_after is not None and n['i'] > fresh_after
            st = 'ok' if ok else 'stale'
            return {'ok': ok, 'partial': False, 'release': rel, 'rows': [{'url': HOME, 'ok': ok, 'partial': False, 'layers': {'cdn': {'state': st, 'reason': 'cdn: ' + st}}}]}
        r = release(dict(self.CV), [], purge)
        with mock.patch.object(archdeploy.content_verify, 'verify', fake), mock.patch.object(archdeploy.time, 'sleep', lambda s: None):
            return r, purge, n, fn(r)

    def test_fresh_passes_without_any_purge(self):
        r, purge, n, _ = self.run_with(0, lambda r: r.verify_content())
        self.assertEqual(purge, []); self.assertEqual(r.events, ['kick', 'content-verified'])

    def test_stale_then_one_bounded_fallback_purge_then_ok(self):
        r, purge, n, _ = self.run_with(1, lambda r: r.verify_content())
        self.assertEqual(len(purge), 1); self.assertEqual(purge[0][:2], ('litespeed-purge', 'all')); self.assertIn('content-verified', r.events)

    def test_never_fresh_fails_closed_after_exactly_one_fallback(self):
        r = None
        with self.assertRaises(archdeploy.Abort) as cm:
            self.run_with(None, lambda r: r.verify_content())
        self.assertIn('nao e da release', str(cm.exception))

    def test_fallback_purge_count_is_bounded(self):
        purge = []
        r = release(dict(self.CV), [], purge)
        fake = lambda urls, rel, fetch, layers: {'ok': False, 'partial': True, 'release': rel, 'rows': [{'url': HOME, 'ok': False, 'partial': True, 'layers': {'cdn': {'state': 'stale', 'reason': 'x'}}}]}
        with mock.patch.object(archdeploy.content_verify, 'verify', fake), mock.patch.object(archdeploy.time, 'sleep', lambda s: None):
            with self.assertRaises(archdeploy.Abort) as cm: r.verify_content()
        self.assertEqual(len(purge), 1); self.assertIn('invalidacao parcial', str(cm.exception))

    def test_route_proven_fresh_is_not_fetched_again(self):
        calls = []
        def fake(urls, rel, fetch, layers):
            calls.append([cv.normalize(u)['url'] for u in urls])
            ok = len(calls) > 1  # first poll: home stale, cart fresh; second: home fresh
            rows = [{'url': cv.normalize(u)['url'], 'ok': (cv.normalize(u)['url'] == CART) or ok, 'partial': False, 'layers': {'cdn': {'state': 'ok', 'reason': 'x'}}} for u in urls]
            return {'ok': all(r['ok'] for r in rows), 'partial': False, 'release': rel, 'rows': rows}
        r = release({**self.CV, 'urls': [HOME, {'url': CART, 'private': True}], 'wait_s': 30}, [], [])
        with mock.patch.object(archdeploy.content_verify, 'verify', fake), mock.patch.object(archdeploy.time, 'sleep', lambda s: None):
            r.verify_content()
        self.assertEqual(calls, [[HOME, CART], [HOME]])

    def test_without_manifest_block_nothing_happens(self):
        r = release(None, [], []); r.manifest = {}
        r.verify_content(); r.verify_reverted(); self.assertEqual(r.events, [])

    def test_rollback_requires_new_release_gone(self):
        purge = []; r = release(dict(self.CV), [], purge)
        stale_new = lambda urls, rel, fetch, layers: {'ok': True, 'partial': False, 'release': rel, 'rows': [{'url': HOME, 'ok': True, 'partial': False, 'layers': {'cdn': {'state': 'ok', 'reason': 'x'}}}]}
        with mock.patch.object(archdeploy.content_verify, 'verify', stale_new), mock.patch.object(archdeploy.time, 'sleep', lambda s: None):
            with self.assertRaises(archdeploy.Abort) as cm: r.verify_reverted()
        self.assertIn('ainda servem a release revertida', str(cm.exception)); self.assertEqual(len(purge), 1)
        gone = lambda urls, rel, fetch, layers: {'ok': False, 'partial': False, 'release': rel, 'rows': [{'url': HOME, 'ok': False, 'partial': False, 'layers': {'cdn': {'state': 'stale', 'reason': 'x'}}}]}
        r2 = release(dict(self.CV), [], []);
        with mock.patch.object(archdeploy.content_verify, 'verify', gone):
            r2.verify_reverted()
        self.assertEqual(r2.events, ['rollback-content-verified'])


CART = HOST + '/cart/'


def route_site(url, html_rel, css_rel, js_rel, headers=None):
    d = site(html_rel, css_rel, js_rel); d[url] = d.pop(HOME); return d


class RouteContracts(unittest.TestCase):
    """Per-route asset contracts: absent-by-design is not the same as stale; private routes must not be served from a shared cache."""
    def run_route(self, contract, css_rel, js_rel, html_rel=R, headers=None):
        layers = {'cdn': route_site(contract['url'], html_rel, css_rel, js_rel)}
        base = fetcher(layers)
        def f(url, via):
            r = base(url, via)
            if r and url == contract['url'] and headers: r['headers'] = headers
            return r
        return cv.verify([contract], R, f, ('cdn',))

    ABSENT = {'url': CART, 'name': 'cart', 'assets': {'css': 'required', 'js': 'absent'}}

    def test_absent_by_design_is_ok_when_no_marker_anywhere(self):
        r = self.run_route(self.ABSENT, R, None); self.assertTrue(r['ok']); self.assertIn('JS ausente por contrato', cv.summary(r)[0])

    def test_absent_asset_carrying_old_release_is_stale_not_absent(self):
        r = self.run_route(self.ABSENT, R, OLD); self.assertFalse(r['ok']); self.assertIn('outra release', cv.summary(r)[0])

    def test_absent_asset_carrying_current_release_violates_contract(self):
        r = self.run_route(self.ABSENT, R, R); self.assertFalse(r['ok']); self.assertIn('deveria estar ausente', cv.summary(r)[0])

    def test_required_asset_missing_marker_is_stale(self):
        r = self.run_route({'url': CART, 'name': 'cart'}, R, None); self.assertFalse(r['ok']); self.assertIn('não contém a release', cv.summary(r)[0])

    def test_required_asset_with_old_release_names_it(self):
        r = self.run_route({'url': CART, 'name': 'cart'}, OLD, R); self.assertFalse(r['ok']); self.assertIn(OLD, cv.summary(r)[0])

    def test_private_route_served_from_shared_cache_fails(self):
        c = {'url': CART, 'name': 'cart', 'private': True}
        r = self.run_route(c, R, R, headers={'x-litespeed-cache': 'hit;'}); self.assertFalse(r['ok']); self.assertIn('servida do cache', cv.summary(r)[0])
        r = self.run_route(c, R, R, headers={'cf-cache-status': 'HIT;'}); self.assertFalse(r['ok'])
        r = self.run_route(c, R, R, headers={'cache-control': 'public, max-age=60;'}); self.assertFalse(r['ok'])
        r = self.run_route(c, R, R, headers={'cache-control': 'no-store, no-cache, must-revalidate;', 'cf-cache-status': 'DYNAMIC;'}); self.assertTrue(r['ok'])

    def test_route_specific_html_marker(self):
        c = {'url': CART, 'name': 'cart', 'html_markers': ['woocommerce-cart-form']}
        r = self.run_route(c, R, R); self.assertFalse(r['ok']); self.assertIn('trecho esperado da rota cart', cv.summary(r)[0])

    def test_redirect_by_design_and_any_mode(self):
        c = {'url': CART, 'name': 'checkout', 'status': [302], 'private': True}
        f = lambda url, via: {'status': 302, 'body': '', 'headers': {'cf-cache-status': 'dynamic;'}}
        self.assertTrue(cv.verify([c], R, f, ('cdn',))['ok'])
        g = lambda url, via: {'status': 302, 'body': '', 'headers': {'x-litespeed-cache': 'hit;'}}
        self.assertFalse(cv.verify([c], R, g, ('cdn',))['ok'])
        h = lambda url, via: {'status': 200, 'body': '', 'headers': {}}
        self.assertFalse(cv.verify([c], R, h, ('cdn',))['ok'])  # 200 nao esta no contrato
        r = self.run_route({'url': CART, 'name': 'x', 'assets': {'css': 'any', 'js': 'any'}}, None, None); self.assertTrue(r['ok'])

    def test_discovered_url_comes_from_a_verified_page_and_skips_when_absent(self):
        shop = {'url': HOME, 'name': 'shop'}
        e = {'name': 'product', 'discover': {'from': HOME, 'pattern': r'href="(https://shop\.example/produto/[^"]+)"'}}
        f = lambda url, via: {'status': 200, 'body': '<a href="https://shop.example/produto/x/">x</a>'}
        out, skipped = cv.resolve([shop, e], f); self.assertEqual([o['url'] for o in out], [HOME, 'https://shop.example/produto/x/']); self.assertEqual(skipped, [])
        g = lambda url, via: {'status': 200, 'body': 'sem produtos'}
        out, skipped = cv.resolve([shop, e], g); self.assertEqual(len(out), 1); self.assertEqual(skipped, ['product'])

    def test_plain_string_keeps_storefront_default(self):
        r = cv.verify([HOME], R, fetcher({'cdn': site(R, R, R)}), ('cdn',)); self.assertTrue(r['ok']); self.assertEqual(r['rows'][0]['route'], HOME)


if __name__ == '__main__':
    unittest.main()
