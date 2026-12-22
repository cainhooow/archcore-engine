<?php
namespace ArchGTi\MundoM\Core\Layout;
defined('ABSPATH') || exit;
/**
 * Isolamento do shell ArchCore (1.2.0-alpha.5).
 * Na produção, o tema Hello Biz (reset `button{border:1px solid #c36}`), o kit global do Elementor (`.elementor-kit-N button`),
 * o CSS personalizado do Personalizador e a camada antiga `ag-native-theme` (`background … !important`) chegam depois
 * do CSS ArchCore (combinação Boost/LiteSpeed) e venciam os componentes. No laboratório nada disso estava ativo.
 * Só age quando o Router entregou a tela ao shell; páginas em Elementor continuam intactas.
 * Conteúdo feito no Elementor dentro do shell recebe o kit só no seu contêiner (contentClass), nunca no body.
 */
final class Isolation {
    /** Folhas do tema que estilizam elementos nativos (button, a, input) e não servem ao shell. */
    public const THEME_STYLES=['hello-biz','hello-biz-header-footer','hello-biz-theme','hello-biz-reset'];
    public static function boot(): void {
        add_filter('body_class',[self::class,'bodyClass'],999);
        add_action('wp_enqueue_scripts',[self::class,'dequeue'],999);
        add_filter('template_include',[self::class,'unhook'],100);
        add_action('template_redirect',[self::class,'legacyAuth'],5);
        add_action('wp_loaded',[self::class,'uniformForgot'],19);
    }
    /**
     * 1.2.0-alpha.16: a página /auth/ ([mundomauth], plugin mundo-m-auth-form) ficou órfã (nada aponta para ela) e, sob o shell ArchCore,
     * o formulário antigo vaza da tela em todas as larguras. Com a rota "account" do ArchCore ligada, ela leva à Minha Conta nativa
     * (mesmo login, cadastro e recuperação de senha). 302 para ser reversível: desligar a rota devolve a página antiga.
     */
    /** has_shortcode() só enxerga códigos registrados; sem o UM (e, depois da aposentadoria, sem o mundo-m-auth-form) o código ficaria como texto cru e nada redirecionaria. */
    private static function hasTag(string $content,string $tag): bool { return (bool)preg_match('/\[\s*'.preg_quote($tag,'/').'(?=[\s\]\/])/i',$content); }
    public static function legacyAuth(): void {
        if(is_admin()||!is_page())return;
        $r=Router::routes();if(empty($r['account']['on']))return;
        $post=get_queried_object();if(!$post instanceof \WP_Post||!function_exists('wc_get_page_permalink'))return;
        /* MUNDO-166 (1162): o Ultimate Member não está instalado em produção (verificado 13/12: sem plugin, UM() inexistente), então nenhum link do UM
           pode validar. A página antiga de recuperação ([ultimatemember_password]) vai sempre para a recuperação nativa do WooCommerce. */
        if(self::hasTag((string)$post->post_content,'ultimatemember_password')){
            if(!function_exists('wc_lostpassword_url'))return;
            wp_safe_redirect(wc_lostpassword_url(),302,'ArchCore');exit;
        }
        if(!self::hasTag((string)$post->post_content,'mundomauth'))return;
        $to=wc_get_page_permalink('myaccount');
        $legacy=self::legacyReset();if($legacy!==''){wp_safe_redirect($legacy,302,'ArchCore');exit;}
        if(isset($_GET['redirect_to'])&&is_string($_GET['redirect_to'])){$rt=wp_validate_redirect(esc_url_raw(wp_unslash($_GET['redirect_to'])),'');if($rt!=='')$to=add_query_arg('redirect_to',rawurlencode($rt),$to);}
        wp_safe_redirect($to,302,'ArchCore');exit;
    }
    /**
     * MUNDO-166: links de recuperação já enviados pelo mundo-m-auth-form (/auth/?section=reset&token=<chave WP>&login=<login>) não podem
     * morrer no 302 para a Minha Conta. Mesma chave do WordPress, então só traduzimos o formato para o endpoint nativo do WooCommerce
     * (key+login), que grava o cookie, tira a chave da URL e invalida a chave ao redefinir. Mantém o teto de 1 hora do plugin legado,
     * sem alargar a validade de 24 h do WooCommerce para esses links. Formato inválido, expirado ou usado: tela nativa de recuperação.
     */
    public static function legacyReset(): string {
        if(($_GET['section']??'')!=='reset'||!function_exists('wc_lostpassword_url'))return '';
        $tk=is_string($_GET['token']??null)?wp_unslash($_GET['token']):'';$lg=is_string($_GET['login']??null)?sanitize_user(wp_unslash($_GET['login'])):'';
        $base=wc_lostpassword_url();
        if($tk===''||$lg===''||strlen($lg)>60||!preg_match('/^[A-Za-z0-9]{10,64}$/',$tk))return add_query_arg('archcore-reset','invalid',$base);
        $cap=static function($s){return min((int)$s,HOUR_IN_SECONDS);};
        add_filter('password_reset_expiration',$cap,PHP_INT_MAX);
        $u=check_password_reset_key($tk,$lg);
        remove_filter('password_reset_expiration',$cap,PHP_INT_MAX);
        if(is_wp_error($u))return add_query_arg('archcore-reset',$u->get_error_code()==='expired_key'?'expired':'invalid',$base);
        return add_query_arg(['key'=>$tk,'login'=>$lg],$base);
    }
    /**
     * MUNDO-166: o mundo-m-auth-form respondia igual para e-mail existente e inexistente (sem enumeração de contas); a recuperação nativa do
     * WooCommerce avisa "usuário inválido". Com a rota "account" ligada, pedidos de recuperação de conta inexistente (nonce válido) recebem a
     * mesma resposta de sucesso e nenhum e-mail sai. Conta existente segue integralmente o fluxo do WooCommerce.
     */
    public static function uniformForgot(): void {
        if(empty($_POST['wc_reset_password'])||empty($_POST['user_login'])||!is_string($_POST['user_login'])||isset($_POST['password_1'])||!function_exists('wc_lostpassword_url'))return;
        $r=Router::routes();if(empty($r['account']['on']))return;
        $n=isset($_POST['woocommerce-lost-password-nonce'])?(string)wp_unslash($_POST['woocommerce-lost-password-nonce']):'';
        if(!wp_verify_nonce($n,'lost_password'))return;
        /* O desafio vale antes da resposta uniforme: sem isto, conta inexistente dizia "enviado" e conta existente pedia o desafio, revelando quem tem cadastro.
           Sem resposta válida o pedido segue o fluxo do WooCommerce, onde o erro do desafio é o mesmo para os dois casos. */
        if(apply_filters('mundom_turnstile_required',false,'recover')&&true!==apply_filters('mundom_turnstile_check',true,'recover'))return;
        $l=trim(wp_unslash($_POST['user_login']));
        $u=is_email($l)?get_user_by('email',$l):get_user_by('login',$l);
        if($u)return;
        wp_safe_redirect(add_query_arg('reset-link-sent','true',wc_lostpassword_url()),302,'ArchCore');exit;
    }
    /** Ganchos de cabeça feitos para o layout Elementor: CSS do Personalizador e o "first paint" cinza do mundo-m-header (#242525 !important). */
    /** [gancho, método]: peças do layout antigo que o shell substitui (first paint cinza; gaveta/bolha do mundo-m-cart, que sobrepunha a barra inferior). */
    public const UNHOOK=[['wp_head','render_first_paint_styles'],['wp_head','render_initial_skeleton'],['wp_body_open','render_cart_menu']];
    public const LEGACY_ASSETS=['sidecart-mundom-js','sidecart-mundom-css','mundom-loading-skeleton']; // skeleton de página inteira do layout antigo: o shell usa skeleton por item
    public static function unhook(string $tpl): string {
        if(!self::on())return $tpl;
        remove_action('wp_head','wp_custom_css_cb',101);
        global $wp_filter;foreach(self::UNHOOK as [$hook,$method])if(isset($wp_filter[$hook]))foreach($wp_filter[$hook]->callbacks as $prio=>$cbs)foreach($cbs as $cb){
            $f=$cb['function'];if(is_array($f)&&is_object($f[0])&&$f[1]===$method)remove_action($hook,$f,$prio);}
        return $tpl;
    }
    /** Telas do fluxo de compra: recebem flow.css e a classe ac-flow. */
    public const FLOW=['cart','checkout','thankyou'];
    public static function on(): bool {return isset($GLOBALS['archcore_shell']);}
    /** O post exibido foi montado no Elementor (o conteúdo precisa do kit e do frontend dele). */
    public static function elementorContent(): bool {
        $id=is_singular()?(int)get_queried_object_id():0;
        return $id&&get_post_meta($id,'_elementor_edit_mode',true)==='builder';
    }
    public static function kitClass(): string {$k=(int)get_option('elementor_active_kit');return $k?'elementor-kit-'.$k:'';}
    public static function contentClass(): string {return self::on()&&self::elementorContent()&&self::kitClass()?' '.self::kitClass():'';}
    public static function bodyClass(array $c): array {
        if(!self::on())return $c;
        if(in_array($GLOBALS['archcore_shell']['ctx']??'',self::FLOW,true))$c[]='ac-flow';
        return array_values(array_filter($c,static fn($x)=>!in_array($x,['ag-native-theme','archgti-header-pending'],true)&&!preg_match('/^elementor-kit-\d+$/',$x)));
    }
    public static function dequeue(): void {
        if(!self::on())return;
        foreach(self::THEME_STYLES as $h){wp_dequeue_style($h);}
        foreach(self::LEGACY_ASSETS as $h){wp_dequeue_style($h);wp_dequeue_script($h);}
        // O shell renderiza o corpo antes do wp_head: aqui já se sabe se o Elementor montou algo na tela.
        $rendered=class_exists('\\Elementor\\Plugin')&&isset(\Elementor\Plugin::$instance->frontend)&&method_exists(\Elementor\Plugin::$instance->frontend,'has_elementor_in_page')?\Elementor\Plugin::$instance->frontend->has_elementor_in_page():self::elementorContent();
        // Telas do fluxo: a tabela responsiva é do ArchCore (flow.css); o smallscreen do WooCommerce força text-align:right!important em toda célula.
        if(in_array($GLOBALS['archcore_shell']['ctx']??'',self::FLOW,true))wp_dequeue_style('woocommerce-smallscreen');
        if(!$rendered){
            // Sem conteúdo Elementor na tela: o frontend dele carregava sem configuração (elementorFrontendConfig indefinido).
            foreach(['elementor-pro-frontend','pro-elements-handlers','elementor-frontend','elementor-frontend-modules','elementor-webpack-runtime','elementor-pro-webpack-runtime','elementor-sticky','elementor-waypoints'] as $h)wp_dequeue_script($h);
            $k=(int)get_option('elementor_active_kit');if($k)wp_dequeue_style('elementor-post-'.$k);
            // 1.2.0-alpha.15: o CSS Elementor do template antigo da própria página (ex.: post-883 do carrinho: `img{width:100px!important}`
            // até 1281px) continuava carregando mesmo com o corpo montado pelo ArchCore.
            $qid=is_singular()?(int)get_queried_object_id():0;if($qid)wp_dequeue_style('elementor-post-'.$qid);
        }
    }
}
