<?php
namespace ArchGTi\MundoM\Core\Layout;
defined('ABSPATH') || exit;
/**
 * Componentes comerciais: adaptadores finos sobre WordPress, WooCommerce e serviços ArchGTi.
 * Preço, estoque, parcelas, Pix, horários e consentimento NUNCA são calculados aqui:
 * vêm de get_price_html(), dos shortcodes e das funções agce_* dos serviços donos.
 */
final class Commerce {
    private const SHORTCODES=['archgti_wishlist','archgti_reviews','agme_inscricao','agce_lojas','agce_preferencias','agco_preferencias','mundom_account','woocommerce_cart','woocommerce_checkout','woocommerce_my_account','woocommerce_order_tracking','advanced_header','agce_central'];
    public static function sc(string $tag,string $args=''): string {
        if(!in_array($tag,self::SHORTCODES,true)||!shortcode_exists($tag))return '';
        return do_shortcode('['.$tag.($args?' '.$args:'').']');
    }
    /** Produto exibível: existe, publicado, visível no catálogo e COM estoque (política sem reposição). */
    public static function product(int $id): ?\WC_Product {
        if(!function_exists('wc_get_product')||!$id)return null;
        $p=wc_get_product($id);
        return $p&&$p->is_visible()&&$p->is_in_stock()?$p:null;
    }
    public static function card(\WC_Product $p,array $o=[]): string {return Storefront::card($p,$o);}
    /** @return \WC_Product[] */
    public static function query(array $p): array {
        if(!function_exists('wc_get_products'))return [];
        $a=['status'=>'publish','limit'=>max(1,min(24,(int)$p['limit'])),'stock_status'=>'instock','visibility'=>'catalog','return'=>'objects'];
        switch($p['source']){
            case 'featured':$a['featured']=true;break;
            case 'curated':
                // Ordem escolhida pela loja; sem escolha disponível, a vitrine mostra os mais novos em vez de ficar vazia.
                $collection=(string)($p['term']?:'default');
                $entry=Collections::find($collection);
                if($entry&&Collections::state($entry)!=='active'&&$collection!=='default')return [];
                $ids=Collections::ids($collection);$fill=$entry&&Collections::state($entry)==='active'?(string)($entry['fill']??''):'';
                $found=self::picked($ids,$a,$fill);
                if($found)return $found;
                if($collection!=='default')return [];
                $a['orderby']='date';$a['order']='DESC';break;
            case 'sale':$a['include']=array_slice(wc_get_product_ids_on_sale()?:[0],0,60);break;
            case 'popular':$a['orderby']='popularity';break;
            case 'category':if($p['term']!=='')$a['category']=[sanitize_title($p['term'])];break;
            default:$a['orderby']='date';$a['order']='DESC';
        }
        return wc_get_products($a);
    }
    /**
     * Peças de um look salvo na Vitrine. Peça indisponível é trocada pela primeira substituta disponível da mesma categoria;
     * faltando uma peça obrigatória sem substituta, o look inteiro some (devolve []).
     * @return array<int,array{product:\WC_Product,required:bool}>
     */
    public static function look(array $c): array {
        if(Collections::state($c)!=='active')return [];
        $sellable=static function(int $id): ?\WC_Product {
            $p=$id?wc_get_product($id):null;
            if(!$p||!$p->is_in_stock()||!$p->is_purchasable()||$p->get_status()!=='publish')return null;
            $owner=$p->is_type('variation')?wc_get_product($p->get_parent_id()):$p;
            return $owner&&$owner->get_status()==='publish'&&in_array($owner->get_catalog_visibility(),['visible','catalog'],true)?$p:null;
        };
        $cats=static fn(int $id): array=>(array)wc_get_product_term_ids(wp_get_post_parent_id($id)?:$id,'product_cat');
        $spare=array_map('intval',$c['swaps']??[]);$out=[];
        foreach($c['products'] as $id){
            $required=!in_array($id,$c['optional']??[],true);$p=$sellable((int)$id);
            if(!$p)foreach($spare as $i=>$alt){
                if(array_intersect($cats((int)$id),$cats($alt))&&($p=$sellable($alt))){unset($spare[$i]);break;}
            }
            if($p)$out[]=['product'=>$p,'required'=>$required];
            elseif($required)return [];
        }
        return $out;
    }
    /**
     * Itens fixados (produto ou variação), na ordem escolhida; `$fill` completa as vagas restantes com uma fonte automática.
     * Esgotado, oculto ou de produto não publicado não entra. Usado pela loja e pela prévia do painel.
     * @param int[] $ids
     */
    public static function picked(array $ids,array $a,string $fill=''): array {
        $found=[];
        if($ids){
            $types=array_merge(array_keys(wc_get_product_types()),['variation']);
            foreach(wc_get_products(['include'=>$ids,'limit'=>count($ids),'type'=>$types]+$a) as $product){
                if($product->is_type('variation')){
                    $parent=wc_get_product($product->get_parent_id());   // a variação segue a visibilidade do produto
                    if(!$parent||$parent->get_status()!=='publish'||!in_array($parent->get_catalog_visibility(),['visible','catalog'],true))continue;
                }
                $found[]=$product;
            }
            $pos=array_flip($ids);usort($found,static fn($x,$y)=>$pos[$x->get_id()]<=>$pos[$y->get_id()]);
            $found=array_slice($found,0,$a['limit']);
        }
        if($fill===''||count($found)>=$a['limit'])return $found;
        $skip=$ids;foreach($found as $product)if($product->get_parent_id())$skip[]=$product->get_parent_id();
        $auto=['limit'=>$a['limit']-count($found),'exclude'=>$skip]+$a;
        if($fill==='featured')$auto['featured']=true;
        elseif($fill==='sale')$auto['include']=array_values(array_diff(array_slice(wc_get_product_ids_on_sale(),0,60),$skip))?:[0];
        elseif($fill==='popular')$auto['orderby']='popularity';
        else{$auto['orderby']='date ID';$auto['order']='DESC';}
        return array_merge($found,wc_get_products($auto));
    }
    /**
     * Produtos escolhidos na área Vitrine do painel (opção archcore_vitrine). A seleção agendada vale só entre início e fim (hora da loja).
     * @return int[]
     */
    public static function curated(?int $now=null): array {
        $v=(array)get_option('archcore_vitrine',[]);$now??=time();
        $at=static function(string $s): int {$d=$s!==''?date_create_immutable($s,wp_timezone()):false;return $d?$d->getTimestamp():0;};
        $start=$at((string)($v['start']??''));$end=$at((string)($v['end']??''));
        $on=!empty($v['scheduled'])&&$start&&$now>=$start&&(!$end||$now<$end);
        return array_values(array_unique(array_filter(array_map('absint',(array)($v[$on?'scheduled':'products']??[])))));
    }
    private static function ids(string $csv): array {return array_slice(array_values(array_filter(array_map('absint',explode(',',$csv)))),0,12);}
    private static function empty_msg(string $m): string {return '<p class="ac-empty">'.esc_html($m).'</p>';}
    private static function terms(string $tax,int $limit,bool $images): string {
        if(!taxonomy_exists($tax))return '';
        $terms=get_terms(['taxonomy'=>$tax,'hide_empty'=>true,'number'=>$limit,'parent'=>$tax==='product_cat'?0:'']);
        if(is_wp_error($terms)||!$terms)return '';
        $h='<ul class="ac-terms">';
        foreach($terms as $t){
            if($t->slug==='uncategorized'||$t->slug==='sem-categoria')continue;
            $img=$images?(int)get_term_meta($t->term_id,'thumbnail_id',true):0;
            $h.='<li><a href="'.esc_url(get_term_link($t)).'">'.($img?wp_get_attachment_image($img,'medium',false,['loading'=>'lazy','class'=>'ac-terms__img','alt'=>'']):'').'<span>'.esc_html($t->name).'</span></a></li>';
        }
        return $h.'</ul>';
    }
    public static function register(Registry $r): void {
        $src=['type'=>'enum','options'=>['recent','featured','sale','popular','category','curated'],'option_labels'=>['recent'=>'Mais novos','featured'=>'Em destaque','sale'=>'Em promoção','popular'=>'Mais vendidos','category'=>'Por categoria','curated'=>'Escolhidos pela loja'],'default'=>'recent'];
        $q=['source'=>$src,'term'=>['type'=>'string','max'=>80,'default'=>''],'limit'=>['type'=>'int','min'=>1,'max_v'=>24,'default'=>8],'quick'=>['type'=>'bool','default'=>true]];
        $r->component('product-card',['label'=>'Card de produto','category'=>'commerce','owner'=>'woocommerce',
            'props'=>['productId'=>['type'=>'int','min'=>0,'max_v'=>99999999,'default'=>0],'quick'=>['type'=>'bool','default'=>true]],
            'render'=>static function($p){$pr=self::product((int)$p['productId']);return $pr?self::card($pr,$p):'';},'assets'=>['ac-layout','ac-commerce']]);
        $r->component('product-grid',['label'=>'Grade de produtos','category'=>'commerce','owner'=>'woocommerce',
            'props'=>$q+['cols'=>['type'=>'int','min'=>1,'max_v'=>6,'default'=>4,'responsive'=>true],'title'=>['type'=>'string','max'=>120,'default'=>'']],
            'render'=>static function($p,$c='',$m=[]){$list=self::query($p);if(!$list)return '';$h=$p['title']!==''?'<h2 class="ac-heading">'.esc_html($p['title']).'</h2>':'';
                $o='';foreach(['tablet'=>'t','mobile'=>'m'] as $bp=>$x)if(isset($m['responsive'][$bp]['cols']))$o.=' data-cols-'.$x.'="'.(int)$m['responsive'][$bp]['cols'].'"';
                $h.='<div class="ac-products" data-cols="'.(int)$p['cols'].'"'.$o.'>';foreach($list as $pr)$h.=self::card($pr,$p);return $h.'</div>';},'assets'=>['ac-layout','ac-commerce']]);
        $r->component('product-carousel',['label'=>'Carrossel de produtos','category'=>'commerce','owner'=>'woocommerce',
            'props'=>$q+['title'=>['type'=>'string','max'=>120,'default'=>'']],
            'render'=>static function($p){$list=self::query($p);if(!$list)return '';
                $h='<section class="ac-carousel" aria-roledescription="carrossel"'.($p['title']!==''?' aria-label="'.esc_attr($p['title']).'"':'').'>'.($p['title']!==''?'<h2 class="ac-heading">'.esc_html($p['title']).'</h2>':'');
                $h.='<div class="ac-carousel__track" tabindex="0">';foreach($list as $pr)$h.='<div class="ac-carousel__item">'.self::card($pr,$p).'</div>';
                return $h.'</div><div class="ac-carousel__nav"><button type="button" data-ac-prev aria-label="Anterior">‹</button><button type="button" data-ac-next aria-label="Próximo">›</button></div></section>';},'assets'=>['ac-layout','ac-commerce','ac-commerce-js']]);
        $r->component('categories',['label'=>'Categorias','category'=>'commerce','owner'=>'woocommerce',
            'props'=>['limit'=>['type'=>'int','min'=>1,'max_v'=>24,'default'=>8],'images'=>['type'=>'bool','default'=>true]],
            'render'=>static fn($p)=>self::terms('product_cat',(int)$p['limit'],(bool)$p['images']),'assets'=>['ac-layout','ac-commerce']]);
        $r->component('brands',['label'=>'Marcas','category'=>'commerce','owner'=>'woocommerce',
            'props'=>['limit'=>['type'=>'int','min'=>1,'max_v'=>24,'default'=>12],'images'=>['type'=>'bool','default'=>true]],
            'render'=>static fn($p)=>self::terms('product_brand',(int)$p['limit'],(bool)$p['images']),'assets'=>['ac-layout','ac-commerce']]);
        $r->component('banner',['label'=>'Banner promocional','category'=>'commerce',
            'props'=>['media'=>['type'=>'media','default'=>0],'title'=>['type'=>'string','max'=>120,'default'=>''],'text'=>['type'=>'string','max'=>240,'default'=>''],'cta'=>['type'=>'string','max'=>40,'default'=>''],'href'=>['type'=>'url','default'=>''],
                'surface'=>['type'=>'enum','options'=>['ink','cement-d','cement-l','white'],'default'=>'ink'],'align'=>['type'=>'enum','options'=>['start','center'],'default'=>'start','responsive'=>true]],
            'render'=>static function($p){
                $bg=$p['media']?wp_get_attachment_image((int)$p['media'],'large',false,['class'=>'ac-banner__img','loading'=>'lazy','alt'=>'','decoding'=>'async']):'';
                return '<section class="ac-banner" data-surface="'.esc_attr($p['surface']).'" data-align="'.esc_attr($p['align']).'">'.$bg.'<div class="ac-banner__body">'.($p['title']!==''?'<h2 class="ac-heading">'.esc_html($p['title']).'</h2>':'').($p['text']!==''?'<p>'.esc_html($p['text']).'</p>':'')
                    .($p['cta']!==''&&$p['href']!==''?'<a class="ac-btn ac-btn--primary" href="'.esc_url($p['href']).'">'.esc_html($p['cta']).'</a>':'').'</div></section>';},'assets'=>['ac-layout','ac-commerce']]);
        $r->component('search',['label'=>'Busca em tempo real','category'=>'commerce','owner'=>'woocommerce',
            'props'=>['placeholder'=>['type'=>'string','max'=>80,'default'=>'O que você procura?']],
            'render'=>static fn($p)=>'<form class="ac-search" role="search" method="get" action="'.esc_url(home_url('/')).'" data-ac-search="'.esc_url(rest_url('wc/store/v1/products')).'"><label class="screen-reader-text" for="ac-s">Buscar produtos</label><input id="ac-s" type="search" name="s" autocomplete="off" placeholder="'.esc_attr($p['placeholder']).'"><input type="hidden" name="post_type" value="product"><button type="submit">Buscar</button><ul class="ac-search__out" role="listbox" hidden></ul></form>','assets'=>['ac-layout','ac-commerce','ac-commerce-js']]);
        $r->component('filters',['label'=>'Filtros dinâmicos','category'=>'commerce','owner'=>'woocommerce',
            'props'=>['price'=>['type'=>'bool','default'=>true],'categories'=>['type'=>'bool','default'=>true],'sort'=>['type'=>'bool','default'=>true]],
            'render'=>static function($p){
                $act=function_exists('wc_get_page_permalink')?wc_get_page_permalink('shop'):home_url('/');
                $h='<form class="ac-filters" method="get" action="'.esc_url($act).'">';
                if($p['categories']&&taxonomy_exists('product_cat')){$h.='<label>Categoria<select name="product_cat"><option value="">Todas</option>';
                    foreach(get_terms(['taxonomy'=>'product_cat','hide_empty'=>true])?:[] as $t){if(is_wp_error($t)||in_array($t->slug,['uncategorized','sem-categoria'],true))continue;$h.='<option value="'.esc_attr($t->slug).'"'.selected($_GET['product_cat']??'',$t->slug,false).'>'.esc_html($t->name).'</option>';}$h.='</select></label>';}
                if($p['price'])$h.='<label>Preço mínimo<input type="number" name="min_price" min="0" inputmode="numeric" value="'.esc_attr((string)absint($_GET['min_price']??0)?:'').'"></label><label>Preço máximo<input type="number" name="max_price" min="0" inputmode="numeric" value="'.esc_attr((string)absint($_GET['max_price']??0)?:'').'"></label>';
                if($p['sort'])$h.='<label>Ordenar<select name="orderby">'.implode('',array_map(fn($k,$l)=>'<option value="'.$k.'"'.selected($_GET['orderby']??'',$k,false).'>'.$l.'</option>',['','price','price-desc','date','popularity'],['Relevância','Menor preço','Maior preço','Novidades','Mais vendidos'])).'</select></label>';
                return $h.'<button class="ac-btn ac-btn--primary" type="submit">Aplicar</button></form>';},'assets'=>['ac-layout','ac-commerce']]);
        $r->component('product-buy',['label'=>'Variações e compra','category'=>'commerce','owner'=>'woocommerce',
            'props'=>['productId'=>['type'=>'int','min'=>0,'max_v'=>99999999,'default'=>0]],
            'render'=>static function($p){ // formulário nativo do WooCommerce: variações, swatches, estoque, parcelas
                $pr=function_exists('wc_get_product')?wc_get_product($p['productId']?:get_the_ID()):null;if(!$pr)return '';
                global $product;$old=$product;$product=$pr;ob_start();woocommerce_template_single_add_to_cart();$h=ob_get_clean();$product=$old;return '<div class="ac-buy">'.$h.'</div>';},'assets'=>['ac-layout','ac-commerce']]);
        $r->component('quick-view',['label'=>'Visualização rápida','category'=>'commerce','owner'=>'woocommerce','props'=>[],'render'=>static fn()=>Storefront::qv(),'assets'=>['ac-layout','ac-commerce','ac-commerce-js']]);
        $r->component('cart-drawer',['label'=>'Sacola (botão + gaveta)','category'=>'commerce','owner'=>'woocommerce',
            'props'=>['label'=>['type'=>'string','max'=>40,'default'=>'Sacola']],
            'render'=>static function($p){if(!function_exists('WC'))return '';$n=WC()->cart?WC()->cart->get_cart_contents_count():0;
                return '<button type="button" class="ac-hdr__act ac-hdr__bag" data-ac-sheet="ac-bag" aria-controls="ac-bag">'.Storefront::icon('bag',22).'<span class="ac-hdr__baglbl">'.esc_html($p['label']).'</span><span class="ac-count" data-ac-count'.($n?'':' hidden').'>'.(int)$n.'</span></button>'.Storefront::bag();},'assets'=>['ac-layout','ac-commerce','ac-commerce-js']]);
        $r->component('wishlist',['label'=>'Favoritos','category'=>'commerce','owner'=>'archgti-wishlist','props'=>[],'render'=>static fn()=>self::sc('archgti_wishlist'),'assets'=>['ac-layout','ac-commerce']]);
        $r->component('reviews',['label'=>'Avaliações','category'=>'commerce','owner'=>'archgti-reviews','props'=>[],'render'=>static fn()=>self::sc('archgti_reviews'),'assets'=>['ac-layout','ac-commerce']]);
        $r->component('coupon',['label'=>'Cupom','category'=>'commerce','owner'=>'woocommerce',
            'props'=>['code'=>['type'=>'string','max'=>40,'default'=>''],'note'=>['type'=>'string','max'=>160,'default'=>'']],
            'render'=>static function($p){ // só exibe cupom que EXISTE e está válido no WooCommerce; nunca cria nem altera cupons
                if($p['code']===''||!class_exists('WC_Coupon'))return '';$c=new \WC_Coupon($p['code']);if(!$c->get_id())return '';
                $exp=$c->get_date_expires();if($exp&&$exp->getTimestamp()<time())return '';
                return '<div class="ac-coupon"><span>'.esc_html($p['note']).'</span><button type="button" data-ac-copy="'.esc_attr($c->get_code()).'"><strong>'.esc_html(strtoupper($c->get_code())).'</strong> · copiar</button></div>';},'assets'=>['ac-layout','ac-commerce','ac-commerce-js']]);
        $r->component('newsletter',['label'=>'Newsletter','category'=>'commerce','owner'=>'archgti-marketing-engine','props'=>[],'render'=>static fn()=>self::sc('agme_inscricao'),'assets'=>['ac-layout','ac-commerce']]);
        $r->component('locations',['label'=>'Lojas','category'=>'commerce','owner'=>'archgti-conversion-engine','props'=>[],'render'=>static fn()=>self::sc('agce_lojas'),'assets'=>['ac-layout','ac-commerce']]);
        $r->component('hours',['label'=>'Horário de atendimento','category'=>'commerce','owner'=>'archgti-conversion-engine',
            'props'=>['location'=>['type'=>'string','max'=>40,'default'=>'registro']],
            'render'=>static fn($p)=>function_exists('agce_business_status_html')?agce_business_status_html(sanitize_key($p['location'])):'','assets'=>['ac-layout','ac-commerce']]);
        $r->component('whatsapp',['label'=>'WhatsApp','category'=>'commerce','owner'=>'archgti-conversion-engine',
            'props'=>['location'=>['type'=>'string','max'=>40,'default'=>'registro'],'text'=>['type'=>'string','max'=>60,'default'=>'Chamar no WhatsApp']],
            'render'=>static function($p){if(!function_exists('agce_business_location'))return '';$l=agce_business_location(sanitize_key($p['location']));$d=preg_replace('/\D/','',(string)($l['phone']??''));
                return $d===''?'':'<a class="ac-btn ac-btn--primary ac-wa" href="'.esc_url('https://wa.me/55'.$d).'" rel="noopener">'.esc_html($p['text']).'</a>';},'assets'=>['ac-layout','ac-commerce']]);
        $r->component('menu',['label'=>'Menu','category'=>'navigation',
            'props'=>['location'=>['type'=>'string','max'=>40,'default'=>'primary'],'orient'=>['type'=>'enum','options'=>['row','column'],'default'=>'row','responsive'=>true]],
            'render'=>static fn($p)=>(string)wp_nav_menu(['theme_location'=>sanitize_key($p['location']),'container'=>'nav','container_class'=>'ac-menu','menu_class'=>'ac-menu__list','echo'=>false,'fallback_cb'=>false,'depth'=>2]),'assets'=>['ac-layout','ac-commerce']]);
        $r->component('account',['label'=>'Conta do cliente','category'=>'commerce','owner'=>'woocommerce','props'=>['mode'=>['type'=>'enum','options'=>['link','full'],'default'=>'full'],
                'authTitle'=>['type'=>'string','max'=>80,'default'=>'Que bom te ver por aqui'],'authText'=>['type'=>'string','max'=>200,'default'=>'Entre para acompanhar pedidos, salvar favoritos e comprar mais rápido.'],
                'google'=>['type'=>'enum','options'=>['soon','hidden'],'default'=>'soon']],
            'render'=>static function($p){if($p['mode']==='link')return '<a class="ac-btn ac-btn--ghost" href="'.esc_url(function_exists('wc_get_page_permalink')?wc_get_page_permalink('myaccount'):'/').'">'.(is_user_logged_in()?'Minha conta':'Entrar').'</a>';
                if(is_user_logged_in())return self::sc('woocommerce_my_account');
                return self::auth($p);},'assets'=>['ac-layout','ac-commerce','ac-commerce-js']]);
        $r->component('checkout',['label'=>'Finalização da compra','category'=>'commerce','owner'=>'woocommerce','props'=>['part'=>['type'=>'enum','options'=>['cart','checkout','tracking'],'default'=>'checkout']],
            'render'=>static fn($p)=>$p['part']==='tracking'?self::tracking():self::sc(['cart'=>'woocommerce_cart','checkout'=>'woocommerce_checkout'][$p['part']]),'assets'=>['ac-layout','ac-commerce']]);
        $r->component('consent',['label'=>'Preferências e consentimento','category'=>'commerce','owner'=>'archgti-consent','props'=>[],
            'render'=>static fn()=>self::sc('agco_preferencias').self::sc('agce_preferencias'),'assets'=>['ac-layout','ac-commerce']]);
        $r->component('support-signature',['label'=>'Assinatura ArchGTi.Tech','category'=>'commerce','owner'=>'archgti-conversion-engine','props'=>[],
            'render'=>static fn()=>function_exists('agce_provider_signature')?'<p class="ac-signature">'.agce_provider_signature().'</p>':'','assets'=>['ac-layout','ac-commerce']]);
        $r->component('main-content',['label'=>'Conteúdo principal (nativo)','category'=>'template','owner'=>'woocommerce','props'=>[],
            'render'=>static fn()=>\ArchGTi\MundoM\Core\Seasonal\Frontend::slot().self::main(),'assets'=>['ac-layout','ac-commerce']]);
        $r->component('site-logo',['label'=>'Logotipo','category'=>'navigation','props'=>['media'=>['type'=>'media','default'=>0]],
            'render'=>static function($p){$i=$p['media']?wp_get_attachment_image((int)$p['media'],'medium',false,['class'=>'ac-logo__img','alt'=>get_bloginfo('name')]):esc_html(get_bloginfo('name'));return '<a class="ac-logo" href="'.esc_url(home_url('/')).'">'.$i.'</a>';},'assets'=>['ac-layout','ac-commerce']]);
        $r->source('wc.in_stock',static fn($c)=>($p=function_exists('wc_get_product')?wc_get_product(get_the_ID()):null)?$p->is_in_stock():true);
        $r->source('wc.on_sale',static fn($c)=>($p=function_exists('wc_get_product')?wc_get_product(get_the_ID()):null)?$p->is_on_sale():false);
        $r->source('wc.has_items',static fn($c)=>function_exists('WC')&&WC()->cart?!WC()->cart->is_empty():false);
        $r->source('wc.product.title',static fn($c)=>get_the_title());
        $r->source('site.name',static fn($c)=>get_bloginfo('name'));
    }
    /**
     * Detalhe do produto montado com as funções nativas do WooCommerce, independente do tema
     * (temas de blocos removem os ganchos clássicos do resumo). Ganchos de terceiros continuam rodando.
     */
    /** Cadastro: pede o nome (o WooCommerce só pede e-mail) e guarda como nome e nome de cobrança. A senha segue a opção da loja. */
    public static function authHooks(): void {
        // 1.2.0-alpha.16 (MUNDO-132): na central de Oportunidades (conversion-engine), só a apresentação muda quando o ArchCore monta a
        // página: cards .ac-card da vitrine e um único título (o do cabeçalho da página). Produtos, ordem, campanhas e cupons seguem do CE.
        // Rótulo acessível do seletor de ordenação: a tradução do WooCommerce para "Shop order" é "Pedido da loja".
        add_filter('gettext_woocommerce',static fn($t,$x)=>$x==='Shop order'?'Ordenar produtos':$t,10,2);
        // Atributo cadastrado com ":" no nome ("tamanhos:") virava "TAMANHOS: : 38" junto da opção escolhida.
        add_filter('woocommerce_attribute_label',static fn($l)=>rtrim((string)$l,' :'),20);
        // Produto (pedido do operador 06/12): no lugar do card único, carrossel com os cupons e campanhas ativos que valem para este produto
        // (locais do produto primeiro, depois os gerais da loja). agce_eligible() aplica datas, pausa, público e alvo; nada é recalculado aqui.
        add_filter('agce_product_offers_html',static function($h,$product){
            if(!Isolation::on()||!function_exists('agce_eligible')||!$product instanceof \WC_Product||(function_exists('agce_preview_campaign')&&agce_preview_campaign()))return $h;
            // Campanhas do seletor de variação continuam no card original do CE (só aparecem com a variação escolhida).
            $list=[];foreach(['product','home','category','center'] as $pl)foreach(agce_eligible($pl,$product) as $c)$list[(int)$c['id']]=$c;
            if(!$list)return $h;
            return '<div class="ac-pd-offers">'.Storefront::promo(array_slice(array_values($list),0,6),'Cupons e campanhas',7,$product).'</div>'.agce_render('variation',$product);},10,2);
        // Minha Conta › endereço de cobrança: o PagBank registra "Tipo de pessoa" e "CPF" próprios (campos adicionais _wc_billing/pagbank/*),
        // vazios e obrigatórios, ao lado dos do plugin de campos BR. O cliente via tudo duplicado e, preenchendo só um, não salvava.
        // Os campos do PagBank passam a receber os mesmos valores dos campos BR antes da validação (a obrigatoriedade continua) e a duplicata é ocultada no CSS.
        add_action('template_redirect',static function(){
            if(empty($_POST['save_address'])||!function_exists('is_account_page')||!is_account_page())return;
            foreach(['persontype'=>'billing_persontype','cpf'=>'billing_cpf','cnpj'=>'billing_cnpj','company'=>'billing_company'] as $k=>$src){
                $dst='_wc_billing/pagbank/'.$k;
                if(array_key_exists($dst,$_POST)&&trim((string)$_POST[$dst])===''&&isset($_POST[$src])&&is_scalar($_POST[$src])&&trim((string)$_POST[$src])!=='')$_POST[$dst]=$_POST[$src];
            }},1);
        add_filter('agce_center_show_heading',static fn($s)=>Isolation::on()?false:$s);
        add_filter('agce_center_grid_html',static function($h,$ids){
            if(!Isolation::on()||!is_array($ids))return $h;$out='';
            foreach($ids as $id){$p=function_exists('wc_get_product')?wc_get_product((int)$id):null;if($p)$out.=Storefront::card($p);}
            return $out===''?$h:'<div class="ac-grid agce-acgrid" data-cols="4" data-cols-t="3" data-cols-m="2" data-gap="16">'.$out.'</div>';},10,2);
        // Downloads só aparece se a loja vender algo baixável (moda não vende): menu mais curto.
        // A página /track/ publicada contém o shortcode nativo: com o rastreio público ligado no ArchPanel 2, ele passa a mostrar o formulário e a linha do tempo do tema.
        add_filter('pre_do_shortcode_tag',static function($out,$tag){return $tag==='woocommerce_order_tracking'&&class_exists('\\ArchGTi\\Panel2\\Tracking')&&\ArchGTi\Panel2\Tracking::publicOn()?self::trackingPage():$out;},10,2);
        add_filter('woocommerce_account_menu_items',static function($m){if(isset($m['downloads'])&&function_exists('wc_get_products')&&!wc_get_products(['downloadable'=>true,'limit'=>1,'return'=>'ids']))unset($m['downloads']);return $m;},20);
        // Favoritos abre sobre a página inicial da conta: sem isto, "Painel" ficava marcado junto.
        add_filter('woocommerce_account_menu_item_classes',static function($c,$endpoint){if(!isset($_GET['archgti-wishlist']))return $c;$c=array_values(array_diff($c,['is-active']));if($endpoint==='archgti-wishlist')$c[]='is-active';return $c;},10,2);
        // "Sair" é sempre o último item, mesmo quando outro plugin acrescenta páginas depois dele.
        add_filter('woocommerce_account_menu_items',static function($m){if(isset($m['customer-logout'])){$out=$m['customer-logout'];unset($m['customer-logout']);$m['customer-logout']=$out;}return $m;},99);
        add_action('woocommerce_account_dashboard',[self::class,'dashboard'],5);
        add_action('woocommerce_register_form_start',static function(){$v=isset($_POST['ac_first_name'])?sanitize_text_field(wp_unslash($_POST['ac_first_name'])):'';
            echo '<p class="woocommerce-form-row form-row form-row-wide"><label for="reg_ac_first_name">Seu nome&nbsp;<span class="required" aria-hidden="true">*</span></label><input type="text" class="woocommerce-Input input-text" name="ac_first_name" id="reg_ac_first_name" autocomplete="given-name" maxlength="60" required value="'.esc_attr($v).'"></p>';},20);
        add_filter('woocommerce_process_registration_errors',static function($err){if(isset($_POST['register'])&&trim(sanitize_text_field(wp_unslash($_POST['ac_first_name']??'')))==='')$err->add('ac_first_name','Informe seu nome para criar a conta.');return $err;});
        // 1.2.0-alpha.4: o cadastro nativo da conta passa pelo mesmo limitador anti-abuso do formulário /auth (mundo-m-auth-form)
        // e exige senha de 8+ caracteres no servidor quando o cliente escolhe a senha (o medidor do WooCommerce é só no navegador).
        add_filter('woocommerce_process_registration_errors',static function($err,$user,$pass,$email){
            if(!is_wp_error($err)||$err->has_errors())return $err;
            if('no'===get_option('woocommerce_registration_generate_password')&&strlen((string)$pass)<8)$err->add('ac_password','Use uma senha com pelo menos 8 caracteres.');
            elseif(class_exists('MundoMAuthGuard')&&!(new \MundoMAuthGuard())->allow('register',(string)$email))$err->add('ac_rate','Muitas tentativas. Aguarde alguns minutos e tente novamente.');
            return $err;},30,4);
        add_action('woocommerce_created_customer',static function($id){$n=trim(sanitize_text_field(wp_unslash($_POST['ac_first_name']??'')));if($n==='')return;
            update_user_meta($id,'first_name',$n);update_user_meta($id,'billing_first_name',$n);wp_update_user(['ID'=>$id,'display_name'=>$n]);});
        self::checkoutHooks();
        // Foto de reserva da categoria (Storefront::catFallbackImage) não pode ficar presa num produto que esgotou.
        add_action('woocommerce_product_set_stock_status',static function($id){foreach(wc_get_product_term_ids((int)$id,'product_cat') as $t)delete_transient('ac_catimg_'.$t);});
    }

