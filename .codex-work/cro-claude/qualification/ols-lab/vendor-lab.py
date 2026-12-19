#!/usr/bin/env python3
"""MUNDO-46 vendor qualification (lab only; never touches production): for each third-party update, from the PRODUCTION versions:
baseline smoke -> upgrade -> smoke -> rollback to the production version -> smoke, plus DB table/option diff and PHP log delta.
Plugins are official wordpress.org zips with pinned sha256; nothing bundled is edited. Needs the OpenLiteSpeed lab (ols-lab.sh up)."""
import hashlib, http.cookiejar, json, os, re, subprocess, sys, time, urllib.request, urllib.parse
PROFILE = os.environ.get('LAB_PROFILE', 'ols83')  # prod85 = PHP 8.5.14 + WP 7.2 (same as production); ols83 = OpenLiteSpeed lab
ROOT, WPU, GRP, PHPBIN = ('/var/www/html', 'www-data', 'www-data', 'php') if PROFILE == 'prod85' else ('/var/www/vhosts/localhost/html', 'nobody', 'nogroup', '/usr/local/lsws/lsphp83/bin/php')
N = os.environ.get('LAB_NAME', 'mm-ols'); PORT = dict(l.strip().split('=') for l in open(f'/tmp/{N}.env'))['PORT']
Z = os.environ['ZIPS']; CORE = os.environ.get('CORE_TREE'); OUT = os.environ['OUT']
PINS = {'woocommerce.11.3.2': 'fc14c4f29b37', 'woocommerce.11.4.1': '6070f03b5395', 'elementor.4.4.2': 'e767e637b892', 'elementor.4.4.3': 'f4132615ab68',
        'hostinger.3.0.84': 'de59c0fad092', 'hostinger.3.0.87': '24adfe0a37f7', 'google-listings-and-ads.3.11.0': '42066971c64a', 'google-listings-and-ads.3.13.0': 'cbe062f8da26',
        'woo-checkout-field-editor-pro.2.2.1': '05a8f4c0c17a', 'woo-checkout-field-editor-pro.2.2.2': '997c29df9ecf'}
for k, v in PINS.items():
    assert hashlib.sha256(open(f'{Z}/{k}.zip', 'rb').read()).hexdigest().startswith(v), 'zip hash mismatch ' + k
def sh(*a): return subprocess.run(a, capture_output=True, text=True)
def wp(*a, ok=False):
    r = sh('docker', 'exec', '-u', 'nobody', '-w', '/var/www/vhosts/localhost/html', f'{N}-web', 'php', '-d', 'memory_limit=1G', '/tmp/wp-cli.phar', '--path=/var/www/vhosts/localhost/html', *a)
    return (r.returncode == 0, r.stdout + r.stderr) if ok else r.stdout.strip()
def put(zipname):
    sh('docker', 'cp', f'{Z}/{zipname}.zip', f'{N}-web:/tmp/{zipname}.zip'); sh('docker', 'exec', f'{N}-web', 'chmod', '644', f'/tmp/{zipname}.zip')
    return wp('plugin', 'install', f'/tmp/{zipname}.zip', '--force', ok=True)
jar = http.cookiejar.CookieJar(); op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(jar))
def get(path, post=None):
    r = urllib.request.Request(f'http://127.0.0.1:{PORT}{path}', headers={'Host': f'127.0.0.1:{PORT}'}, data=urllib.parse.urlencode(post).encode() if post else None)
    try:
        with op.open(r, timeout=60) as f: return f.status, f.read().decode(errors='replace')
    except urllib.error.HTTPError as e: return e.code, e.read().decode(errors='replace')
    except Exception as e: return 0, str(e)
BAD = re.compile(r'(Fatal error|Parse error|Uncaught (Error|Exception|TypeError)|There has been a critical error|Stack trace:)')
def login():
    jar.clear(); jar.set_cookie(http.cookiejar.Cookie(0, 'wordpress_test_cookie', 'WP Cookie check', None, False, '127.0.0.1', False, False, '/', True, False, None, True, None, None, {}))
    get('/wp-login.php', {'log': 'admin', 'pwd': 'lab-admin-pass', 'wp-submit': 'Log In', 'testcookie': '1'})
