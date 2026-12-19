#!/usr/bin/env python3
"""MUNDO-234 end-to-end in the OpenLiteSpeed lab (real LiteSpeed Cache 7.9.4, real aggregated CSS/JS, real loopback verification).
Scenarios: (A) normal deploy swap -> verified; (B) purge request lost N times (provider hook returns, nothing reaches LiteSpeed) -> bounded retry -> verified; (C) purge always lost -> failed, never writes asset_release;
(D) pipeline content_verify (archdeploy.verify_content) against the same lab incl. its bounded fallback. Prints PASS/FAIL lines; exit!=0 on any FAIL."""
import json, os, re, subprocess, sys, time, shutil, tempfile, urllib.request
HERE = os.path.dirname(os.path.abspath(__file__)); DEPLOY = os.path.abspath(HERE + '/../../deploy')
sys.path.insert(0, DEPLOY)
import content_verify
N = os.environ.get('LAB_NAME', 'mm-ols'); PORT = dict(l.strip().split('=') for l in open(f'/tmp/{N}.env'))['PORT']
CORE = os.environ['CORE_TREE']              # the NEW tree (alpha.36)
NEW = re.search(r"ARCHGTI_MUNDOM_VERSION', '([^']+)'", open(CORE + '/archgti-mundom-core.php').read()).group(1); OLD = '1.2.0-alpha.35'
fails = 0
def ok(name, cond, extra=''):
    global fails; fails += 0 if cond else 1; print(('PASS ' if cond else 'FAIL ') + name + (' | ' + str(extra) if extra and not cond else ''))
def sh(*a, **k): return subprocess.run(a, capture_output=True, text=True, **k)
def wp(*a): return sh('docker', 'exec', '-u', 'nobody', '-w', '/var/www/vhosts/localhost/html', f'{N}-web', 'php', '/tmp/wp-cli.phar', '--path=/var/www/vhosts/localhost/html', *a).stdout.strip()
def sync_state(): return json.loads(wp('option', 'get', 'archgti_mundom_release_sync', '--format=json') or '{}')
def get(path, host='127.0.0.1'):
    r = urllib.request.Request(f'http://127.0.0.1:{PORT}{path}', headers={'Host': host})
    try:
        with urllib.request.urlopen(r, timeout=20) as f: return f.status, dict(f.headers), f.read().decode(errors='replace')
    except Exception as e: return 0, {}, str(e)
def deploy_tree(version):
    d = tempfile.mkdtemp(); t = d + '/archgti-mundom-core'; shutil.copytree(CORE, t)
    for rel in ('archgti-mundom-core.php', 'assets/frontend/commerce.css', 'assets/frontend/commerce.js'):
        f = f'{t}/{rel}'; txt = open(f).read().replace(NEW, version); open(f, 'w').write(txt)
    sh('tar', 'czf', d + '/c.tgz', '-C', d, 'archgti-mundom-core'); sh('docker', 'cp', d + '/c.tgz', f'{N}-web:/tmp/c.tgz')
    sh('docker', 'exec', f'{N}-web', 'sh', '-c', 'cd /var/www/vhosts/localhost/html/wp-content/plugins && rm -rf archgti-mundom-core && tar xzf /tmp/c.tgz && chown -R nobody:nogroup archgti-mundom-core')
    shutil.rmtree(d); wp('plugin', 'activate', 'archgti-mundom-core')
MU = r'''<?php
// lab harness: storefront stand-in that enqueues the Core's real release-marked assets, and a controllable "purge header dropped" fault
add_action('wp_enqueue_scripts',function(){if(!defined('ARCHGTI_MUNDOM_VERSION'))return;$u=plugins_url('archgti-mundom-core/assets/frontend/');wp_enqueue_style('ac-commerce',$u.'commerce.css',[],ARCHGTI_MUNDOM_VERSION);wp_enqueue_script('ac-commerce-js',$u.'commerce.js',[],ARCHGTI_MUNDOM_VERSION,['in_footer'=>true]);},20);
add_action('litespeed_purge_all',function(){$n=(int)get_option('lab_drop_purge',0);if($n!==0){remove_action('litespeed_purge_all','LiteSpeed\\Purge::purge_all');if($n>0)update_option('lab_drop_purge',$n-1);}},0);
'''
def mu():
    sh('docker', 'exec', f'{N}-web', 'sh', '-c', f"mkdir -p /var/www/vhosts/localhost/html/wp-content/mu-plugins && cat > /var/www/vhosts/localhost/html/wp-content/mu-plugins/lab-e2e.php <<'P'\n{MU}\nP\nchown nobody:nogroup /var/www/vhosts/localhost/html/wp-content/mu-plugins/lab-e2e.php")
