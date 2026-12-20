<?php
declare(strict_types=1);

namespace ArchGTi\Panel2;

/**
 * MUNDO-238 · Preparação por intenção no login da equipe.
 *
 * Quando alguém da equipe foca o formulário do wp-login.php com destino no ArchPanel, o navegador pode baixar, com baixa prioridade, os
 * arquivos PÚBLICOS e versionados do painel (CSS, JavaScript e a tela inicial). Nada autenticado é pedido antes do login:
 * nenhuma requisição privada, nenhum dado de conta, nenhum valor digitado. O envio do formulário nunca espera por isso.
 *
 * Chave de desligamento: opção `archpanel2_intent_prefetch` = '0' (ou o filtro `archpanel2_intent_prefetch`). Sem tela, sem texto técnico.
 */
final class LoginIntent
{
    public const OPTION = 'archpanel2_intent_prefetch';
    private const MAX_FILES = 8;

    public static function boot(): void
    {
        add_action('login_footer', [self::class, 'print']);
    }

    public static function enabled(): bool
    {
        return (bool) apply_filters('archpanel2_intent_prefetch', get_option(self::OPTION, '1') !== '0');
    }

    /** O destino é o painel? Só nesse caso o formulário prepara o painel (login de cliente e de outros destinos não muda). */
    public static function targetsPanel(string $redirect): bool
    {
        if ($redirect === '') return false;
        $parts = wp_parse_url($redirect);
        if (!is_array($parts) || (isset($parts['host']) && strcasecmp((string) $parts['host'], (string) wp_parse_url(home_url(), PHP_URL_HOST)) !== 0)) return false;
        $path = (string) ($parts['path'] ?? '');
        return $path !== '' && str_starts_with($path, Routing::path());
    }

    /** @return list<string> URLs públicas e versionadas, sem query, só do diretório de build do painel; tela inicial incluída. */
    public static function files(): array
    {
        $file = ARCHPANEL2_DIR . 'dist/.vite/manifest.json';
        $manifest = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (!is_array($manifest) || !isset($manifest['index.html']['file'])) return [];
        $out = [];
        $add = static function (?string $path) use (&$out): void {
            if ($path !== null && preg_match('#\Aassets/[A-Za-z0-9_.-]+\.(?:js|css)\z#', $path) === 1) $out[$path] = ARCHPANEL2_URL . 'dist/' . $path;
        };
        $entry = $manifest['index.html'];
        foreach ($entry['css'] ?? [] as $c) $add((string) $c);
        $add((string) $entry['file']);
        $landing = $manifest['src/workspaces/Dashboard.tsx'] ?? null;
        if (is_array($landing)) {
            $add((string) ($landing['file'] ?? ''));
            foreach ($landing['imports'] ?? [] as $imp) if (isset($manifest[$imp]['file']) && $imp !== 'index.html') $add((string) $manifest[$imp]['file']);
        }
        return array_slice(array_values($out), 0, self::MAX_FILES);
    }

    public static function print(): void
    {
        $action = (string) ($_REQUEST['action'] ?? 'login');
        if (!self::enabled() || ($action !== 'login' && $action !== '') || !empty($_REQUEST['reauth'])) return;
        $redirect = (string) wp_unslash($_REQUEST['redirect_to'] ?? '');
        if (!self::targetsPanel($redirect)) return;
        $files = self::files();
        if (!$files) return;
        // Pequeno e sem dependências. Máquina de estados: idle → intent → preparing → ready, com cancelled/skipped. Nunca lê o que foi digitado.
        $js = <<<'JS'
(function(){var d=document,el=d.documentElement,c=window.__apIntent={state:'idle',files:0},f=JSON.parse(d.getElementById('ap-intent-files').textContent||'[]'),t=0,
set=function(s){c.state=s;el.setAttribute('data-ap-intent',s)},
n=navigator.connection||{},poor=n.saveData===true||/(^|-)2g$/.test(n.effectiveType||'');
if(!f.length||poor||!('relList' in d.createElement('link'))||!d.createElement('link').relList.supports('prefetch')){set('skipped');return}
function go(){if(c.state!=='intent'||d.visibilityState!=='visible'){return}set('preparing');
 f.forEach(function(u){try{var a=new URL(u,location.href);if(a.origin!==location.origin||a.search||!/\/dist\/assets\/[\w.-]+\.(js|css)$/.test(a.pathname))return;
  var l=d.createElement('link');l.rel='prefetch';l.as=/\.css$/.test(a.pathname)?'style':'script';l.href=a.href;d.head.appendChild(l);c.files++}catch(e){}});set('ready')}
function intent(){if(c.state!=='idle')return;set('intent');clearTimeout(t);t=setTimeout(go,150)}
var live=false,real=function(e){if(e.isTrusted){live=true}};
['pointerdown','keydown','touchstart'].forEach(function(k){d.addEventListener(k,real,{capture:true,passive:true})});
['user_login','user_pass'].forEach(function(i){var e=d.getElementById(i);if(e){e.addEventListener('focus',function(){if(live)intent()});e.addEventListener('keydown',function(ev){if(ev.isTrusted)intent()})}});
var fm=d.getElementById('loginform');if(fm){fm.addEventListener('pointerenter',function(ev){if(ev.isTrusted&&ev.pointerType!=='touch')intent()},{passive:true})}
var s=d.getElementById('wp-submit');if(s){['pointerenter','touchstart'].forEach(function(k){s.addEventListener(k,function(ev){if(ev.isTrusted)intent()},{passive:true})})}
d.addEventListener('visibilitychange',function(){if(d.visibilityState==='hidden'&&c.state==='intent'){clearTimeout(t);set('cancelled')}});
set('idle')})();
JS;
        echo '<script type="application/json" id="ap-intent-files">' . wp_json_encode($files, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) . '</script><script>' . $js . '</script>';
    }
}
