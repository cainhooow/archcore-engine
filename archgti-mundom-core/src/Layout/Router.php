<?php
namespace ArchGTi\MundoM\Core\Layout;
defined('ABSPATH') || exit;
/**
 * Atribuição contexto → layout publicado. Opt-in POR contexto (padrão: nada ativo, Elementor segue operando).
 * Option archcore_routes: {ctx:{on:bool, header:id, body:id, footer:id}}; ctx '*' guarda cabeçalho/rodapé globais.
 * Prévia pública controlada: ?archcore_preview=1 só para quem tem a capacidade e ignora o "on".
 */
final class Router {
    public const OPT='archcore_routes';
    public const CONTEXTS=['home'=>'Página inicial','shop'=>'Catálogo','category'=>'Categorias, marcas e promoções','search'=>'Busca','product'=>'Produto','cart'=>'Carrinho','checkout'=>'Checkout','thankyou'=>'Pedido recebido','account'=>'Minha conta e acesso','tracking'=>'Rastreio','wishlist'=>'Favoritos','reviews'=>'Avaliações','preferences'=>'Preferências e assinatura','stores'=>'Lojas e contato','page'=>'Páginas institucionais','privacy'=>'Privacidade e termos','notfound'=>'Erro 404','post'=>'Blog e demais conteúdos'];
    public function __construct(private Studio $studio){}
    public function boot(): void {add_filter('template_include',[$this,'take'],99);}
    public static function routes(): array {$r=get_option(self::OPT);return is_array($r)?$r:[];}
    public static function saveRoutes(array $in): array {
        $o=[];foreach($in as $k=>$v){
            if($k!=='*'&&!isset(self::CONTEXTS[$k])&&!preg_match('/^page:[a-z0-9-]{1,60}$/D',(string)$k))continue;
            $o[$k]=['on'=>!empty($v['on']),'header'=>absint($v['header']??0),'body'=>absint($v['body']??0),'footer'=>absint($v['footer']??0)];
        }
        update_option(self::OPT,$o,false);do_action('archgti_mundom/layout_published',0,'routes');return $o;
    }
    public function context(): string {
        if(is_404())return 'notfound';
        if(is_front_page())return 'home';
        if(function_exists('is_product')&&is_product())return 'product';
        if(function_exists('is_cart')&&is_cart())return 'cart';
        if(function_exists('is_order_received_page')&&is_order_received_page())return 'thankyou';
        if(function_exists('is_checkout')&&is_checkout())return 'checkout';
        if(function_exists('is_account_page')&&is_account_page())return 'account';
        if(is_search())return 'search';
        if(function_exists('is_product_taxonomy')&&is_product_taxonomy())return 'category';
        if(function_exists('is_shop')&&is_shop())return 'shop';
        if(is_page()){
            $slug=get_post_field('post_name',get_queried_object_id());
            $map=['rastreio'=>'tracking','rastreio-de-pedido'=>'tracking','favoritos'=>'wishlist','lista-de-desejos'=>'wishlist','avaliacoes'=>'reviews','preferencias'=>'preferences','lojas'=>'stores','contato'=>'stores','politica-de-privacidade'=>'privacy','termos-de-uso'=>'privacy'];
            return isset($map[$slug])?$map[$slug]:'page';
        }
        return 'post';
    }
    private function pick(string $ctx,string $slot,bool $preview): int {
        $r=self::routes();$c=$r[$ctx]??[];
        if(is_page()&&isset($r['page:'.get_post_field('post_name',get_queried_object_id())]))$c=$r['page:'.get_post_field('post_name',get_queried_object_id())];
        if(!$preview&&empty($c['on']))return 0;
        $id=(int)($c[$slot]??0);
        return $id?:(int)($r['*'][$slot]??0);
    }
    public function take(string $tpl): string {
        if(is_admin()||is_feed()||wp_doing_ajax()||defined('REST_REQUEST'))return $tpl;
        $preview=isset($_GET['archcore_preview'])&&current_user_can('manage_archgti_mundom');
        $ctx=$this->context();
        $body=$this->pick($ctx,'body',$preview);if(!$body)return $tpl;
        $GLOBALS['archcore_shell']=['ctx'=>$ctx,'body'=>$body,'header'=>$this->pick($ctx,'header',$preview),'footer'=>$this->pick($ctx,'footer',$preview),'preview'=>$preview];
        if($preview)nocache_headers();
        return dirname(__DIR__,2).'/templates/shell.php';
    }
    /** Renderiza um layout: no modo prévia usa o rascunho. */
    public function out(int $id,bool $preview): string {
        if(!$id)return '';
        $doc=$preview?($this->studio->store->draft($id)??$this->studio->store->published($id)):$this->studio->store->published($id);
        return $doc?$this->studio->output($doc):'';
    }
}
