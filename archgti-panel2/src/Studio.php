<?php
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

/**
 * Estúdio: hospeda os editores originais do Marketing Engine (modelos com visualização e fluxos com simulação)
 * num documento próprio do ArchPanel. Mesmos arquivos, mesma API agme/v1 e mesmas permissões; sem wp-admin.
 */
final class Studio {
    public const KINDS = ['modelos' => 'Modelos de e-mail', 'automacoes' => 'Automações'];

    public static function url(string $kind, string $id = ''): string { return Routing::url('estudio/' . $kind) . ($id !== '' ? '?id=' . $id : ''); }

    public static function available(): bool { return function_exists('agme_block_types') && defined('AGME_CAP'); }

    /** Configuração no mesmo formato que o Marketing Engine entrega às próprias telas. */
    private static function config(string $kind, int $id): array {
        $base = ['rest' => rest_url('agme/v1'), 'nonce' => wp_create_nonce('wp_rest')];
        $editor = static fn(string $k) => self::url($k) . '?id=__ID__';
        if ($kind === 'automacoes') return $base + ['id' => $id, 'listUrl' => self::url('automacoes'), 'editorUrl' => $editor('automacoes'), 'templatesUrl' => self::url('modelos')];
        agme_seed_templates();
        $brand = agme_brand();
        $starters = [];
        foreach (agme_starters() as $slug => $s) $starters[] = ['slug' => $slug, 'name' => $s['name']];
        return $base + ['template' => $id, 'types' => agme_block_types(), 'textVars' => AGME_TEXT_VARS, 'urlVars' => AGME_URL_VARS, 'kinds' => AGME_KINDS, 'starters' => $starters,
            'fonts' => array_keys(AGME_FONTS), 'brand' => array_intersect_key($brand, array_flip(['bg', 'surface', 'text', 'muted', 'accent', 'on_accent'])),
            'recipients' => array_values(agme_test_recipients()), 'listUrl' => self::url('modelos'), 'editorUrl' => $editor('modelos')];
    }