def marker(): s, h, b = get('/'); m = re.search(r'agm-release" content="([^"]+)"', b); return (m.group(1) if m else None), h.get('X-LiteSpeed-Cache') or h.get('x-litespeed-cache')
def fresh_start(drop):
    wp('option', 'update', 'lab_drop_purge', str(drop)); [wp('option', 'delete', o) for o in ('archgti_mundom_release_sync', 'archgti_mundom_last_release_purge', 'archgti_mundom_release_sync_lock')]
    wp('option', 'update', 'archgti_mundom_asset_release', OLD)
    deploy_tree(OLD); wp('litespeed-purge', 'all'); wp('option', 'update', 'litespeed.purge.queue', '-1')
    for _ in range(3): marker()
    m, c = marker(); ok(f'baseline serves {OLD} from cache', m == OLD and (c or '').lower() == 'hit', (m, c))
def swap_and_run(wait_s=60):
    deploy_tree(NEW)                                  # the "deploy": files swapped, caches untouched (stale)
    m, c = marker(); ok('after swap, normal URL still serves the previous release (the problem)', m == OLD and (c or '').lower() == 'hit', (m, c))
    t0 = time.time(); last = None
    while time.time() - t0 < wait_s:
        get('/wp-admin/admin-ajax.php')               # uncached PHP request: the only thing that can start the sync (cached pages never run PHP)
        st = sync_state().get('status'); last = st
        if st in ('verified', 'failed'): break
        time.sleep(4)
    return last

mu(); wp('plugin', 'activate', 'archgti-mundom-core')
wp('option', 'update', 'home', 'http://127.0.0.1'); wp('option', 'update', 'siteurl', 'http://127.0.0.1')
wp('litespeed-option', 'set', 'optm-css_comb', 'true'); wp('litespeed-option', 'set', 'optm-js_comb', 'true'); wp('litespeed-option', 'set', 'optm-css_min', 'true'); wp('litespeed-option', 'set', 'optm-js_min', 'true')
print('== A: normal deploy')
fresh_start(0); st = swap_and_run()
ok('A: reaches verified', st == 'verified', sync_state()); ok('A: asset_release written only after verification', wp('option', 'get', 'archgti_mundom_asset_release') == NEW)
m, c = marker(); ok('A: normal cached URL serves the new release', m == NEW, (m, c)); s = sync_state(); ok('A: single purge request (no repeated flush)', s.get('attempts') == 1, s)
res = content_verify.verify([f'http://127.0.0.1/'], NEW, lambda u, via: (lambda r: {'status': r[0], 'body': r[2]})(get(u.replace('http://127.0.0.1', ''), '127.0.0.1')), ('cdn',)); ok('A: external verifier agrees (HTML+aggregated CSS+JS)', res['ok'], content_verify.summary(res))
print('== B: purge header dropped twice, then delivered')
fresh_start(2); st = swap_and_run(150)
s = sync_state(); ok('B: recovers to verified within bounds', st == 'verified' and s.get('attempts') in (3, 4), s); m, c = marker(); ok('B: normal URL serves the new release', m == NEW, (m, c))
print('== C: purge always dropped')
fresh_start(-1); st = swap_and_run(200)
s = sync_state(); ok('C: ends failed, attempts bounded at 4', st == 'failed' and s.get('attempts') == 4, s); ok('C: asset_release NOT written', wp('option', 'get', 'archgti_mundom_asset_release') == OLD)
before = s.get('attempts'); [get('/wp-admin/admin-ajax.php') for _ in range(3)]; ok('C: stays quiet after failing (no loop)', sync_state().get('attempts') == before)
wp('option', 'update', 'lab_drop_purge', '0')
print('== D: pipeline fallback (CLI purge) recovers what the sync could not')
wp('litespeed-purge', 'all'); wp('option', 'update', 'litespeed.purge.queue', '-1'); time.sleep(1); get('/'); m, c = marker(); ok('D: after the single contingency purge normal URL serves the new release', m == NEW, (m, c))
print('FAILS', fails); sys.exit(1 if fails else 0)
