<?php
namespace ArchGTi\MundoM\Core\Layout;
defined('ABSPATH') || exit;
/** Modelos iniciais por família de tela. São documentos ArchCore comuns: editáveis, duplicáveis, exportáveis. */
final class Presets {
    private static int $i=0;
    private static function n(string $t,array $p=[],array $c=[],array $x=[]): array {return ['id'=>'p'.(++self::$i),'type'=>$t,'props'=>$p,'children'=>$c]+$x;}
    private static function wrap(array $kids,string $kind='page',array $p=[]): array {return ['schema'=>1,'kind'=>$kind,'root'=>self::n('container',$p+['tag'=>'div','gap'=>'32','pad'=>'0'],$kids)];}
    private static function shell(array $kids,string $title=''): array {
        return self::wrap([self::n('container',['tag'=>'section','gap'=>'24','pad'=>'24','label'=>$title],array_merge($title?[self::n('heading',['text'=>$title,'level'=>1])]:[],$kids))]);
    }
    /** Kit de mídia/IDs do lojista (option archcore_media_kit): só define valores iniciais; tudo segue editável no Studio. */
    private static function m(string $k): int {$kit=get_option('archcore_media_kit');return is_array($kit)?absint($kit[$k]??0):0;}
    private static function ms(string $k): string {$kit=get_option('archcore_media_kit');return is_array($kit)?preg_replace('/[^0-9,]/','',(string)($kit[$k]??'')):'';}
    private static function sec(array $kids,string $label='',string $width='wrap',string $gap='24'): array {return self::n('container',['tag'=>'section','gap'=>$gap,'pad'=>'0','width'=>$width,'label'=>$label],$kids);}
    private static function page(array $kids,array $hero=[]): array {
        return self::wrap(array_merge([self::n('page-hero',$hero)],[self::n('container',['tag'=>'div','gap'=>'32','pad'=>'0','width'=>'wrap'],$kids)]));
    }
    public static function all(): array {
        self::$i=0;
        $shop=function_exists('wc_get_page_permalink')?wc_get_page_permalink('shop'):home_url('/');
        $cat=fn($s)=>($t=get_term_by('slug',$s,'product_cat'))&&!is_wp_error(get_term_link($t))?get_term_link($t):$shop;
        $header=self::wrap([self::n('announce'),self::n('site-header',['logo'=>self::m('logo'),'wishlist'=>home_url('/favoritos/')])],'header',['gap'=>'0']);
        $footer=self::wrap([self::n('site-footer',['logo'=>self::m('logo'),'pay'=>self::ms('pay'),'instagram'=>'https://www.instagram.com/mundomasculino12']),self::n('whatsapp-float'),self::n('mobile-nav')],'footer',['gap'=>'0']);
        $grid=fn(array $kids,int $c,int $m=1,int $t=0,string $gap='16')=>self::n('grid',['cols'=>$c,'gap'=>$gap],$kids,['responsive'=>['mobile'=>['cols'=>$m]]+($t?['tablet'=>['cols'=>$t]]:[])]);
        $listing=fn(array $hero=[])=>self::page([self::n('category-tiles',['limit'=>6]),self::n('main-content')],$hero);
        $home=self::wrap([
            self::n('hero',['art'=>self::m('hero'),'bg'=>self::m('space'),'href'=>$shop,'href2'=>$cat('promocoes'),'coupon'=>(string)(get_option('archcore_media_kit')['coupon']??'')]),
            self::sec([self::n('section-head',['title'=>'Compre por categoria','text'=>'Encontre rápido o que você procura.']),self::n('category-tiles',['slugs'=>'promocoes,tenis,camisetas,calcas,bermudas,acessorios'])],'Categorias'),
            self::sec([self::n('product-showcase',['title'=>'Mais vendidos','text'=>'Só peças com estoque disponível. Escolha o tamanho e adicione.','source'=>'popular','limit'=>12,'href'=>$shop])],'Mais vendidos'),
            self::sec([self::n('section-head',['title'=>'Compre o look','text'=>'Combinações prontas. Ligue ou desligue as peças e escolha o tamanho.']),
                $grid([self::n('look',['kicker'=>'Look 01','title'=>'Fim de semana','ids'=>self::ms('look1')]),self::n('look',['kicker'=>'Look 02','title'=>'Básico que funciona','ids'=>self::ms('look2'),'dark'=>true])],2,1,1,'24')],'Compre o look'),
            self::sec([$grid([
                self::n('benefit',['icon'=>'truck','title'=>'Entrega nacional','text'=>'Enviamos para todo o Brasil, com código de rastreio.']),
                self::n('benefit',['icon'=>'pix','title'=>'5% OFF no Pix','text'=>'Pix ou dinheiro com desconto. No cartão, até 3x sem juros.']),
                self::n('benefit',['icon'=>'swap','title'=>'Troca fácil','text'=>'Em até 15 dias, com a etiqueta fixada na peça.']),
                self::n('benefit',['icon'=>'chat','title'=>'Atendimento no WhatsApp','text'=>'Ficou na dúvida do tamanho? Fale com a gente.'])],4,2,2,'16')],'Vantagens'),
            self::sec([self::n('section-head',['title'=>'Visite nossas lojas','text'=>'Venha provar pessoalmente. A gente te recebe com um café.']),
                $grid([self::n('store-card',['location'=>'registro','media'=>self::m('loja-registro')]),self::n('store-card',['location'=>'pariquera','media'=>self::m('loja-pariquera')])],2,1,0,'24')],'Nossas lojas'),
            self::sec([$grid([self::n('promo-signup',['media'=>self::m('cem-d')]),self::n('social-grid',['href'=>'https://www.instagram.com/mundomasculino12','m1'=>self::m('ig-1'),'m2'=>self::m('ig-2'),'m3'=>self::m('ig-3'),'m4'=>self::m('ig-4'),'m5'=>self::m('ig-5'),'m6'=>self::m('ig-6')])],2,1,1,'24')],'Novidades'),
        ],'page',['gap'=>'72']);
        return [
            'header'=>['title'=>'Cabeçalho','kind'=>'header','doc'=>$header,'ctx'=>'*'],
            'footer'=>['title'=>'Rodapé','kind'=>'footer','doc'=>$footer,'ctx'=>'*'],
            'home'=>['title'=>'Página inicial','kind'=>'page','ctx'=>'home','doc'=>$home],
            'shop'=>['title'=>'Catálogo','kind'=>'template','ctx'=>'shop','doc'=>$listing(['eyebrow'=>'Loja','text'=>'Tênis, camisetas, calças, bermudas e acessórios. Só o que tem em estoque.'])],
            'category'=>['title'=>'Categorias e marcas','kind'=>'template','ctx'=>'category','doc'=>$listing(['eyebrow'=>'Categoria'])],
            'search'=>['title'=>'Busca','kind'=>'template','ctx'=>'search','doc'=>self::page([self::n('main-content'),self::n('section-head',['title'=>'Talvez você goste']),self::n('product-showcase',['title'=>'Mais vendidos','text'=>'','source'=>'popular','limit'=>4,'chips'=>false])],['eyebrow'=>'Busca','crumbs'=>false])],
            'product'=>['title'=>'Produto','kind'=>'template','ctx'=>'product','doc'=>self::wrap([self::n('container',['gap'=>'48','width'=>'wrap'],[self::n('main-content'),self::n('product-showcase',['title'=>'Combine com','text'=>'Peças que saem junto com essa.','source'=>'popular','limit'=>4,'chips'=>false])])],'page',['gap'=>'24'])],
            'cart'=>['title'=>'Carrinho','kind'=>'template','ctx'=>'cart','doc'=>self::page([self::n('checkout',['part'=>'cart'])],['title'=>'Sua sacola','crumbs'=>false])],
            'checkout'=>['title'=>'Checkout','kind'=>'template','ctx'=>'checkout','doc'=>self::page([self::n('checkout',['part'=>'checkout'])],['title'=>'Finalizar compra','text'=>'Ambiente seguro. Revise seus dados, frete e pagamento.','crumbs'=>false])],
            'thankyou'=>['title'=>'Pedido recebido','kind'=>'template','ctx'=>'thankyou','doc'=>self::page([self::n('checkout',['part'=>'checkout']),self::n('whatsapp',['text'=>'Falar com a loja'])],['title'=>'Pedido recebido','crumbs'=>false])],
            'account'=>['title'=>'Minha conta e acesso','kind'=>'template','ctx'=>'account','doc'=>self::page([self::n('account',['mode'=>'full'])],['crumbs'=>false,'width'=>'narrow','brand'=>'guest','logo'=>self::m('logo')])],
            'tracking'=>['title'=>'Rastreio','kind'=>'template','ctx'=>'tracking','doc'=>self::page([self::n('checkout',['part'=>'tracking'])],['title'=>'Rastrear pedido','text'=>'Digite o código de rastreio que enviamos por e-mail para ver por onde seu pedido está.'])],
            'wishlist'=>['title'=>'Favoritos','kind'=>'template','ctx'=>'wishlist','doc'=>self::page([self::n('wishlist')],['title'=>'Seus favoritos','text'=>'As peças que você salvou para depois.'])],
            'reviews'=>['title'=>'Avaliações','kind'=>'template','ctx'=>'reviews','doc'=>self::page([self::n('reviews')],['title'=>'Avaliações'])],
            'preferences'=>['title'=>'Preferências e assinatura','kind'=>'template','ctx'=>'preferences','doc'=>self::page([self::n('consent'),self::n('newsletter')],['title'=>'Suas preferências'])],
            'stores'=>['title'=>'Lojas e contato','kind'=>'template','ctx'=>'stores','doc'=>self::page([$grid([self::n('store-card',['location'=>'registro','media'=>self::m('loja-registro')]),self::n('store-card',['location'=>'pariquera','media'=>self::m('loja-pariquera')])],2,1,0,'24'),self::n('main-content')],['title'=>'Nossas lojas e contato','text'=>'Duas lojas no Vale do Ribeira e atendimento pelo WhatsApp.'])],
            'page'=>['title'=>'Páginas institucionais','kind'=>'template','ctx'=>'page','doc'=>self::page([self::n('container',['width'=>'narrow'],[self::n('main-content')])],['width'=>'narrow'])],
            'privacy'=>['title'=>'Privacidade e termos','kind'=>'template','ctx'=>'privacy','doc'=>self::page([self::n('container',['width'=>'narrow','gap'=>'32'],[self::n('main-content'),self::n('consent')])],['eyebrow'=>'Transparência','width'=>'narrow'])],
            'notfound'=>['title'=>'Erro 404','kind'=>'template','ctx'=>'notfound','doc'=>self::wrap([self::n('container',['width'=>'wrap','gap'=>'48'],[self::n('main-content'),self::n('section-head',['title'=>'Compre por categoria']),self::n('category-tiles',['limit'=>6])])],'page',['gap'=>'24'])],
            'post'=>['title'=>'Blog e conteúdos','kind'=>'template','ctx'=>'post','doc'=>self::page([self::n('container',['width'=>'narrow'],[self::n('main-content')])],['width'=>'narrow'])],
        ];
    }
}