    /**
     * 1.2.0-alpha.15 — checkout guiado. Só apresentação: o Fluid continua dono das etapas, do frete e do pagamento.
     * - Celular: o cabeçalho do Fluid (com o total e o resumo) não existe no shell; este botão abre o mesmo flyout
     *   do Fluid ([data-flyout-order-review]) e o total vem do carrinho, atualizado pelos fragmentos do WooCommerce.
     * - Rótulo das observações vinha em inglês ("Order Notes") do editor de campos.
     */
    public static function checkoutHooks(): void {
        $total=static fn()=>'<strong class="ac-co-sum__total">'.(function_exists('WC')&&WC()->cart?wp_kses_post(WC()->cart->get_total()):'').'</strong>';
        add_action('woocommerce_before_checkout_form',static function()use($total){
            if(!Isolation::on()||!class_exists('FluidCheckout'))return;
            echo '<button type="button" class="ac-co-sum" data-flyout-toggle data-flyout-target="[data-flyout-order-review]" aria-controls="fc-checkout-order-review">'
                .'<span>Resumo do pedido</span>'.$total()
                .'<svg class="ac-co-sum__chev" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button>';
        },5);
        add_filter('woocommerce_update_order_review_fragments',static function($f)use($total){$f['.ac-co-sum__total']=$total();return $f;});
        // Tradução do Fluid para o pacote de frete ("Shipping" no contexto "shipping packages") é "Remessa"; na loja o termo é "Entrega".
        add_filter('gettext_with_context_fluid-checkout',static fn($t,$x,$c)=>($c==='shipping packages'&&$x==='Shipping')?'Entrega':$t,10,3);
        add_filter('woocommerce_checkout_fields',static function($f){
            if(isset($f['order']['order_comments']['label'])&&in_array(strtolower(trim($f['order']['order_comments']['label'])),['order notes','notes about your order'],true))$f['order']['order_comments']['label']='Observações do pedido';
            return $f;},9999);
    }