# DB operations go through the DB container (the Apache WordPress image has no mysql client, so `wp db` would silently do nothing there).
def dbq(sql): return sh('docker', 'exec', f'{N}-db', 'mariadb', '-uroot', '-plab', '-N', 'wp', '-e', sql).stdout
def dbsh(cmd): r = sh('docker', 'exec', f'{N}-db', 'sh', '-c', cmd); assert r.returncode == 0, 'db op failed: ' + cmd + r.stderr[:200]; return r
def dblog(): return sh('docker', 'exec', f'{N}-web', 'sh', '-c', 'cat /var/www/vhosts/localhost/html/wp-content/debug.log 2>/dev/null | wc -l').stdout.strip()
def state():
    tables = sorted(dbq("SELECT table_name FROM information_schema.tables WHERE table_schema='wp'").split())
    opts = sorted(dbq("SELECT option_name FROM wp_options WHERE autoload IN ('yes','on') AND option_name NOT LIKE '\\_transient%' AND option_name NOT LIKE '\\_site\\_transient%'").split())
    return tables, opts
def smoke(tag):
    login(); res = {}
    pages = {'home': '/', 'rest-index': '/?rest_route=/', 'wc-rest-system': '/?rest_route=/wc/store/v1/products', 'shop': wp('eval', 'echo wp_parse_url(get_permalink(wc_get_page_id("shop")),PHP_URL_QUERY)?"/?".wp_parse_url(get_permalink(wc_get_page_id("shop")),PHP_URL_QUERY):"/";'),
             'cart': '/?' + wp('eval', 'echo wp_parse_url(wc_get_page_permalink("cart"),PHP_URL_QUERY);'), 'checkout': '/?' + wp('eval', 'echo wp_parse_url(wc_get_page_permalink("checkout"),PHP_URL_QUERY);'),
             'product': '/?' + wp('eval', 'echo wp_parse_url(get_permalink(wc_get_products(["limit"=>1,"return"=>"ids"])[0]),PHP_URL_QUERY);'),
             'admin-dashboard': '/wp-admin/', 'admin-plugins': '/wp-admin/plugins.php', 'admin-wc-settings': '/wp-admin/admin.php?page=wc-settings', 'admin-wc-orders': ('/wp-admin/admin.php?page=wc-orders' if ORDERS == 'hpos' else '/wp-admin/edit.php?post_type=shop_order'),
             'admin-wc-home': '/wp-admin/admin.php?page=wc-admin', 'admin-gla': '/wp-admin/admin.php?page=wc-admin&path=%2Fgoogle%2Fstart', 'admin-hostinger': '/wp-admin/admin.php?page=hostinger', 'admin-elementor': '/wp-admin/admin.php?page=elementor'}
    pid = wp('eval', 'echo wc_get_products(["limit"=>1,"return"=>"ids"])[0];'); get('/?add-to-cart=' + pid)
    for k, path in pages.items():
        s, b = get(path); res[k] = {'status': s, 'bad': bool(BAD.search(b)), 'len': len(b)}
        if os.environ.get('DEBUG_STORAGE'): print('  smoke', tag, k, 'hpos-option:', wp('option', 'get', 'woocommerce_custom_orders_table_enabled')[-3:], flush=True)
    s, b = get(pages['checkout']); res['checkout']['has_form'] = 'woocommerce-checkout' in b or 'wc-block-checkout' in b
    rates = wp('eval', '$p=wc_get_products(["limit"=>1])[0];$pkg=["contents"=>[["data"=>$p,"quantity"=>1,"line_total"=>19.9,"line_tax"=>0,"line_subtotal"=>19.9,"line_subtotal_tax"=>0,"product_id"=>$p->get_id(),"variation_id"=>0]],"contents_cost"=>19.9,"applied_coupons"=>[],"user"=>["ID"=>0],"destination"=>["country"=>"BR","state"=>"SP","postcode"=>"01000-000","city"=>"SP","address"=>"x","address_1"=>"x","address_2"=>""],"cart_subtotal"=>19.9];$r=WC()->shipping()->calculate_shipping_for_package($pkg);echo count($r["rates"]).":".implode(",",array_map(fn($x)=>$x->get_label()."=".$x->get_cost(),$r["rates"]));').strip().splitlines()[-1:]
    res['shipping'] = {'status': 200, 'bad': False, 'rates': rates[0] if rates else '', 'method_visible': bool(rates) and rates[0] == '1:Entrega lab=12.50'}  # zona + método + custo recalculado pelo motor de frete
    res['elementor_data_md5'] = wp('eval', 'echo md5((string)get_post_meta((int)get_option("lab_el_page"),"_elementor_data",true));')
    out = wp('eval', '$o=wc_create_order();$o->add_product(wc_get_products(["limit"=>1])[0],2);$o->set_payment_method("cod");$o->set_billing_email("lab@example.test");$o->calculate_totals();$o->payment_complete();$o->update_status("completed");echo $o->get_id().":".$o->get_status().":".$o->get_total();')
    res['order'] = out; res['order_ok'] = bool(re.fullmatch(r'\d+:completed:[\d.]+', out.strip().splitlines()[-1] if out.strip() else ''))
    res['ok'] = res['shipping']['method_visible'] and all(v['status'] == 200 and not v['bad'] for k, v in res.items() if isinstance(v, dict) and k not in ('admin-gla', 'admin-hostinger', 'admin-elementor')) and res['order_ok'] and res['checkout'].get('has_form', False)
    # plugin admin pages: 200 or a normal WP redirect/403 for inactive plugin, but never a fatal
    res['plugin_admin_no_fatal'] = all(not res[k]['bad'] for k in ('admin-gla', 'admin-hostinger', 'admin-elementor'))
    res['plugin_admin_status'] = {k: res[k]['status'] for k in ('admin-gla', 'admin-hostinger', 'admin-elementor')}
    return res
