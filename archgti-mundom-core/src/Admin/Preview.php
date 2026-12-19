<?php
namespace ArchGTi\MundoM\Core\Admin;
use ArchGTi\MundoM\Core\Runtime;
defined('ABSPATH') || exit;
final class Preview {
    public function __construct(private Runtime $core) {}
    public function document(array $config,string $theme='dark',string $state='normal'): string {
        $theme=in_array($theme,['dark','light'],true)?$theme:'dark';
        $state=in_array($state,['normal','hover','focus','disabled','loading','error'],true)?$state:'normal';
        $base=plugins_url('assets/frontend/',ARCHGTI_MUNDOM_FILE);
        $version='?ver='.rawurlencode(ARCHGTI_MUNDOM_VERSION);
        $css=$this->core->compiler()->css($config);
        $styles='';
        foreach($this->core->ui()->definitions() as $definition)foreach($definition['preview_styles']??[] as $url)$styles.='<link rel="stylesheet" href="'.esc_url($url).'">';
        $guard='<script>document.addEventListener("click",function(e){if(e.target.closest("a[href]")){e.preventDefault();document.querySelector(".ag-preview-note").textContent="Prévia: links e ações comerciais não alteram carrinho, conta ou pedidos.";}},true);document.addEventListener("submit",function(e){e.preventDefault();},true);</script>';
        return '<!doctype html><html lang="pt-BR" data-ag-theme="'.$theme.'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="referrer" content="no-referrer"><style>'.$css.'</style><link rel="stylesheet" href="'.esc_url($base.'components.css'.$version).'">'.$styles.'<style>html{font-family:system-ui,sans-serif}body{margin:0;padding:24px;background:var(--ag-bg);color:var(--ag-text);font-family:system-ui,sans-serif}.ag-preview-note{font-size:12px;color:var(--ag-muted);margin-bottom:24px}</style></head><body class="ag-showcase ag-preview-state-'.$state.(($config['theme.engine']??'compatibility')==='native'?' ag-native-theme':'').'"><p class="ag-preview-note" role="status">Prévia de rascunho · nenhuma alteração foi aplicada aos visitantes. Ações comerciais são apenas demonstrativas.</p>'.$this->core->demo().$guard.'<script src="'.esc_url($base.'ui.js'.$version).'" defer></script></body></html>';
    }
}