    /** Painel da conta: atalhos e último pedido, com dados do próprio WooCommerce. */
    public static function dashboard(): void {
        $uid=get_current_user_id();if(!$uid)return;
        $last=wc_get_orders(['customer_id'=>$uid,'limit'=>1,'orderby'=>'date','order'=>'DESC']);$o=$last[0]??null;
        $count=count(wc_get_orders(['customer_id'=>$uid,'limit'=>50,'return'=>'ids']));
        $items=wc_get_account_menu_items();$t=[];
        $def=['orders'=>['Pedidos',$count?($count>=50?'50+ pedidos':sprintf(_n('%d pedido','%d pedidos',$count),$count)):'Nenhum pedido ainda','bag'],
              'edit-address'=>['Endereços','Entrega e cobrança','pin'],'edit-account'=>['Seus dados','Nome, e-mail e senha','user']];
        foreach($def as $k=>[$l,$d,$i])if(isset($items[$k]))$t[]='<a class="ac-dash__tile" href="'.esc_url(wc_get_account_endpoint_url($k)).'">'.Storefront::icon($i,22).'<strong>'.esc_html($l).'</strong><span>'.esc_html($d).'</span></a>';
        $wl=get_page_by_path('favoritos');if($wl)$t[]='<a class="ac-dash__tile" href="'.esc_url(get_permalink($wl)).'">'.Storefront::icon('heart',22).'<strong>Favoritos</strong><span>Peças salvas para depois</span></a>';
        echo '<div class="ac-dash">';
        if($o)echo '<section class="ac-dash__last"><p class="ac-eyebrow">Último pedido</p><div class="ac-dash__order"><div><strong>Pedido #'.esc_html($o->get_order_number()).'</strong><span>'.esc_html(wc_format_datetime($o->get_date_created())).' · '.esc_html(wc_get_order_status_name($o->get_status())).'</span></div><div class="ac-dash__total">'.wp_kses_post($o->get_formatted_order_total()).'</div><a class="ac-btn ac-btn--ghost" href="'.esc_url($o->get_view_order_url()).'">Ver pedido</a></div></section>';
        else echo '<section class="ac-dash__last is-empty"><p class="ac-eyebrow">Seus pedidos</p><p>Você ainda não fez nenhum pedido. Quando fizer, ele aparece aqui com o status atualizado.</p><a class="ac-btn ac-btn--primary" href="'.esc_url(wc_get_page_permalink('shop')).'">Ver novidades</a></section>';
        echo '<div class="ac-dash__tiles">'.implode('',$t).'</div></div>';
    }