def base():
    dbsh('mariadb -uroot -plab -e "DROP DATABASE IF EXISTS wp; CREATE DATABASE wp"'); wp('core', 'install', f'--url=http://127.0.0.1:{PORT}', '--title=lab', '--admin_user=admin', '--admin_password=lab-admin-pass', '--admin_email=a@example.test', '--skip-email')
    sh('docker', 'exec', f'{N}-web', 'sh', '-c', "cd /var/www/vhosts/localhost/html && rm -rf wp-content/plugins/{woocommerce,elementor,hostinger,google-listings-and-ads,archgti-mundom-core} wp-content/mu-plugins/*.php && chown -R nobody:nogroup wp-content && chmod -R u+w wp-content")
    if os.environ.get('ORDERS', 'hpos') == 'cpt':  # CPT mode for real: WooCommerce's `woocommerce_newly_installed` hook turns HPOS on at the first admin load of a new shop unless this filter says no
        sh('docker', 'exec', f'{N}-web', 'sh', '-c', "mkdir -p /var/www/vhosts/localhost/html/wp-content/mu-plugins && echo '<?php add_filter(\"woocommerce_enable_hpos_by_default_for_new_shops\", \"__return_false\");' > /var/www/vhosts/localhost/html/wp-content/mu-plugins/lab-cpt.php && chown -R nobody:nogroup /var/www/vhosts/localhost/html/wp-content/mu-plugins")
    for c in ('WP_DEBUG', 'WP_DEBUG_LOG'): wp('config', 'set', c, 'true', '--raw')
    wp('config', 'set', 'WP_DEBUG_DISPLAY', 'false', '--raw'); wp('option', 'update', 'permalink_structure', '')
    for z in ('woocommerce.11.3.2', 'elementor.4.4.2', 'hostinger.3.0.84', 'google-listings-and-ads.3.11.0'): put(z)
    ok, o = wp('plugin', 'activate', 'woocommerce', ok=True); wp('wc', 'hpos', 'disable' if os.environ.get('ORDERS', 'hpos') == 'cpt' else 'enable', ok=True); wp('eval', 'WC_Install::create_pages();')
    wp('option', 'update', 'woocommerce_cod_settings', '{"enabled":"yes"}', '--format=json')
    wp('option', 'update', 'woocommerce_default_country', 'BR:SP'); wp('option', 'update', 'woocommerce_ship_to_countries', ''); wp('option', 'update', 'woocommerce_default_customer_address', 'base')
    wp('eval', '$z=new WC_Shipping_Zone();$z->set_zone_name("Brasil");$z->add_location("BR","country");$z->save();$i=$z->add_shipping_method("flat_rate");update_option("woocommerce_flat_rate_".$i."_settings",["title"=>"Entrega lab","tax_status"=>"none","cost"=>"12.50"]);')
    wp('wc', 'product', 'create', '--name=Lab product', '--type=simple', '--regular_price=19.90', '--status=publish', '--user=admin')
    print('checkout page id:', wp('eval', 'echo wc_get_page_id("checkout");'), flush=True)
    act = {}
    for p in ('elementor', 'hostinger', 'google-listings-and-ads'): act[p] = wp('plugin', 'activate', p, ok=True)[1].strip().splitlines()[-1][:160]
    el = wp('post', 'create', '--post_type=page', '--post_status=publish', '--post_title=Lab Elementor', '--porcelain'); wp('option', 'update', 'lab_el_page', el)
    wp('post', 'meta', 'update', el, '_elementor_data', '[{"id":"a1b2c3d4","elType":"section","settings":[],"elements":[{"id":"e5f6a7b8","elType":"column","settings":{"_column_size":100},"elements":[{"id":"c9d0e1f2","elType":"widget","widgetType":"heading","settings":{"title":"Lab ok"},"elements":[]}]}]}]', '--user=admin'); wp('post', 'meta', 'update', el, '_elementor_edit_mode', 'builder', '--user=admin')
    if CORE:
        sh('docker', 'exec', f'{N}-web', 'rm', '-rf', '/tmp/core'); sh('docker', 'cp', CORE, f'{N}-web:/var/www/vhosts/localhost/html/wp-content/plugins/archgti-mundom-core')
        sh('docker', 'exec', f'{N}-web', 'chown', '-R', 'nobody:nogroup', '/var/www/vhosts/localhost/html/wp-content/plugins/archgti-mundom-core'); act['archgti-mundom-core'] = wp('plugin', 'activate', 'archgti-mundom-core', ok=True)[1].strip().splitlines()[-1][:160]
    return act
