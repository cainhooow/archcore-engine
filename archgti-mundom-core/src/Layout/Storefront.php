<?php
namespace ArchGTi\MundoM\Core\Layout;
defined('ABSPATH') || exit;
/**
 * Componentes de vitrine da Mundo Masculino (identidade do Experimento 1 + geometria do protótipo v3).
 * Todos são configuráveis pelo editor ArchCore (props declaradas aqui; o editor lê o registro pela REST).
 * Dados comerciais vêm dos donos: WooCommerce (preço, estoque, variações, carrinho pela Store API),
 * archgti-wishlist (favoritos), archgti-conversion-engine (lojas, horários, WhatsApp, assinatura),
 * archgti-marketing-engine (inscrição com consentimento). Nada de preço, Pix ou parcela é calculado aqui:
 * o serviço financeiro pode acrescentar a linha de pagamento pelo filtro `archgti_mundom/card_price_note`.
 */
final class Storefront {
    private const I=[
        'search'=>'<circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>',
        'user'=>'<circle cx="12" cy="8" r="4"/><path d="M4 21c1.5-4 4.5-6 8-6s6.5 2 8 6"/>',
        'heart'=>'<path d="M12 20s-7-4.4-9-9.1C1.7 7.6 3.9 4 7.4 4c2 0 3.4 1.1 4.6 2.7C13.2 5.1 14.6 4 16.6 4c3.5 0 5.7 3.6 4.4 6.9C19 15.6 12 20 12 20z"/>',
        'bag'=>'<path d="M5 8h14l-1 12H6L5 8z"/><path d="M9 8V6a3 3 0 0 1 6 0v2"/>',
        'menu'=>'<path d="M4 7h16M4 12h16M4 17h10"/>',
        'close'=>'<path d="M6 6l12 12M18 6 6 18"/>',
        'truck'=>'<path d="M3 6h11v10H3zM14 10h4l3 3v3h-7"/><circle cx="7" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
        'pix'=>'<path d="M12 3l9 9-9 9-9-9 9-9z"/><path d="M8.5 12h7"/>',
        'tag'=>'<path d="M3 12V4h8l9 9-8 8-9-9z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
        'bolt'=>'<path d="M13 3 5 14h6l-1 7 8-11h-6l1-7z"/>',
        'swap'=>'<path d="M4 12a8 8 0 0 1 14-5.3L20 9"/><path d="M20 4v5h-5"/><path d="M20 12a8 8 0 0 1-14 5.3L4 15"/><path d="M4 20v-5h5"/>',
        'chat'=>'<path d="M4 5h16v11H9l-5 4V5z"/>',
        'shield'=>'<path d="M12 3l8 3v6c0 4.5-3.4 8-8 9-4.6-1-8-4.5-8-9V6l8-3z"/><path d="m9 12 2 2 4-4"/>',
        'store'=>'<path d="M4 10h16v10H4zM3 10l2-6h14l2 6"/><path d="M10 20v-5h4v5"/>',
        'pin'=>'<path d="M12 21s-7-6.2-7-11a7 7 0 0 1 14 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>',
        'phone'=>'<path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a1 1 0 0 1-1 1A16 16 0 0 1 4 5a1 1 0 0 1 1-1z"/>',
        'arrow'=>'<path d="M5 12h14M13 6l6 6-6 6"/>',
        'home'=>'<path d="M4 11 12 4l8 7v9h-5v-6H9v6H4z"/>',
        'grid'=>'<rect x="4" y="4" width="7" height="7" rx="2"/><rect x="13" y="4" width="7" height="7" rx="2"/><rect x="4" y="13" width="7" height="7" rx="2"/><rect x="13" y="13" width="7" height="7" rx="2"/>',
        'eye'=>'<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
        'instagram'=>'<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1"/>',
        'tiktok'=>'<path d="M14 3v11.5a3.5 3.5 0 1 1-3.5-3.5"/><path d="M14 3c.5 3 2.5 5 5.5 5"/>',
        'facebook'=>'<path d="M14 21v-8h3l.5-3.5H14V7.5c0-1 .4-1.8 1.9-1.8H18V2.6A25 25 0 0 0 15.3 2.5C12.6 2.5 11 4 11 7v2.5H8V13h3v8"/>',
        'whatsapp'=>'<path d="M4 20l1.3-4A8 8 0 1 1 8 18.8L4 20z"/><path d="M9 9.5c.3 2.2 2.3 4.2 4.5 4.5l1.2-1.2 2 .8c-.2 1.3-1.3 2-2.6 1.8A7 7 0 0 1 8 9.3c-.2-1.3.5-2.4 1.8-2.6l.8 2z"/>',
        'minus'=>'<path d="M6 12h12"/>','plus'=>'<path d="M12 6v12M6 12h12"/>','trash'=>'<path d="M5 7h14M10 7V5h4v2M7 7l1 13h8l1-13"/>',
        'check'=>'<path d="m5 12 5 5 9-10"/>',
    ];
    private static bool $bag=false;private static bool $mmenu=false;private static bool $qv=false;
    public static function icon(string $n,int $s=20): string {
        return isset(self::I[$n])?'<svg class="ac-i" width="'.$s.'" height="'.$s.'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">'.self::I[$n].'</svg>':'';
    }
    private static function img(int $id,string $size,array $a=[]): string {return $id?(string)wp_get_attachment_image($id,$size,false,$a+['loading'=>'lazy','decoding'=>'async']):'';}
    private static function url(string $u,string $fallback=''): string {return $u!==''?$u:$fallback;}
    private static function shop(): string {return function_exists('wc_get_page_permalink')?wc_get_page_permalink('shop'):home_url('/');}
    /** Texto curto com destaque entre colchetes: "Enviamos para [todo o Brasil]". Escapa tudo antes. */
    private static function mark(string $t): string {return (string)preg_replace('/\[([^\]]{1,80})\]/u','<b>$1</b>',esc_html($t));}
    private static function lines(string $t,int $max=8): array {return array_slice(array_values(array_filter(array_map('trim',preg_split('/\r?\n/',$t)))),0,$max);}
    private static function money($n): string {return function_exists('wc_price')?wp_strip_all_tags(wc_price((float)$n)):number_format((float)$n,2,',','.');}