    /** Rastreio: com o ArchPanel 2 ativo, consulta pelo código de rastreio e mostra a linha do tempo; sem ele, mantém o formulário nativo do WooCommerce. */
    /** Rastreio dentro do conteúdo da página: garante o CSS da loja, que só o motor de layout carregaria sozinho. */
    private static function trackingPage(): string {
        $a=\ArchGTi\MundoM\Core\Runtime::instance()->assets();
        foreach(['ac-layout','ac-commerce'] as $id)$a->enqueue($id);
        return self::tracking();
    }
    public static function tracking(): string {
        $wa=preg_replace('/\D/','',(string)(get_option('archcore_media_kit')['whatsapp']??''));
        $help='<aside class="ac-track__help"><h3>Como encontrar</h3><ol><li><strong>Código de rastreio</strong><span>Está no e-mail do seu pedido, no formato MM-XXXXX-XXXXX.</span></li><li><strong>Quer ver o endereço?</strong><span>Informe também o e-mail da compra (opcional).</span></li><li><strong>Tem conta?</strong><span>Entre e veja todos os pedidos em <a href="'.esc_url(wc_get_account_endpoint_url('orders')).'">Minha conta</a>.</span></li></ol>'
            .($wa!==''?'<a class="ac-track__wa" href="'.esc_url('https://wa.me/55'.$wa).'" target="_blank" rel="noopener">'.Storefront::icon('whatsapp',18).'<span>Precisa de ajuda? Fale com a gente</span></a>':'').'</aside>';
        if(!class_exists('\ArchGTi\Panel2\Tracking')||!\ArchGTi\Panel2\Tracking::publicOn()){
            return '<div class="ac-track"><section class="ac-track__card"><span class="ac-track__ico">'.Storefront::icon('truck',26).'</span><h2>Onde está meu pedido?</h2><p>Digite o número do pedido e o e-mail usado na compra para ver o status.</p>'.self::sc('woocommerce_order_tracking').'</section>'
                .'<aside class="ac-track__help"><h3>Como encontrar</h3><ol><li><strong>Número do pedido</strong><span>Está no e-mail de confirmação, logo no assunto.</span></li><li><strong>E-mail da compra</strong><span>O mesmo que você informou na finalização.</span></li></ol></aside></div>';
        }
        $code=isset($_POST['ac_code'])?sanitize_text_field(wp_unslash($_POST['ac_code'])):(isset($_GET['rastreio'])?sanitize_text_field(wp_unslash($_GET['rastreio'])):'');
        $mail=isset($_POST['ac_mail'])?sanitize_email(wp_unslash($_POST['ac_mail'])):'';
        $res=null;$err='';
        if($code!==''){
            if(!defined('DONOTCACHEPAGE'))define('DONOTCACHEPAGE',true);
            do_action('litespeed_control_set_nocache','archgti tracking');
            if(!headers_sent())nocache_headers();
            $res=\ArchGTi\Panel2\Tracking::lookup($code,$mail);
            if(is_wp_error($res)){$err=$res->get_error_message();$res=null;}
        }
        $form='<form class="ac-track__form" method="post" action="'.esc_url(get_permalink()?:'').'"><label><span>Código de rastreio</span><input name="ac_code" required autocomplete="off" autocapitalize="characters" placeholder="MM-XXXXX-XXXXX" value="'.esc_attr($code).'"></label>'
            .'<label><span>E-mail da compra <em>(opcional, mostra o destino)</em></span><input type="email" name="ac_mail" autocomplete="email" placeholder="voce@email.com" value="'.esc_attr($mail).'"></label>'
            .'<button class="ac-btn ac-btn--primary" type="submit">Rastrear</button></form>';
        $card='<section class="ac-track__card"><span class="ac-track__ico">'.Storefront::icon('truck',26).'</span><h2>Onde está meu pedido?</h2><p>Digite o código de rastreio que enviamos por e-mail para ver o andamento.</p>'.$form
            .($err!==''?'<p class="ac-track__err" role="alert">'.esc_html($err).'</p>':'').'</section>';
        if(!$res)return '<div class="ac-track">'.$card.$help.'</div>';
        $ev=$res['events'];$done=false;
        $items='';foreach($ev as $n=>$e){
            $items.='<li class="ac-tl__item'.($n===0?' is-current':'').'"><span class="ac-tl__dot" aria-hidden="true"></span><div><strong>'.esc_html($e['label']).'</strong><time datetime="'.esc_attr($e['at']).'">'.esc_html(wp_date('d/m/Y \à\s H:i',strtotime($e['at']))).'</time>'.($e['note']!==''?'<p>'.esc_html($e['note']).'</p>':'').'</div></li>';
        }
        $dest='';if(!empty($res['destination'])){$d=$res['destination'];$dest='<p class="ac-tl__dest">Entrega para <strong>'.esc_html($d['recipient']??'').'</strong>'.(!empty($d['neighborhood'])?' · '.esc_html($d['neighborhood']):'').(!empty($d['city'])?' · '.esc_html($d['city']).(!empty($d['state'])?'/'.esc_html($d['state']):''):'').'</p>';}
        $result='<section class="ac-tl" aria-label="Andamento do pedido"><header class="ac-tl__head"><div><p class="ac-eyebrow">Código '.esc_html($res['code']).'</p><h3>'.esc_html($res['status']).'</h3><p>'.esc_html($res['mode']).'</p></div></header>'.$dest.'<ol class="ac-tl__list">'.$items.'</ol></section>';
        return '<div class="ac-track ac-track--result"><div class="ac-track__main">'.$result.'</div>'.$card.'</div>';
    }

