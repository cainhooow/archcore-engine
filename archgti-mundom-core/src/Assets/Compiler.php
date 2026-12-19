<?php
namespace ArchGTi\MundoM\Core\Assets;
use ArchGTi\MundoM\Core\Config\Registry;
defined('ABSPATH') || exit;
final class Compiler {
    public function __construct(private Registry $registry) {}
    public function css(array $config): string {
        $base=[];$themes=['dark'=>[],'light'=>[]];
        foreach($this->registry->fields() as $key=>$field) {
            if (empty($field['css']) || empty($field['public'])) continue;
            $value=$config[$key]??$field['default'];
            if(isset($field['serialize'])) $value=($field['serialize'])($value);
            else $value=is_bool($value)?($value?'1':'0'):(string)$value.($field['unit']??'');
            // The registration API is trusted PHP; serialized values still cannot
            // escape a CSS declaration or introduce an external resource.
            if(preg_match('/[{};<>]|url\s*\(|expression\s*\(|@import/i',$value)) throw new \RuntimeException('Serialização CSS recusada: '.$key);
            $declaration=$field['css'].':'.$value;
            if(isset($field['theme'])) $themes[$field['theme']][]=$declaration;
            else $base[]=$declaration;
        }
        $base[]='--ag-type-scale:'.((float)($config['font.size']??16)/16);
        $css=':root{'.implode(';',$base).'}';
        $css.=':root:not([data-ag-theme]),[data-ag-theme="dark"]{'.implode(';',$themes['dark']).'}';
        $css.='[data-ag-theme="light"]{'.implode(';',$themes['light']).'}';
        $css.=':root,[data-ag-theme]{--ag-surface:linear-gradient(var(--ag-surface-angle),var(--ag-surface-start),var(--ag-surface-end))}';
        if(($config['theme.engine']??'compatibility')==='compatibility')$css.=\ArchGTi\MundoM\Core\Theme\Compatibility::css($this->registry);
        return $css;
    }
    public function write(array $config): array|\WP_Error {
        try{$css=$this->css($config);}catch(\Throwable $e){return new \WP_Error('ag_css_compile','Não foi possível gerar o estilo validado.',['status'=>500]);}
        $uploads=wp_upload_dir();
        if($uploads['error']) return new \WP_Error('ag_uploads','O diretório de estilos não está disponível.',['status'=>500]);
        $hash=hash('sha256',$css);$dir=$uploads['basedir'].'/archgti-mundom-core';
        if(!wp_mkdir_p($dir)) return new \WP_Error('ag_css_directory','Não foi possível criar o diretório de estilos.',['status'=>500]);
        if(!wp_is_writable($dir)) return new \WP_Error('ag_css_permissions','O diretório de estilos não permite gravação. A versão publicada foi preservada.',['status'=>500]);
        $file=$dir.'/tokens-'.$hash.'.css';
        if(!is_file($file)) {
            $temporary=$file.'.'.wp_generate_password(10,false).'.tmp';
            if(file_put_contents($temporary,$css,LOCK_EX)!==strlen($css) || !rename($temporary,$file)) {
                if(is_file($temporary)) unlink($temporary);
                return new \WP_Error('ag_css_write','Falha na gravação atômica dos estilos. A versão publicada foi preservada.',['status'=>500]);
            }
            chmod($file,0644);
        }
        return ['hash'=>$hash,'url'=>$uploads['baseurl'].'/archgti-mundom-core/tokens-'.$hash.'.css','bytes'=>strlen($css),'inline'=>strlen($css)<=8192?$css:null];
    }
}