    /* ---------- card de produto (estoque esgotado nunca aparece) ---------- */
    /** Variações COM estoque: [rótulo => id da variação]. */
    public static function sizes(\WC_Product $p): array {
        if(!$p->is_type('variable'))return [];
        $o=[];foreach($p->get_children() as $vid){$v=wc_get_product($vid);if(!$v||!$v->is_in_stock()||!$v->is_purchasable())continue;
            $at=array_values(array_filter($v->get_attributes()));if(!$at)continue;
            $o[self::attrLabel($p,array_keys($v->get_attributes())[0],(string)$at[0])]=$vid;}
        return $o;
    }
    private static function attrLabel(\WC_Product $p,string $tax,string $slug): string {
        if(taxonomy_exists($tax)){$t=get_term_by('slug',$slug,$tax);if($t)return $t->name;}
        return $slug===''?'Único':ucfirst($slug);
    }
    private static function badge(\WC_Product $p): string {
        if($p->is_on_sale()){$r=(float)$p->get_regular_price();$s=(float)$p->get_sale_price();
            if($p->is_type('variable')){$r=(float)$p->get_variation_regular_price('max');$s=(float)$p->get_variation_sale_price('max');}
            if($r>0&&$s>0&&$s<$r)return '<span class="ac-badge ac-badge--sale">-'.(int)round(100-$s/$r*100).'%</span>';
            return '<span class="ac-badge ac-badge--sale">Oferta</span>';}
        if(has_term(['lancamento','novo'],'product_tag',$p->get_id()))return '<span class="ac-badge ac-badge--new">Novo</span>';
        return '';
    }
    public static function card(\WC_Product $p,array $o=[]): string {
        $id=$p->get_id();$link=esc_url($p->get_permalink());
        $img=$p->get_image_id()?wp_get_attachment_image($p->get_image_id(),'woocommerce_single',false,['loading'=>empty($o['eager'])?'lazy':'eager','decoding'=>'async','class'=>'ac-card__img','sizes'=>'(max-width:640px) 50vw, 300px']):'';
        $owner=$p->get_parent_id()&&$p->is_type('variation')?$p->get_parent_id():$id;   // categorias, selo e favorito são do produto
        $wish=shortcode_exists('archgti_wishlist_button')?do_shortcode('[archgti_wishlist_button product_id="'.$owner.'"]'):'';
        $cats=wp_get_post_terms($owner,'product_cat',['fields'=>'all']);$cats=is_wp_error($cats)?[]:$cats;
        $main=null;foreach($cats as $c)if(!in_array($c->slug,['promocoes','uncategorized','sem-categoria'],true)){$main=$c;break;}
        $sizes=self::sizes($p);$var=$p->is_type('variable');
        $note=(string)apply_filters('archgti_mundom/card_price_note','',$p);
        $h='<article class="ac-card" data-ac-card data-cats="'.esc_attr(implode(' ',wp_list_pluck($cats,'slug'))).'" data-price="'.esc_attr((string)(float)$p->get_price()).'" data-new="'.(has_term(['lancamento','novo'],'product_tag',$owner)?'1':'0').'">';
        $h.='<div class="ac-card__media"><a href="'.$link.'" tabindex="-1" aria-hidden="true">'.($img?:'<span class="ac-card__noimg"></span>').'</a>'.self::badge($p)
            
            .(!empty($o['quick'])?'<button type="button" class="ac-card__qv" data-ac-qv="'.$id.'" aria-label="Ver rápido: '.esc_attr($p->get_name()).'">'.self::icon('eye',18).'<span>Ver rápido</span></button>':'').'</div>';
        $h.='<div class="ac-card__body">'.($main?'<span class="ac-card__cat">'.esc_html($main->name).'</span>':'')
            .'<h3 class="ac-card__title"><a href="'.$link.'">'.esc_html($p->get_name()).'</a></h3>'
            .'<div class="ac-card__price">'.$p->get_price_html().'</div>'.($note!==''?'<div class="ac-card__note">'.wp_kses_post($note).'</div>':'');
        if($var&&$sizes){$h.='<div class="ac-sizes" role="radiogroup" aria-label="Tamanho">';
            foreach($sizes as $l=>$vid)$h.='<button type="button" role="radio" aria-checked="'.(count($sizes)===1?'true':'false').'" data-v="'.(int)$vid.'">'.esc_html($l).'</button>';$h.='</div>';}
        // Variação com todos os atributos definidos pode ir direto para a sacola; com atributo "qualquer", a escolha é na página.
        $exact=$p->is_type('variation')&&$p->is_purchasable()&&$p->is_in_stock()&&!in_array('',$p->get_attributes(),true);
        if(($var&&$sizes)||$exact||(!$var&&$p->is_purchasable()&&$p->is_type('simple')))
            $h.='<button type="button" class="ac-add" data-ac-add="'.($var?'':$id).'" data-need-size="'.($var&&count($sizes)>1?'1':'0').'"'.($var&&count($sizes)===1?' data-ac-add-default="'.(int)reset($sizes).'"':'').'>'.self::icon('bag',18).'<span>Adicionar</span></button>';
        else $h.='<a class="ac-add ac-add--ghost" href="'.$link.'">Ver opções</a>';
        if($wish!=='')$h.='<div class="ac-card__save">'.$wish.'</div>';
        return $h.'</div></article>';
    }