    /** Acesso do cliente: os formulários continuam sendo os do WooCommerce (nonce, validação, ganchos de terceiros); aqui só a moldura. */
    public static function auth(array $p): string {
        $lost=function_exists('is_wc_endpoint_url')&&(is_wc_endpoint_url('lost-password')||isset($_GET['reset-link-sent'])||isset($_GET['show-reset-form']));
        $reg='yes'===get_option('woocommerce_enable_myaccount_registration');
        $g=static function()use($p){
            /* Acesso com Google: se o Account Manager tem o botão real (login ligado), ele ocupa este lugar; senão, o marcador "em breve" (prop google=soon). */
            $real=apply_filters('archgti_mundom/auth/google','',str_contains((string)current_action(),'register')?'register':'login');
            if(is_string($real)&&$real!==''){echo '<div class="ac-auth__social">'.$real.'</div><p class="ac-auth__or"><span>ou com e-mail</span></p>';return;}
            if(($p['google']??'soon')!=='soon')return;
            echo '<button type="button" class="ac-auth__google" disabled aria-disabled="true"><img src="'.esc_url(plugins_url('assets/frontend/google/google-g.svg',ARCHGTI_MUNDOM_FILE)).'" alt="" width="18" height="18"><span>Continuar com Google</span><em>em breve</em></button>'
                .'<p class="ac-auth__or"><span>ou com e-mail</span></p>';};
        if(!$lost){add_action('woocommerce_login_form_start',$g,1);if($reg)add_action('woocommerce_register_form_start',$g,1);}
        $form=self::sc('woocommerce_my_account');
        remove_action('woocommerce_login_form_start',$g,1);remove_action('woocommerce_register_form_start',$g,1);
        $head='<header class="ac-auth__head"><h2>'.esc_html($lost?'Recuperar acesso':$p['authTitle']).'</h2><p>'.esc_html($lost?'Informe seu e-mail ou usuário e enviaremos um link para criar uma nova senha.':$p['authText']).'</p></header>';
        if(!$lost&&$reg)$head='<header class="ac-auth__head" data-ac-auth-alt="login"><h2>'.esc_html($p['authTitle']).'</h2><p>'.esc_html($p['authText']).'</p></header>'
            .'<header class="ac-auth__head" data-ac-auth-alt="register" hidden><h2>Crie sua conta</h2><p>Leva menos de um minuto.</p><ul class="ac-auth__perks"><li>Pedidos e rastreio em um só lugar</li><li>Favoritos salvos em qualquer aparelho</li><li>Finalização mais rápida</li></ul></header>';
        $tabs=(!$lost&&$reg)?'<div class="ac-auth__tabs" role="tablist" aria-label="Acesso"><button type="button" role="tab" aria-selected="true" data-ac-auth="login">Entrar</button><button type="button" role="tab" aria-selected="false" data-ac-auth="register">Criar conta</button></div>':'';
        $foot=$lost?'<p class="ac-auth__alt"><a href="'.esc_url(wc_get_page_permalink('myaccount')).'">Voltar para o login</a></p>'
            :($reg?'<p class="ac-auth__alt" data-ac-auth-alt="login">Ainda não tem conta? <button type="button" data-ac-auth="register">Criar conta grátis</button></p><p class="ac-auth__alt" data-ac-auth-alt="register" hidden>Já tem conta? <button type="button" data-ac-auth="login">Entrar</button></p>'
            :('yes'===get_option('woocommerce_enable_signup_and_login_from_checkout')?'<p class="ac-auth__alt">Ainda não tem conta? Você cria a sua ao finalizar a primeira compra.</p>':''));
        return '<section class="ac-auth'.($reg&&!$lost?' has-tabs':'').'" data-ac-auth-root>'.$head.$tabs.$form.$foot.'</section>';
    }

