<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

/** Fallbacks for untranslated product fields. Installed language packs take precedence. */
final class ProductLocalization {
    private const STRINGS = [
        'variation-swatches-woo'=>[
            'Swatches'=>'Amostras de cor e tamanho','Variation Swatches'=>'Amostras das variações',
            'Attribute Type'=>'Tipo de apresentação','Default'=>'Padrão','Label'=>'Texto','Color'=>'Cor','Image'=>'Imagem',
            'Save'=>'Salvar','Reset'=>'Restaurar padrão','Settings'=>'Configurações',
            'Swatches Global Settings'=>'Configurações gerais das amostras','Swatches Settings'=>'Configurações das amostras',
            'No visible attribute found.'=>'Nenhum atributo visível encontrado.',
            'Please save this product to enable custom settings for Variation Swatches.'=>'Salve o produto para personalizar as amostras das variações.',
            'Settings saved.'=>'Configurações salvas.','Swatches setting have been reset.'=>'As configurações das amostras foram restauradas.',
        ],
        'google-listings-and-ads'=>[
            'Channel visibility'=>'Visibilidade nos canais','Get your products on Google'=>'Exiba seus produtos no Google',
            'Sync your products to reach customers when they’re searching for products like yours across Google'=>'Sincronize os produtos para alcançar quem procura itens como os seus no Google.',
            "Sync your products to reach customers when they're searching for products like yours across Google"=>'Sincronize os produtos para alcançar quem procura itens como os seus no Google.',
            'Get started'=>'Começar','Dismiss'=>'Dispensar','Brand'=>'Marca','Condition'=>'Condição',
            'Gender'=>'Gênero','Age group'=>'Faixa etária','Color'=>'Cor','Size'=>'Tamanho','Material'=>'Material','Pattern'=>'Estampa',
            'New'=>'Novo','Used'=>'Usado','Refurbished'=>'Recondicionado','Adult'=>'Adulto','Kids'=>'Infantil',
            'Unisex'=>'Unissex','Male'=>'Masculino','Female'=>'Feminino','Yes'=>'Sim','No'=>'Não',
            'Condition or state of the item.'=>'Condição ou estado do item.',
        ],
        'woocommerce'=>[
            'Customs'=>'Informações aduaneiras','Commodity code'=>'Código da mercadoria (HS)',
            'Commodity code (HS code)'=>'Código da mercadoria (HS)','Country of origin'=>'País de origem',
            'Select a country'=>'Selecione um país','Customs description'=>'Descrição aduaneira',
            'Bulk actions'=>'Ações em lote','Upsells'=>'Produtos para venda adicional',
        ],
        'default'=>['Show or hide panel'=>'Mostrar ou ocultar seção'],
    ];
    public function boot():void {
        foreach(array_keys(self::STRINGS) as $domain) add_filter('gettext_'.$domain, [self::class,'translate'],20,3);
        add_action('admin_enqueue_scripts',[$this,'scripts'],999);
    }
    public function scripts():void {
        $screen=get_current_screen();
        if($screen?->post_type!=='product'||!Mode::enabled()||determine_locale()!=='pt_BR'||isset($_GET['archpanel_native'])||!wp_script_is('gla-wc-product','enqueued'))return;
        $data=wp_json_encode(self::STRINGS['google-listings-and-ads'],JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT);
        wp_add_inline_script('gla-wc-product',';(()=>{const i=window.wp?.i18n;if(!i)return;const d={};for(const [s,t] of Object.entries('.$data.'))if(i.__(s,"google-listings-and-ads")===s)d[s]=[t];i.setLocaleData(d,"google-listings-and-ads");})();','before');
    }
    public static function translate(string $translation,string $text,string $domain):string {
        if($translation!==$text || !is_admin() || !Mode::enabled() || determine_locale()!=='pt_BR')return $translation;
        $screen=function_exists('get_current_screen')?get_current_screen():null;
        $variationAjax=wp_doing_ajax()&&in_array($_REQUEST['action']??'',['woocommerce_load_variations','woocommerce_add_variation'],true);
        if(($screen?->post_type!=='product'&&!$variationAjax)||isset($_GET['archpanel_native']))return $translation;
        return self::STRINGS[$domain][$text]??$translation;
    }
}