    /* ---------- peças globais: sacola, menu móvel, visualização rápida ---------- */
    public static function bag(): string {
        if(self::$bag||!function_exists('WC'))return '';self::$bag=true;
        $co=function_exists('wc_get_checkout_url')?wc_get_checkout_url():'';$cart=function_exists('wc_get_cart_url')?wc_get_cart_url():'';
        return '<aside id="ac-bag" class="ac-sheet ac-sheet--right" aria-label="Sacola" aria-modal="true" role="dialog" hidden data-api="'.esc_url(rest_url('wc/store/v1/')).'" data-nonce="'.esc_attr(wp_create_nonce('wc_store_api')).'">'
            .'<div class="ac-sheet__head"><h2>Sua sacola <span data-ac-count-text></span></h2><button type="button" class="ac-iconbtn" data-ac-sheet-close aria-label="Fechar sacola">'.self::icon('close').'</button></div>'
            .'<div class="ac-bag__list" data-ac-bag-list aria-live="polite"><p class="ac-empty">Carregando…</p></div>'
            .'<div class="ac-bag__foot" data-ac-bag-foot hidden><div class="ac-bag__row"><span>Subtotal</span><strong data-ac-bag-sub></strong></div><p class="ac-bag__hint">Frete e formas de pagamento são calculados na finalização.</p>'
            .'<a class="ac-btn ac-btn--accent ac-btn--block" href="'.esc_url($co).'">Finalizar compra</a><a class="ac-btn ac-btn--ghost ac-btn--block" href="'.esc_url($cart).'">Ver carrinho</a></div></aside>'
            .'<div class="ac-scrim" data-ac-sheet-close hidden></div><div class="ac-toast" role="status" aria-live="polite" hidden></div>';
    }
    private static function mmenu(string $loc): string {
        if(self::$mmenu)return '';self::$mmenu=true;
        $m=(string)wp_nav_menu(['theme_location'=>$loc,'container'=>false,'menu_class'=>'ac-mmenu__list','echo'=>false,'fallback_cb'=>false,'depth'=>2]);
        $acc=function_exists('wc_get_page_permalink')?wc_get_page_permalink('myaccount'):'';
        return '<aside id="ac-mmenu" class="ac-sheet ac-sheet--left" aria-label="Menu" aria-modal="true" role="dialog" hidden><div class="ac-sheet__head"><h2>Menu</h2><button type="button" class="ac-iconbtn" data-ac-sheet-close aria-label="Fechar menu">'.self::icon('close').'</button></div>'
            .'<nav class="ac-mmenu" aria-label="Categorias">'.$m.'</nav><div class="ac-mmenu__foot"><a class="ac-btn ac-btn--ghost ac-btn--block" href="'.esc_url($acc).'">'.self::icon('user',18).(is_user_logged_in()?'Minha conta':'Entrar ou criar conta').'</a></div></aside>';
    }
    public static function qv(): string {
        if(self::$qv)return '';self::$qv=true;
        return '<aside id="ac-qv" class="ac-sheet ac-sheet--right ac-sheet--wide" aria-label="Visualização rápida" aria-modal="true" role="dialog" hidden data-src="'.esc_url(rest_url('archcore/v1/quickview/')).'"><div class="ac-sheet__head"><h2>Visualização rápida</h2><button type="button" class="ac-iconbtn" data-ac-sheet-close aria-label="Fechar">'.self::icon('close').'</button></div><div class="ac-qv__body" data-ac-qv-body></div></aside>';
    }
    /** Conteúdo da visualização rápida (REST pública, só produto exibível). */
    public static function quick(\WC_Product $p): string {
        $ids=array_slice(array_merge([$p->get_image_id()],$p->get_gallery_image_ids()),0,4);$g='';
        foreach(array_filter($ids) as $i)$g.=self::img((int)$i,'woocommerce_single',['class'=>'ac-qv__img','alt'=>esc_attr($p->get_name())]);
        $card=self::card($p,['quick'=>false]);
        preg_match('/<div class="ac-card__body">(.*)<\/div><\/article>$/s',$card,$m);
        $desc=wp_trim_words(wp_strip_all_tags($p->get_short_description()?:$p->get_description()),40);
        return '<div class="ac-qv"><div class="ac-qv__gallery">'.$g.'</div><div class="ac-qv__info ac-card" data-ac-card>'.($m[1]??'').($desc?'<p class="ac-qv__desc">'.esc_html($desc).'</p>':'').'<a class="ac-link" href="'.esc_url($p->get_permalink()).'"><span>Ver todos os detalhes</span>'.self::icon('arrow',16).'</a></div></div>';
    }