report = {'at': time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime()), 'lab': {'php': sh('docker', 'exec', f'{N}-web', PHPBIN, '-v').stdout.split('\n')[0], 'profile': PROFILE, 'note': 'prod85 = same PHP patch and WP as production (8.5.14 / 7.2); ols83 = OpenLiteSpeed lab, PHP 8.3'}, 'activation': base()}
report['wp'] = wp('core', 'version'); report['versions0'] = wp('plugin', 'list', '--fields=name,version,status', '--format=csv')
sh('docker', 'exec', f'{N}-web', 'sh', '-c', 'cd /var/www/vhosts/localhost/html && php /tmp/wp-cli.phar db export /tmp/base.sql --path=. --allow-root >/dev/null 2>&1 || true')
dbsh('mariadb-dump -uroot -plab wp > /tmp/base.sql')
T = [('hostinger', 'hostinger.3.0.84', 'hostinger.3.0.87'), ('google-listings-and-ads', 'google-listings-and-ads.3.11.0', 'google-listings-and-ads.3.13.0'),
     ('woo-checkout-field-editor-pro', 'woo-checkout-field-editor-pro.2.2.1', 'woo-checkout-field-editor-pro.2.2.2'), ('woocommerce', 'woocommerce.11.3.2', 'woocommerce.11.4.1'), ('elementor', 'elementor.4.4.2', 'elementor.4.4.3')]