    /** ArchCore Studio: editor visual do Core (archcore/v1). Mesma sessão, nonce REST e capacidade manage_archgti_mundom. */
    public static function renderLayout(): void {
        if (!is_user_logged_in()) { nocache_headers(); wp_safe_redirect(add_query_arg('redirect', rawurlencode(Routing::path('estudio/layout')), Routing::url('login/'))); exit; }
        App::headers();
        header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob: https:; media-src 'self' https:; frame-src 'self' https://www.youtube-nocookie.com https://player.vimeo.com; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-ancestors 'none'; base-uri 'self'; object-src 'none'");
        if (!class_exists('\\ArchGTi\\MundoM\\Core\\Layout\\Studio') || !current_user_can('archpanel_access') || !current_user_can('manage_archgti_mundom')) { status_header(403); echo '<!doctype html><meta charset="utf-8"><p>Tela indisponível para esta conta.</p>'; return; }
        $v = rawurlencode(ARCHPANEL2_VERSION . '-' . filemtime(ARCHPANEL2_DIR . 'assets/archcore-editor.js'));
        $shop = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : home_url('/');
        $samples = ['*' => home_url('/'), 'home' => home_url('/'), 'shop' => $shop, 'search' => home_url('/?s=camisa'), 'notfound' => home_url('/archcore-pagina-inexistente/'),
            'cart' => function_exists('wc_get_cart_url') ? wc_get_cart_url() : '', 'checkout' => function_exists('wc_get_checkout_url') ? wc_get_checkout_url() : '', 'account' => function_exists('wc_get_page_permalink') ? wc_get_page_permalink('myaccount') : ''];
        $boot = ['rest' => rest_url('archcore/v1'), 'wp' => rest_url('wp/v2'), 'nonce' => wp_create_nonce('wp_rest'), 'home' => Routing::url(), 'canvas' => ARCHPANEL2_URL . 'assets/archcore-canvas.js?ver=' . $v, 'samples' => array_filter($samples),
            'conds' => [['logged_in', 'Cliente logado'], ['logged_out', 'Visitante'], ['in_stock', 'Produto em estoque'], ['on_sale', 'Produto em oferta'], ['has_items', 'Carrinho com itens'], ['mobile', 'Celular'], ['desktop', 'Computador'], ['eq', 'Fonte é igual a'], ['ne', 'Fonte é diferente de']]];
        echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content"><meta name="robots" content="noindex"><title>ArchCore Studio — ArchPanel</title><link rel="stylesheet" href="' . esc_url(ARCHPANEL2_URL . 'assets/archcore-editor.css?ver=' . $v) . '"></head><body><div id="app"><p style="padding:20px">Carregando o editor…</p></div>';
        echo self::splash();
        echo '<script src="' . esc_url(ARCHPANEL2_URL . 'assets/archcore-boot.js?ver=' . $v) . '"></script>';
        echo '<script type="application/json" id="ac-boot">' . wp_json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP) . '</script><script src="' . esc_url(ARCHPANEL2_URL . 'assets/archcore-editor.js?ver=' . $v) . '"></script></body></html>';
    }

    /** Abertura do Studio: sem espera artificial, com etapas reais, falha, demora e nova tentativa. */
    private static function splash(): string {
        return <<<'HTML'
<div id="acs-splash" role="status" aria-live="polite">
<style>#acs-splash{--b:#f4f6fa;--t:#142033;--m:#59697e;--a:#285acf;--n:#e9f0ff;--l:#dfe5ed;position:fixed;inset:0;z-index:200000;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:12px;background:var(--b);color:var(--t);font:15px/1.5 Inter,system-ui,sans-serif;text-align:center;padding:24px;transition:opacity .2s}
:root[data-theme=dark] #acs-splash{--b:#0d1420;--t:#f2f5fb;--m:#b0bed1;--a:#7da8ff;--n:#20365a;--l:#344155}
#acs-splash.out{opacity:0;pointer-events:none}#acs-splash .mark{width:96px;height:96px;border-radius:50%;background:var(--n);display:grid;place-items:center}#acs-splash svg{width:52px;height:52px;fill:none;stroke:var(--a);stroke-width:3.5;stroke-linecap:round;stroke-linejoin:round}
#acs-splash path{stroke-dasharray:90;animation:acs-draw .9s ease-out both}@keyframes acs-draw{from{stroke-dashoffset:90}}
#acs-splash b{font-size:28px;font-weight:700}#acs-splash p{margin:0;color:var(--m)}#acs-splash em{font-style:normal;font-size:11px;font-weight:700;letter-spacing:.08em;color:var(--m);margin-top:24px}#acs-splash .load{width:200px;height:3px;border-radius:3px;overflow:hidden;background:var(--l)}
#acs-splash .load i{display:block;width:40%;height:100%;background:var(--a);animation:acs-run 1.1s ease-in-out infinite}@keyframes acs-run{from{transform:translateX(-100%)}to{transform:translateX(250%)}}
#acs-splash button,#acs-splash a{font:inherit;font-weight:600;min-height:44px;padding:0 18px;border-radius:8px;border:1px solid var(--l);background:none;color:inherit;display:inline-flex;align-items:center;text-decoration:none;margin:4px}
@media(prefers-reduced-motion:reduce){#acs-splash,#acs-splash *{animation:none!important;transition:none!important}}</style>
<span class="mark" aria-hidden="true"><svg viewBox="0 0 48 48"><path d="M10 40 24 8l14 32M16 29h16"/></svg></span><b>ArchCore Studio</b><p id="acs-stage">Iniciando ambiente</p><div class="load" aria-hidden="true"><i></i></div><p id="acs-actions" hidden><button type="button" id="acs-retry">Tentar de novo</button><a href="">Entrar novamente</a></p><em>POWERED BY ARCHGTi</em>
</div>

HTML;
    }

    public static function render(string $kind): void {
        if ($kind === 'layout') { self::renderLayout(); return; }
        if (!is_user_logged_in()) { nocache_headers(); wp_safe_redirect(add_query_arg('redirect', rawurlencode(Routing::path('estudio/' . $kind)), Routing::url('login/'))); exit; }
        App::headers();
        $ok = isset(self::KINDS[$kind]) && self::available() && current_user_can('archpanel_access') && current_user_can(AGME_CAP);
        if (!$ok) { status_header(isset(self::KINDS[$kind]) && self::available() ? 403 : 404); echo '<!doctype html><meta charset="utf-8"><p>Tela indisponível para esta conta.</p>'; return; }
        $id = absint($_GET['id'] ?? 0);
        $assets = plugins_url('assets/', WP_PLUGIN_DIR . '/archgti-marketing-engine/archgti-marketing-engine.php');
        $version = rawurlencode(AGME_VERSION . '-' . ARCHPANEL2_VERSION);
        $isFlow = $kind === 'automacoes';
        $scripts = $isFlow ? ['flow-panels.js', 'flow.js'] : ['vendor/sortable.min.js', 'editor.js'];
        $boot = ['global' => $isFlow ? 'AGMEFlow' : 'AGMEEditor', 'config' => self::config($kind, $id), 'scripts' => array_map(static fn($f) => $assets . $f . '?ver=' . $version, $scripts),
            'media' => rest_url('archpanel/v2')];
        echo '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover"><meta name="robots" content="noindex"><title>' . esc_html(self::KINDS[$kind]) . ' — ArchPanel</title>';
        foreach ([$assets . ($isFlow ? 'flow.css' : 'editor.css'), ARCHPANEL2_URL . 'dist/studio.css'] as $css) echo '<link rel="stylesheet" href="' . esc_url($css . '?ver=' . $version) . '">';
        echo '</head><body><header class="ap-studio"><a href="' . esc_url(Routing::url()) . '">← ArchPanel</a><strong>' . esc_html(self::KINDS[$kind]) . '</strong><nav>';
        foreach (self::KINDS as $key => $label) echo '<a href="' . esc_url(self::url($key)) . '"' . ($key === $kind ? ' aria-current="page"' : '') . '>' . esc_html($label) . '</a>';
        echo '</nav></header><main>' . ($isFlow ? '<div id="agme-auto" data-view="automations">' : '<div id="agme-app">') . '<p>Carregando…</p></div></main>';
        echo '<script type="application/json" id="ap-studio-boot">' . wp_json_encode($boot, JSON_HEX_TAG | JSON_HEX_AMP) . '</script>';
        echo '<script src="' . esc_url(ARCHPANEL2_URL . 'dist/studio.js?ver=' . $version) . '"></script></body></html>';
    }
}