    public static function register(Registry $r): void {
        $A=['ac-layout','ac-commerce'];$J=['ac-layout','ac-commerce','ac-commerce-js'];
        $media=['type'=>'media','default'=>0];$s=fn(int $max,string $d='')=>['type'=>'string','max'=>$max,'default'=>$d];
        $t=fn(int $max,string $d='')=>['type'=>'text','max'=>$max,'default'=>$d];$b=fn(bool $d)=>['type'=>'bool','default'=>$d];$u=['type'=>'url','default'=>''];

        $r->component('announce',['label'=>'Faixa do topo','category'=>'navigation',
            'props'=>['items'=>$t(400,"Enviamos para [todo o Brasil]\nAté [3x sem juros] no cartão\n[5% OFF] no Pix ou dinheiro\nTroca em até [15 dias]")],
            'render'=>static function($p){$h='';$ic=['truck','shield','pix','swap','store','chat'];foreach(self::lines($p['items'],6) as $i=>$l)$h.='<li>'.self::icon($ic[$i]??'check',16).'<span>'.self::mark($l).'</span></li>';
                return $h===''?'':'<div class="ac-announce"><ul class="ac-wrap">'.$h.str_replace('<li>','<li class="ac-dup" aria-hidden="true">',$h).'</ul></div>';},'assets'=>$A]);

        $r->component('site-header',['label'=>'Cabeçalho da loja','category'=>'navigation','owner'=>'woocommerce',
            'props'=>['logo'=>$media,'menu'=>$s(40,'primary'),'placeholder'=>$s(80,'Buscar tênis, camisetas, bermudas...'),'account'=>$b(true),'wishlist'=>$u,'sticky'=>$b(true)],
            'render'=>static function($p){
                $logo=$p['logo']?self::img((int)$p['logo'],'medium',['class'=>'ac-hdr__logoimg','alt'=>get_bloginfo('name'),'loading'=>'eager','fetchpriority'=>'high']):'<span class="ac-hdr__logotxt">'.esc_html(get_bloginfo('name')).'</span>';
                $n=function_exists('WC')&&WC()->cart?WC()->cart->get_cart_contents_count():0;
                $acc=function_exists('wc_get_page_permalink')?wc_get_page_permalink('myaccount'):'';
                $menu=(string)wp_nav_menu(['theme_location'=>sanitize_key($p['menu']),'container'=>false,'menu_class'=>'ac-nav__list','echo'=>false,'fallback_cb'=>false,'depth'=>2]);
                return '<div class="ac-hdr" data-sticky="'.($p['sticky']?'1':'0').'"><div class="ac-wrap ac-hdr__bar">'
                    .'<button type="button" class="ac-iconbtn ac-hdr__burger" data-ac-sheet="ac-mmenu" aria-controls="ac-mmenu" aria-label="Abrir menu">'.self::icon('menu',22).'</button>'
                    .'<a class="ac-hdr__logo" href="'.esc_url(home_url('/')).'" aria-label="'.esc_attr(get_bloginfo('name')).' – início">'.$logo.'</a>'
                    .self::searchForm($p['placeholder'])
                    .'<div class="ac-hdr__actions">'
                    .($p['account']?'<a class="ac-hdr__act ac-hdr__acc" href="'.esc_url($acc).'" aria-label="'.(is_user_logged_in()?'Conta':'Entrar').'">'.self::icon('user',22).'<span>'.(is_user_logged_in()?'Conta':'Entrar').'</span></a>':'')
                    .($p['wishlist']!==''?'<a class="ac-hdr__act ac-hdr__fav" href="'.esc_url($p['wishlist']).'" aria-label="Favoritos">'.self::icon('heart',22).'</a>':'')
                    .'<button type="button" class="ac-hdr__act ac-hdr__bag" data-ac-sheet="ac-bag" aria-controls="ac-bag">'.self::icon('bag',22).'<span class="ac-hdr__baglbl">Sacola</span><span class="ac-count" data-ac-count'.($n?'':' hidden').'>'.(int)$n.'</span><span class="screen-reader-text"> itens</span></button>'
                    .'</div></div>'.($menu?'<nav class="ac-nav" aria-label="Principal"><div class="ac-wrap">'.$menu.'</div></nav>':'').'</div>'
                    .self::mmenu(sanitize_key($p['menu'])).self::bag().self::qv();
            },'assets'=>$J]);

        $r->component('hero',['label'=>'Destaque principal (hero)','category'=>'commerce',
            'props'=>['eyebrow'=>$s(60,'Nova coleção'),'title'=>$s(120,'Vista-se como quem domina o jogo.'),'highlight'=>$s(60,'domina o jogo.'),
                'text'=>$t(300,'Tênis, camisetas, calças e bermudas masculinas com estilo. Compre online e receba em casa, ou visite nossas lojas em Registro e Pariquera-Açu.'),
                'cta'=>$s(40,'Ver novidades'),'href'=>$u,'cta2'=>$s(40,'Ofertas da semana'),'href2'=>$u,
                'art'=>$media,'art_alt'=>$s(160,'Astronauta Mundo Masculino formando o M com as mãos'),'bg'=>$media,
                'coupon'=>$s(40,''),'coupon_note'=>$s(80,'10% OFF na primeira compra'),'trust'=>$t(200,"Enviamos para todo o Brasil\nTroca em até 15 dias\nDuas lojas no Vale do Ribeira")],
            'render'=>static function($p){
                $title=esc_html($p['title']);if($p['highlight']!==''&&($pos=mb_strpos($p['title'],$p['highlight']))!==false)
                    $title=esc_html(mb_substr($p['title'],0,$pos)).'<em>'.esc_html($p['highlight']).'</em>'.esc_html(mb_substr($p['title'],$pos+mb_strlen($p['highlight'])));
                $tr='';foreach(self::lines($p['trust'],3) as $l)$tr.='<li>'.self::icon('check',16).esc_html($l).'</li>';
                return '<section class="ac-hero">'.($p['bg']?self::img((int)$p['bg'],'full',['class'=>'ac-hero__bg','alt'=>'','loading'=>'eager']):'')
                    .'<div class="ac-wrap ac-hero__in"><div class="ac-hero__copy">'
                    .($p['eyebrow']!==''?'<p class="ac-eyebrow">'.esc_html($p['eyebrow']).'</p>':'').'<h1 class="ac-hero__title">'.$title.'</h1>'
                    .($p['text']!==''?'<p class="ac-hero__text">'.esc_html($p['text']).'</p>':'')
                    .'<div class="ac-hero__ctas">'.($p['cta']!==''?'<a class="ac-btn ac-btn--accent ac-btn--lg" href="'.esc_url(self::url($p['href'],self::shop())).'">'.esc_html($p['cta']).self::icon('arrow',18).'</a>':'')
                    .($p['cta2']!==''&&$p['href2']!==''?'<a class="ac-btn ac-btn--ghost ac-btn--lg" href="'.esc_url($p['href2']).'">'.esc_html($p['cta2']).'</a>':'').'</div>'
                    .self::couponChip($p['coupon'],$p['coupon_note'])
                    .($tr?'<ul class="ac-hero__trust">'.$tr.'</ul>':'').'</div>'
                    .($p['art']?'<div class="ac-hero__art">'.self::img((int)$p['art'],'full',['alt'=>$p['art_alt'],'loading'=>'eager','fetchpriority'=>'high','data-no-lazy'=>'1','sizes'=>'(max-width:900px) 100vw, 55vw']).'</div>':'')
                    .'</div></section>';
            },'assets'=>$A]);

        $r->component('section-head',['label'=>'Título de seção','category'=>'content',
            'props'=>['title'=>$s(120,'Mais vendidos'),'text'=>$s(200,''),'link'=>$s(40,''),'href'=>$u,'level'=>['type'=>'int','min'=>1,'max_v'=>3,'default'=>2]],
            'render'=>static fn($p)=>$p['title']===''?'':'<div class="ac-shead"><div><h'.(int)$p['level'].' class="ac-shead__t">'.esc_html($p['title']).'</h'.(int)$p['level'].'>'.($p['text']!==''?'<p>'.esc_html($p['text']).'</p>':'').'</div>'
                .($p['link']!==''&&$p['href']!==''?'<a class="ac-link" href="'.esc_url($p['href']).'">'.'<span>'.esc_html($p['link']).'</span>'.self::icon('arrow',16).'</a>':'').'</div>','assets'=>$A]);

        $r->component('category-tiles',['label'=>'Categorias com foto','category'=>'commerce','owner'=>'woocommerce',
            'props'=>['slugs'=>$s(300,''),'limit'=>['type'=>'int','min'=>1,'max_v'=>12,'default'=>6],'hot'=>$s(60,'promocoes')],
            'render'=>static function($p){if(!taxonomy_exists('product_cat'))return '';
                $want=array_filter(array_map('sanitize_title',explode(',',$p['slugs'])));
                $terms=$want?get_terms(['taxonomy'=>'product_cat','slug'=>$want,'hide_empty'=>false,'orderby'=>'slug__in']):get_terms(['taxonomy'=>'product_cat','parent'=>0,'hide_empty'=>true,'number'=>(int)$p['limit']]);
                if(is_wp_error($terms)||!$terms)return '';$h='';
                foreach(array_slice($terms,0,(int)$p['limit']) as $t){if(in_array($t->slug,['uncategorized','sem-categoria'],true))continue;
                    $img=(int)get_term_meta($t->term_id,'thumbnail_id',true)?:self::catFallbackImage($t->term_id);$sub=wp_trim_words(wp_strip_all_tags((string)$t->description),6,'');
                    $h.='<li><a class="ac-tile'.($t->slug===$p['hot']?' is-hot':'').'" href="'.esc_url(get_term_link($t)).'">'.self::img($img,'woocommerce_single',['class'=>'ac-tile__img','alt'=>'','sizes'=>'(max-width:640px) 33vw, 200px'])
                        .'<span class="ac-tile__txt"><strong>'.esc_html($t->name).'</strong>'.($sub?'<small>'.esc_html($sub).'</small>':'').'</span></a></li>';}
                return '<ul class="ac-tiles" style="--n:'.min(6,count($terms)).'">'.$h.'</ul>';},'assets'=>$A]);

        $r->component('product-showcase',['label'=>'Vitrine com filtros','category'=>'commerce','owner'=>'woocommerce',
            'props'=>['title'=>$s(120,'Escolha o seu'),'text'=>$s(200,'Só peças com estoque. Escolha o tamanho e pronto.'),'source'=>['type'=>'enum','options'=>['recent','featured','sale','popular','category','curated'],'option_labels'=>['recent'=>'Mais novos','featured'=>'Em destaque','sale'=>'Em promoção','popular'=>'Mais vendidos','category'=>'Por categoria','curated'=>'Escolhidos pela loja'],'default'=>'recent'],
                'term'=>$s(80,''),'limit'=>['type'=>'int','min'=>1,'max_v'=>24,'default'=>12],'chips'=>$b(true),'chip_cats'=>$s(300,'promocoes,tenis,camisetas,calcas,bermudas,acessorios'),
                'max_price'=>['type'=>'int','min'=>0,'max_v'=>100000,'default'=>50],'new_chip'=>$b(true),'cols'=>['type'=>'int','min'=>2,'max_v'=>5,'default'=>4],'link'=>$s(40,'Ver tudo'),'href'=>$u],
            'render'=>static function($p){$list=Commerce::query($p);if(!$list)return '';
                $chips='';if($p['chips']){$chips='<div class="ac-chips" role="toolbar" aria-label="Filtrar vitrine"><button type="button" class="is-on" aria-pressed="true" data-f="*">Todos <span>'.count($list).'</span></button>';
                    foreach(array_filter(array_map('sanitize_title',explode(',',$p['chip_cats']))) as $slug){$t=get_term_by('slug',$slug,'product_cat');if(!$t)continue;
                        $n=count(array_filter($list,fn($x)=>has_term($t->term_id,'product_cat',$x->get_id())));if(!$n)continue;
                        $chips.='<button type="button" aria-pressed="false" data-f="cat:'.esc_attr($slug).'">'.esc_html($t->name).' <span>'.$n.'</span></button>';}
                    if($p['max_price'])$chips.='<button type="button" aria-pressed="false" data-f="max:'.(int)$p['max_price'].'">Até '.esc_html(self::money($p['max_price'])).'</button>';
                    if($p['new_chip'])$chips.='<button type="button" aria-pressed="false" data-f="new">Lançamentos</button>';
                    $chips.='</div>';}
                $h='<section class="ac-showcase" data-ac-showcase><div class="ac-shead"><div><h2 class="ac-shead__t">'.esc_html($p['title']).'</h2>'.($p['text']!==''?'<p>'.esc_html($p['text']).'</p>':'').'</div>'
                    .($p['link']!==''?'<a class="ac-link" href="'.esc_url(self::url($p['href'],self::shop())).'">'.'<span>'.esc_html($p['link']).'</span>'.self::icon('arrow',16).'</a>':'').'</div>'.$chips
                    .'<div class="ac-products" data-cols="'.(int)$p['cols'].'">';
                foreach($list as $i=>$pr)$h.=self::card($pr,['quick'=>true,'eager'=>$i<2]);
                return $h.'</div><p class="ac-empty" data-ac-none hidden>Nenhuma peça com esse filtro agora. Veja todas.</p></section>'.self::qv();},'assets'=>$J]);

        $r->component('look',['label'=>'Compre o look','category'=>'commerce','owner'=>'woocommerce',
            'props'=>['kicker'=>$s(30,'Look 01'),'title'=>$s(120,'Fim de semana'),'ids'=>$s(120,''),'collection'=>$s(60,''),'media'=>$media,'dark'=>$b(false)],
            'render'=>static function($p){$items=[];$required=[];
                if($p['collection']!==''){   // look salvo na Vitrine: peças, obrigatórias, substitutas, capa e período
                    $c=Collections::find(sanitize_title($p['collection']));if(!$c)return '';
                    foreach(array_slice(Commerce::look($c),0,6) as $row){$items[]=$row['product'];if($row['required']&&!empty($c['optional']))$required[$row['product']->get_id()]=true;}
                    if(!$p['media'])$p['media']=(int)($c['cover']??0);
                    if($p['title']==='Fim de semana')$p['title']=(string)$c['title'];   // título padrão do componente: usa o da Vitrine
                }else foreach(array_slice(array_values(array_filter(array_map('absint',explode(',',$p['ids'])))),0,4) as $id){$pr=Commerce::product($id);if($pr)$items[]=$pr;}
                if(!$items)return '';$rows='';$pics='';
                foreach($items as $i=>$pr){$sz=self::sizes($pr);$opt='';
                    if($pr->is_type('variable')){if(!$sz)continue;foreach($sz as $l=>$vid)$opt.='<option value="'.(int)$vid.'">'.esc_html($l).'</option>';}
                    $vid=$pr->is_type('variable')?'':$pr->get_id();
                    $rows.='<li class="ac-look__row" data-price="'.esc_attr((string)(float)$pr->get_price()).'"><label class="ac-switch"><input type="checkbox" checked data-ac-look-item'.(isset($required[$pr->get_id()])?' disabled':'').'><span aria-hidden="true"></span><span class="screen-reader-text">'.(isset($required[$pr->get_id()])?'Peça obrigatória: ':'Incluir ').esc_html($pr->get_name()).'</span></label>'
                        .'<div class="ac-look__name"><a href="'.esc_url($pr->get_permalink()).'">'.esc_html($pr->get_name()).'</a><span>'.$pr->get_price_html().'</span></div>'
                        .($opt?'<select aria-label="Tamanho de '.esc_attr($pr->get_name()).'" data-ac-look-size>'.$opt.'</select>':'<input type="hidden" data-ac-look-size value="'.(int)$vid.'"><span class="ac-look__one">Único</span>').'</li>';
                    if($i<3&&$pr->get_image_id())$pics.=self::img((int)$pr->get_image_id(),'woocommerce_single',['class'=>'ac-look__pic ac-look__pic--'.($i+1),'alt'=>'']);}
                $art=$p['media']?self::img((int)$p['media'],'large',['class'=>'ac-look__photo','alt'=>'']):'<div class="ac-look__collage">'.$pics.'</div>';
                return '<article class="ac-look'.($p['dark']?' is-dark':'').'" data-ac-look><div class="ac-look__art">'.$art.'</div><div class="ac-look__panel"><p class="ac-eyebrow">'.esc_html($p['kicker']).'</p><h3 class="ac-look__t">'.esc_html($p['title']).'</h3><ul class="ac-look__list">'.$rows.'</ul>'
                    .'<div class="ac-look__foot"><span>Soma das peças</span><strong data-ac-look-total></strong></div><button type="button" class="ac-btn ac-btn--primary ac-btn--block" data-ac-look-add>'.self::icon('bag',18).'<span>Adicionar look</span></button></div></article>';
            },'assets'=>$J]);

        $r->component('benefit',['label'=>'Vantagem','category'=>'content',
            'props'=>['icon'=>['type'=>'enum','options'=>['truck','pix','swap','chat','shield','store'],'default'=>'truck'],'title'=>$s(60,'Entrega nacional'),'text'=>$s(160,'')],
            'render'=>static fn($p)=>'<div class="ac-benefit"><span class="ac-benefit__i">'.self::icon($p['icon'],22).'</span><div><strong>'.esc_html($p['title']).'</strong>'.($p['text']!==''?'<p>'.esc_html($p['text']).'</p>':'').'</div></div>','assets'=>$A]);

        // Campanhas do site (dono: archgti-conversion-engine). Elegibilidade, cupom e regras vêm de lá; aqui só a apresentação rotativa.
        $r->component('campaigns',['label'=>'Campanhas e cupons (rotativo)','category'=>'commerce','owner'=>'archgti-conversion-engine',
            'props'=>['placement'=>['type'=>'enum','options'=>['home','category','product','cart','shortcode'],'default'=>'home'],'interval'=>['type'=>'int','min'=>3,'max_v'=>20,'default'=>6],'title'=>$s(60,'Ofertas do momento')],
            'render'=>static function($p){
                if(!function_exists('agce_eligible'))return '';
                do_action('litespeed_tag_add','agce'); // o conversion-engine purga esta etiqueta quando campanha ou cupom mudam
                $list=array_slice(agce_eligible($p['placement']),0,6);if(!$list)return '';
                return self::promo($list,(string)$p['title'],(int)$p['interval']);
            },'assets'=>['ac-layout','ac-commerce','ac-commerce-js']]);

        $r->component('store-card',['label'=>'Loja física','category'=>'commerce','owner'=>'archgti-conversion-engine',
            'props'=>['location'=>$s(40,'registro'),'media'=>$media,'kicker'=>$s(40,''),'maps'=>$u,'route'=>$s(30,'Como chegar')],
            'render'=>static function($p){if(!function_exists('agce_business_location'))return '';$l=agce_business_location(sanitize_key($p['location']));if(!$l)return '';
                $addr=trim(implode(', ',array_filter([$l['street']??'',$l['district']??'',trim(($l['city']??'').(!empty($l['state'])?' - '.$l['state']:''))])));
                $wa=preg_replace('/\D/','',(string)(($l['whatsapp']??'')?:($l['phone']??'')));
                $maps=$p['maps']!==''?$p['maps']:'https://www.google.com/maps/search/?api=1&query='.rawurlencode('Mundo Masculino 12 '.$addr);
                $st=function_exists('agce_business_status_html')?agce_business_status_html(sanitize_key($p['location'])):'';
                return '<article class="ac-store">'.self::img((int)$p['media'],'large',['class'=>'ac-store__img','alt'=>'Loja '.$l['name']])
                    .'<div class="ac-store__in"><p class="ac-eyebrow">'.esc_html($p['kicker']!==''?$p['kicker']:($l['city'].' · '.$l['state'])).'</p><h3>Loja '.esc_html($l['name']).'</h3>'
                    .'<p class="ac-store__l">'.self::icon('pin',16).esc_html($addr).'</p>'.(!empty($l['phone'])?'<p class="ac-store__l">'.self::icon('phone',16).esc_html($l['phone']).'</p>':'')
                    .($st?'<div class="ac-store__st">'.$st.'</div>':'')
                    .'<div class="ac-store__btns"><a class="ac-btn ac-btn--light" href="'.esc_url($maps).'" target="_blank" rel="noopener">'.esc_html($p['route']).'</a>'
                    .($wa?'<a class="ac-btn ac-btn--glass" href="'.esc_url('https://wa.me/55'.$wa).'" target="_blank" rel="noopener">WhatsApp</a>':'').'</div></div></article>';
            },'assets'=>$A]);

        $r->component('promo-signup',['label'=>'Inscrição com cupom','category'=>'commerce','owner'=>'archgti-marketing-engine',
            'props'=>['title'=>$s(80,'Primeira compra? Ganhe 10% OFF.'),'text'=>$s(200,'Deixe seu e-mail e receba o cupom e as novidades antes de todo mundo.'),'media'=>$media],
            'render'=>static function($p){$f=Commerce::sc('agme_inscricao');if($f==='')return '';
                return '<section class="ac-signup">'.self::img((int)$p['media'],'large',['class'=>'ac-signup__bg','alt'=>'']).'<div class="ac-signup__in"><h2>'.esc_html($p['title']).'</h2>'.($p['text']!==''?'<p>'.esc_html($p['text']).'</p>':'').$f.'</div></section>';},'assets'=>$A]);

        $r->component('social-grid',['label'=>'Galeria do Instagram','category'=>'content',
            'props'=>['handle'=>$s(60,'@mundomasculino12oficial_'),'text'=>$s(120,'Novidades primeiro no Instagram.'),'href'=>$u,'tiktok'=>$u,'facebook'=>$u,
                'm1'=>$media,'m2'=>$media,'m3'=>$media,'m4'=>$media,'m5'=>$media,'m6'=>$media],
            'render'=>static function($p){$g='';foreach(['m1','m2','m3','m4','m5','m6'] as $k)if($p[$k])$g.='<li>'.self::img((int)$p[$k],'medium',['alt'=>'Foto do Instagram da Mundo Masculino 12']).'</li>';
                $so='';foreach(['href'=>'instagram','tiktok'=>'tiktok','facebook'=>'facebook'] as $k=>$ic)if($p[$k]!=='')$so.='<a class="ac-iconbtn" href="'.esc_url($p[$k]).'" target="_blank" rel="noopener" aria-label="'.esc_attr(ucfirst($ic)).'">'.self::icon($ic,18).'</a>';
                return '<section class="ac-social"><div class="ac-social__head"><div><strong>'.esc_html($p['handle']).'</strong><p>'.esc_html($p['text']).'</p></div><div class="ac-social__links">'.$so.'</div></div>'.($g?'<ul class="ac-social__grid">'.$g.'</ul>':'').'</section>';},'assets'=>$A]);

        $r->component('site-footer',['label'=>'Rodapé da loja','category'=>'navigation',
            'props'=>['logo'=>$media,'about'=>$t(300,'Roupas e acessórios masculinos. Lojas em Registro e Pariquera-Açu (SP) e entrega para todo o Brasil.'),
                't1'=>$s(40,'Ajuda'),'menu1'=>$s(40,'footer'),'t2'=>$s(40,'Redes sociais'),'instagram'=>$u,'tiktok'=>$u,'facebook'=>$u,'whatsapp'=>$s(40,'registro'),
                't3'=>$s(40,'Meios de pagamento'),'pay'=>$s(120,''),'pay_note'=>$s(160,'Pix e dinheiro com 5% de desconto.'),'copy'=>$s(160,'Mundo Masculino 12. Todos os direitos reservados.'),'places'=>$s(120,'Registro – SP · Pariquera-Açu – SP')],
            'render'=>static function($p){
                $m=(string)wp_nav_menu(['theme_location'=>sanitize_key($p['menu1']),'container'=>false,'menu_class'=>'ac-ft__list','echo'=>false,'fallback_cb'=>false,'depth'=>1]);
                $so='';foreach(['instagram'=>'Instagram','tiktok'=>'TikTok','facebook'=>'Facebook'] as $k=>$l)if($p[$k]!=='')$so.='<li><a href="'.esc_url($p[$k]).'" target="_blank" rel="noopener">'.$l.'</a></li>';
                if(function_exists('agce_business_location')&&($l=agce_business_location(sanitize_key($p['whatsapp'])))){$wa=preg_replace('/\D/','',(string)(($l['whatsapp']??'')?:($l['phone']??'')));if($wa)$so.='<li><a href="'.esc_url('https://wa.me/55'.$wa).'" target="_blank" rel="noopener">WhatsApp</a></li>';if(!empty($l['email']))$so.='<li><a href="mailto:'.esc_attr($l['email']).'">'.esc_html($l['email']).'</a></li>';}
                $pay='';foreach(array_slice(array_filter(array_map('absint',explode(',',$p['pay']))),0,10) as $id){$alt=(string)get_post_meta($id,'_wp_attachment_image_alt',true);$pay.='<li>'.self::img($id,'thumbnail',['alt'=>$alt]).'</li>';}
                $sig=function_exists('agce_provider_signature')?agce_provider_signature():'';
                return '<div class="ac-ft"><div class="ac-wrap"><div class="ac-ft__grid"><div class="ac-ft__brand">'.($p['logo']?self::img((int)$p['logo'],'medium',['class'=>'ac-ft__logo','alt'=>get_bloginfo('name')]):'').'<p>'.esc_html($p['about']).'</p></div>'
                    .($m?'<nav aria-label="'.esc_attr($p['t1']).'"><h2>'.esc_html($p['t1']).'</h2>'.$m.'</nav>':'')
                    .($so?'<div><h2>'.esc_html($p['t2']).'</h2><ul class="ac-ft__list">'.$so.'</ul></div>':'')
                    .($pay?'<div><h2>'.esc_html($p['t3']).'</h2><ul class="ac-ft__pay">'.$pay.'</ul>'.($p['pay_note']!==''?'<p class="ac-ft__note">'.esc_html($p['pay_note']).'</p>':'').'</div>':'')
                    .'</div><div class="ac-ft__base"><span>© '.esc_html(wp_date('Y')).' '.esc_html($p['copy']).'</span><span>'.esc_html($p['places']).'</span></div>'
                    .($sig?'<p class="ac-signature">'.$sig.'</p>':'').'</div></div>';},'assets'=>$A]);

        $r->component('whatsapp-float',['label'=>'WhatsApp flutuante','category'=>'commerce','owner'=>'archgti-conversion-engine',
            'props'=>['location'=>$s(40,'registro'),'text'=>$s(40,'Fale com a gente')],
            'render'=>static function($p){if(!function_exists('agce_business_location'))return '';$l=agce_business_location(sanitize_key($p['location']));$wa=$l?preg_replace('/\D/','',(string)(($l['whatsapp']??'')?:($l['phone']??''))):'';
                return $wa?'<a class="ac-wafloat" href="'.esc_url('https://wa.me/55'.$wa).'" target="_blank" rel="noopener">'.self::icon('whatsapp',22).'<span>'.esc_html($p['text']).'</span></a>':'';},'assets'=>$A]);

        $r->component('mobile-nav',['label'=>'Barra inferior (celular)','category'=>'navigation',
            'props'=>['whatsapp'=>$s(40,'registro')],
            'render'=>static function($p){$wa='';if(function_exists('agce_business_location')&&($l=agce_business_location(sanitize_key($p['whatsapp']))))$wa=preg_replace('/\D/','',(string)(($l['whatsapp']??'')?:($l['phone']??'')));
                $n=function_exists('WC')&&WC()->cart?WC()->cart->get_cart_contents_count():0;
                return '<nav class="ac-mnav" aria-label="Atalhos"><a href="'.esc_url(home_url('/')).'"'.(is_front_page()?' aria-current="page"':'').'>'.self::icon('home').'<span>Início</span></a>'
                    .'<button type="button" data-ac-sheet="ac-mmenu" aria-controls="ac-mmenu">'.self::icon('grid').'<span>Categorias</span></button>'
                    .'<button type="button" data-ac-search-focus>'.self::icon('search').'<span>Busca</span></button>'
                    .'<button type="button" data-ac-sheet="ac-bag" aria-controls="ac-bag">'.self::icon('bag').'<span>Sacola</span><span class="ac-count" data-ac-count'.($n?'':' hidden').'>'.(int)$n.'</span></button>'
                    .($wa?'<a class="is-wa" href="'.esc_url('https://wa.me/55'.$wa).'" target="_blank" rel="noopener">'.self::icon('whatsapp').'<span>WhatsApp</span></a>':'').'</nav>';},'assets'=>$J]);

        $r->component('page-hero',['label'=>'Topo de página','category'=>'content',
            'props'=>['eyebrow'=>$s(60,''),'title'=>$s(120,''),'text'=>$s(240,''),'crumbs'=>$b(true),'width'=>['type'=>'enum','options'=>['wrap','narrow'],'default'=>'wrap'],'brand'=>['type'=>'enum','options'=>['never','guest','always'],'default'=>'never'],'logo'=>$media],
            'render'=>static function($p){$t=$p['title']!==''?$p['title']:self::ctxTitle();
                $cr='';if($p['crumbs']&&function_exists('woocommerce_breadcrumb')){ob_start();woocommerce_breadcrumb(['delimiter'=>'<span aria-hidden="true">/</span>','wrap_before'=>'<nav class="ac-crumbs" aria-label="Você está em">','wrap_after'=>'</nav>']);$cr=(string)ob_get_clean();}
                $txt=$p['text'];if($txt===''&&(is_product_category()||is_product_tag()))$txt=wp_strip_all_tags(term_description());
                $lg=(int)$p['logo'];if($lg&&($p['brand']==='always'||($p['brand']==='guest'&&!is_user_logged_in())))
                    return '<section class="ac-phero ac-phero--brand"><div class="ac-wrap"><a href="'.esc_url(home_url('/')).'" class="ac-phero__logo">'.wp_get_attachment_image($lg,'medium',false,['alt'=>get_bloginfo('name'),'loading'=>'eager']).'</a><h1 class="screen-reader-text">'.esc_html($t).'</h1></div></section>';
                return '<section class="ac-phero" data-width="'.esc_attr($p['width']).'"><div class="ac-wrap">'.$cr.($p['eyebrow']!==''?'<p class="ac-eyebrow">'.esc_html($p['eyebrow']).'</p>':'').'<h1>'.esc_html($t).'</h1>'.($txt!==''?'<p>'.esc_html(wp_trim_words($txt,40)).'</p>':'').'</div></section>';},'assets'=>$A]);
    }
    private static function searchForm(string $ph): string {
        return '<form class="ac-search" role="search" method="get" action="'.esc_url(home_url('/')).'" data-ac-search="'.esc_url(rest_url('wc/store/v1/products')).'">'
            .'<label class="screen-reader-text" for="ac-s">Buscar produtos</label>'.self::icon('search',18)
            .'<input id="ac-s" type="search" name="s" autocomplete="off" placeholder="'.esc_attr($ph).'" aria-controls="ac-s-out" aria-autocomplete="list"><input type="hidden" name="post_type" value="product">'
            .'<button type="submit" class="screen-reader-text">Buscar</button><div id="ac-s-out" class="ac-search__out" hidden></div></form>';
    }
    private static function couponChip(string $code,string $note): string {
        if($code===''||!class_exists('WC_Coupon'))return '';$c=new \WC_Coupon($code);if(!$c->get_id())return '';
        $exp=$c->get_date_expires();if($exp&&$exp->getTimestamp()<time())return '';
        return '<div class="ac-coupon"><span>'.esc_html($note).'</span><button type="button" data-ac-copy="'.esc_attr($c->get_code()).'">use o cupom <strong>'.esc_html(strtoupper($c->get_code())).'</strong><em>copiar</em></button></div>';
    }
    public static function ctxTitle(): string {
        if(is_search())return 'Resultados para “'.get_search_query().'”';
        if(function_exists('is_shop')&&(is_shop()||is_product_taxonomy()))return function_exists('woocommerce_page_title')?(string)woocommerce_page_title(false):'Loja';
        if(is_404())return 'Página não encontrada';
        if(function_exists('is_account_page')&&is_account_page()){if(!is_user_logged_in())return 'Entrar ou criar conta';$u=wp_get_current_user();return 'Olá, '.($u->first_name!==''?$u->first_name:$u->display_name);}
        if(is_archive())return wp_strip_all_tags(get_the_archive_title());
        return (string)get_the_title(get_queried_object_id());
    }