report['targets'] = {}
ONLY = [x for x in os.environ.get('ONLY', '').split(',') if x]; ORDERS = os.environ.get('ORDERS', 'hpos'); report['orders_storage'] = ORDERS
for slug, old, new in [t for t in T if not ONLY or t[0] in ONLY]:
    dbsh('mariadb -uroot -plab -e "DROP DATABASE wp; CREATE DATABASE wp" && mariadb -uroot -plab wp < /tmp/base.sql'); put(old); wp('plugin', 'activate', slug, ok=True)
    sh('docker', 'exec', f'{N}-web', 'sh', '-c', ': > /var/www/vhosts/localhost/html/wp-content/debug.log')
    want = {'cpt': 'no', 'hpos': 'yes'}[ORDERS]
    def force_storage():
        r = wp('option', 'update', 'woocommerce_custom_orders_table_enabled', want, ok=True)
        if os.environ.get('DEBUG_STORAGE'): print('force', want, '->', str(r)[:160].replace(chr(10), ' | '), '| now', wp('option', 'get', 'woocommerce_custom_orders_table_enabled')[-20:], flush=True)  # may refuse when orders are out of sync: the ACTUAL mode is recorded per phase below
    def actual(): return {'yes': 'hpos', 'no': 'cpt'}.get(wp('option', 'get', 'woocommerce_custom_orders_table_enabled'), 'unknown')
    force_storage()
    l0 = dblog(); s0 = smoke('baseline'); t0, o0 = state(); phases = [actual()]  # modo REAL em uso por fase, não a flag pedida
    okU, outU = put(new); wp('plugin', 'activate', slug, ok=True); wp('cache', 'flush'); wp('action-scheduler', 'run', ok=True)
    force_storage(); s1 = smoke('upgraded'); phases.append(actual()); t1, o1 = state(); l1 = dblog()
    okR, outR = put(old); wp('plugin', 'activate', slug, ok=True); force_storage(); s2 = smoke('rollback'); phases.append(actual()); t2, o2 = state(); l2 = dblog()
    fatals = sh('docker', 'exec', f'{N}-web', 'sh', '-c', "grep -E 'PHP (Fatal|Parse)' /var/www/vhosts/localhost/html/wp-content/debug.log 2>/dev/null | cut -c1-300 | tail -3; : > /var/www/vhosts/localhost/html/wp-content/debug.log").stdout.strip()
    if len(set(phases)) != 1 or phases[0] != ORDERS: report.setdefault('storage_mismatch', []).append({slug: phases}); print('STORAGE MISMATCH', slug, phases, 'wanted', ORDERS, flush=True)
    report['targets'][slug] = {'orders_storage_actual': phases[0] if len(set(phases)) == 1 else 'mixed:' + '/'.join(phases), 'orders_storage_phases': phases, 'orders_storage_wanted': ORDERS, 'from': old, 'to': new, 'baseline_ok': s0['ok'] and s0['plugin_admin_no_fatal'], 'upgrade_installed': okU, 'upgrade_ok': s1['ok'] and s1['plugin_admin_no_fatal'], 'rollback_installed': okR,
        'rollback_ok': s2['ok'] and s2['plugin_admin_no_fatal'], 'tables_added': sorted(set(t1) - set(t0)), 'tables_removed': sorted(set(t0) - set(t1)), 'options_added': sorted(set(o1) - set(o0))[:40], 'options_removed': sorted(set(o0) - set(o1))[:40],
        'after_rollback_tables_extra_vs_baseline': sorted(set(t2) - set(t0)), 'php_fatal_lines_in_log': fatals, 'plugin_admin_status': {'baseline': s0['plugin_admin_status'], 'upgraded': s1['plugin_admin_status'], 'rollback': s2['plugin_admin_status']},
        'elementor_data_stable': s0['elementor_data_md5'] == s1['elementor_data_md5'] == s2['elementor_data_md5'] and bool(s0['elementor_data_md5']), 'shipping_visible': [s0['shipping']['method_visible'], s1['shipping']['method_visible'], s2['shipping']['method_visible']], 'smoke': {'baseline': {k: v for k, v in s0.items() if k in ('home', 'checkout', 'order', 'order_ok')}, 'upgraded': {k: v for k, v in s1.items() if k in ('home', 'checkout', 'order', 'order_ok')}, 'rollback': {k: v for k, v in s2.items() if k in ('home', 'checkout', 'order', 'order_ok')}}}
    print(slug, {k:(v['status'],v['bad']) for k,v in s0.items() if isinstance(v,dict) and 'status' in v and (v['status']!=200 or v['bad'])}, s0['order_ok'], s0['checkout'], 'baseline', report['targets'][slug]['baseline_ok'], 'upgrade', report['targets'][slug]['upgrade_ok'], 'rollback', report['targets'][slug]['rollback_ok'], 'tables+', len(report['targets'][slug]['tables_added']), flush=True)
json.dump(report, open(OUT, 'w'), indent=1, ensure_ascii=False)
sys.exit(1 if report.get('storage_mismatch') else 0)  # a lab that did not run in the requested order-storage mode proves nothing