    private static function productDetail(): string {
        global $product;$product=wc_get_product(get_the_ID());if(!$product)return '';
        foreach(['flexslider','zoom','photoswipe'] as $f)add_filter('woocommerce_single_product_'.$f.'_enabled','__return_true');
        // 1.2.0-alpha.16 (MUNDO-127): setas no slider (o padrão do WooCommerce é só miniaturas, que no celular ficavam com 21px).
        add_filter('woocommerce_single_product_carousel_options',static fn($o)=>array_merge((array)$o,['directionNav'=>true,'prevText'=>'Foto anterior','nextText'=>'Próxima foto','touch'=>true]));
        $enq=static function(){foreach(['flexslider','zoom','photoswipe-ui-default','wc-single-product','wc-add-to-cart-variation'] as $h)if(wp_script_is($h,'registered'))wp_enqueue_script($h);
            if(wp_style_is('photoswipe-default-skin','registered'))wp_enqueue_style('photoswipe-default-skin');};
        did_action('wp_enqueue_scripts')?$enq():add_action('wp_enqueue_scripts',$enq,30); // o corpo é montado antes do wp_head
        $def=['woocommerce_template_single_title'=>5,'woocommerce_template_single_rating'=>10,'woocommerce_template_single_price'=>10,'woocommerce_template_single_excerpt'=>20,'woocommerce_template_single_add_to_cart'=>30,'woocommerce_template_single_meta'=>40,'woocommerce_template_single_sharing'=>50];
        ob_start();
        if(function_exists('woocommerce_output_all_notices'))woocommerce_output_all_notices();
        echo '<div class="woocommerce ac-pd"><div id="product-'.(int)$product->get_id().'" class="'.esc_attr(implode(' ',wc_get_product_class('',$product))).'">';
        woocommerce_show_product_sale_flash();woocommerce_show_product_images();
        echo '<div class="summary entry-summary">';
        woocommerce_template_single_title();woocommerce_template_single_rating();woocommerce_template_single_price();
        $note=(string)apply_filters('archgti_mundom/card_price_note','',$product);if($note!=='')echo '<div class="ac-card__note">'.wp_kses_post($note).'</div>';
        woocommerce_template_single_excerpt();woocommerce_template_single_add_to_cart();
        $removed=[];foreach($def as $fn=>$pr)if(has_action('woocommerce_single_product_summary',$fn)===$pr){remove_action('woocommerce_single_product_summary',$fn,$pr);$removed[$fn]=$pr;}
        do_action('woocommerce_single_product_summary'); // somente acréscimos de outros plugins
        foreach($removed as $fn=>$pr)add_action('woocommerce_single_product_summary',$fn,$pr);
        woocommerce_template_single_meta();
        echo '</div>';
        if(function_exists('woocommerce_output_product_data_tabs'))woocommerce_output_product_data_tabs();
        echo '</div></div>';
        return (string)ob_get_clean();
    }
    /** Conteúdo nativo do contexto: mantém SEO, paginação, URLs e a lógica do WooCommerce. */
    private static function main(): string {
        ob_start();
        if(function_exists('is_product')&&is_product()){while(have_posts()){the_post();echo self::productDetail();}}
        elseif((function_exists('is_shop')&&(is_shop()||is_product_taxonomy()))||is_search()||is_home()||is_archive()){
            global $wp_query;
            if(have_posts()){if(function_exists('woocommerce_result_count')&&!is_search()&&(is_shop()||is_product_taxonomy())){echo '<div class="ac-toolbar">';woocommerce_result_count();woocommerce_catalog_ordering();echo '</div>';}echo '<div class="ac-products" data-cols="4">';while(have_posts()){the_post();$pr=function_exists('wc_get_product')?wc_get_product(get_the_ID()):null;
                if($pr)echo $pr->is_in_stock()?self::card($pr,['quick'=>true]):'';else echo '<article class="ac-post"><h2><a href="'.esc_url(get_permalink()).'">'.esc_html(get_the_title()).'</a></h2><p>'.esc_html(get_the_excerpt()).'</p></article>';}echo '</div>';
                echo Storefront::qv();the_posts_pagination(['mid_size'=>1,'prev_text'=>'‹','next_text'=>'›']);}
            else echo self::empty_msg('Nada encontrado por aqui. Tente outra busca ou veja as categorias.');
        }elseif(is_404())echo '<section class="ac-error"><p class="ac-error__code" aria-hidden="true">404</p><h1 class="ac-heading">Essa página saiu de órbita.</h1><p>O endereço pode ter mudado. Volte para a loja e continue de onde parou.</p><a class="ac-btn ac-btn--accent ac-btn--lg" href="'.esc_url(home_url('/')).'">Ir para a loja</a></section>';
        else{while(have_posts()){the_post();echo '<div class="ac-text ac-page'.esc_attr(Isolation::contentClass()).'">';the_content();echo '</div>';}}
        return (string)ob_get_clean();
    }
}