    /** 1.2.0-alpha.15: categoria sem foto cadastrada usa a foto do produto mais vendido e disponível dela (nunca esgotado). */
    public static function catFallbackImage(int $term): int {
        $k='ac_catimg_'.$term;$c=get_transient($k);if($c!==false)return (int)$c;
        $ids=get_posts(['post_type'=>'product','post_status'=>'publish','fields'=>'ids','posts_per_page'=>1,'no_found_rows'=>true,
            'tax_query'=>[['taxonomy'=>'product_cat','field'=>'term_id','terms'=>$term],['taxonomy'=>'product_visibility','field'=>'name','terms'=>['exclude-from-catalog','outofstock'],'operator'=>'NOT IN']],
            'meta_query'=>[['key'=>'_thumbnail_id','compare'=>'EXISTS']],'meta_key'=>'total_sales','orderby'=>'meta_value_num','order'=>'DESC']);
        $img=$ids?(int)get_post_thumbnail_id($ids[0]):0;set_transient($k,$img,6*HOUR_IN_SECONDS);return $img;
    }
    /** Carrossel de campanhas/cupons (1.2.0-alpha.16: extraído do componente "campaigns" para reuso na página do produto). Só apresentação. */
    public static function promo(array $list,string $title='Ofertas do momento',int $interval=6,$product=null): string {
                $types=defined('AGCE_TYPES')?AGCE_TYPES:[];$h='';
                foreach($list as $i=>$c){
                    $url=$c['cta_url']?:(function_exists('agce_default_target')?agce_default_target($c):'');$label=$c['cta_label']?:($c['coupon']?'Usar na sacola':'Ver oferta');
                    if(!$url&&$c['coupon'])$url=function_exists('wc_get_page_permalink')?wc_get_page_permalink('shop'):home_url('/');
                    if($c['whatsapp']){$url='https://wa.me/'.preg_replace('/\D/','',$c['whatsapp']).'?text='.rawurlencode($product instanceof \WC_Product?'Olá! Tenho interesse no produto '.$product->get_name().': '.$product->get_permalink():'Olá! Vim pelo site: '.$c['title']);$label=$c['cta_label']?:'Falar no WhatsApp';}
                    $kind=$c['coupon']?'Cupom':(('geral'!==$c['type'])?($types[$c['type']]??'Oferta'):'Oferta');
                    $rules=$c['coupon']&&function_exists('agce_coupon_rules')?agce_coupon_rules($c['coupon']):'';
                    $text=wp_trim_words(wp_strip_all_tags((string)$c['text']),26,'…');
                    $h.='<article class="ac-promo__slide" data-ac-slide'.($i?' hidden':'').' aria-roledescription="slide" aria-label="'.esc_attr(($i+1).' de '.count($list)).'" data-agce-id="'.(int)$c['id'].'">'
                        .'<div class="ac-promo__body"><p class="ac-eyebrow">'.self::icon($c['coupon']?'tag':'bolt',14).esc_html($kind).'</p><h3 class="ac-promo__title">'.esc_html(ucfirst(mb_strtolower($c['title']))).'</h3>'
                        .($text!==''?'<p class="ac-promo__text">'.esc_html($text).'</p>':'')
                        .($c['end']?'<p class="ac-promo__end">Válida até '.esc_html(wp_date('d/m/Y',$c['end'])).'</p>':'').'</div>'
                        .'<div class="ac-promo__act">'.($c['coupon']?'<div class="ac-promo__code"><code>'.esc_html(strtoupper($c['coupon'])).'</code><button type="button" class="ac-btn ac-btn--ghost ac-btn--sm" data-ac-copy="'.esc_attr(strtoupper($c['coupon'])).'">Copiar</button></div>':'')
                        .($url?'<a class="ac-btn ac-btn--accent" href="'.esc_url($url).'"'.($c['whatsapp']?' target="_blank" rel="noopener nofollow"':'').'>'.esc_html($label).self::icon('arrow',16).'</a>':'')
                        .($rules!==''?'<p class="ac-promo__rules">'.esc_html($rules).'</p>':'').'</div></article>';
                }
                $n=count($list);$dots='';if($n>1)for($i=0;$i<$n;$i++)$dots.='<button type="button" class="ac-promo__dot" data-ac-dot="'.$i.'" aria-label="Oferta '.($i+1).'"'.($i?'':' aria-current="true"').'></button>';
                return '<section class="ac-promo" data-ac-rotator data-interval="'.max(3,$interval).'" aria-roledescription="carrossel" aria-label="'.esc_attr($title).'">'.$h.($dots?'<div class="ac-promo__dots">'.$dots.'</div>':'').'</section>';
    }
}
