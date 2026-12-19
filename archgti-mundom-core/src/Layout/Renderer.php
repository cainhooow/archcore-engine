<?php
namespace ArchGTi\MundoM\Core\Layout;
defined('ABSPATH') || exit;
/** Renderização no servidor: HTML semântico, sem editor, assets coletados por componente realmente usado. */
final class Renderer {
    private array $assets=[];
    private array $styles=[];
    public function __construct(private Registry $registry){}
    /** Retorna HTML; os assets usados ficam em assets(). Entrada deve ter passado por Schema::clean(). */
    public function render(array $doc,array $ctx=[]): string {
        $this->assets=[];$this->styles=[];
        $html=$this->node($doc['root'],$ctx);
        return $this->styles?$html.'<style>'.implode('',$this->styles).'</style>':$html;
    }
    /** Renderização aninhada (seção reutilizável): preserva os assets já coletados. */
    public function renderNested(array $doc,array $ctx): string {return $this->node($doc['root'],['editor'=>false]+$ctx);}
    public function assets(): array {return array_keys($this->assets);}
    private function node(array $n,array $ctx): string {
        $def=$this->registry->get($n['type']);if(!$def)return '';
        if(!empty($n['when'])&&empty($ctx['editor'])&&!$this->passes($n['when'],$ctx))return '';
        $props=($n['props']??[])+array_map(static fn($p)=>$p['default']??null,$def['props']);
        foreach(($n['bind']??[]) as $prop=>$src){
            $s=$this->registry->source_def($src);
            $val=$s?($s['resolve'])($ctx):null;
            if($val!==null&&$val!=='')$props[$prop]=$val;
        }
        $children='';
        foreach(($n['children']??[]) as $c)$children.=$this->node($c,$ctx);
        foreach($def['assets'] as $a)$this->assets[$a]=true;
        $html=(string)($def['render'])($props,$children,['id'=>$n['id'],'responsive'=>$n['responsive']??[],'ctx'=>$ctx]);
        if(!empty($n['responsive']))$html=self::overrides($html,$n['responsive']);
        [$key,$css]=Style::css($props,(array)($n['responsive']??[]));
        if($key!=='')$this->styles[$key]=$css;
        $attrs=$key===''?'':' data-acs="'.$key.'"';
        if(!empty($ctx['editor'])){
            $attrs.=' data-acn="'.esc_attr($n['id']).'" data-t="'.esc_attr($n['type']).'"'.($def['container']?' data-c="1"':'');
            if($html==='')return '<div class="ac-x--empty"'.$attrs.'>'.esc_html($def['label']).' (sem conteúdo no momento)</div>';
        }
        if($attrs===''||$html==='')return $html;
        // Atributos na própria raiz: o elemento continua sendo o filho direto do contêiner, no canvas e na loja.
        if(Style::singleRoot($html))return (string)preg_replace('/^\s*<[a-z][a-z0-9-]*/i','$0'.$attrs,$html,1);
        return '<div class="ac-box"'.($key===''?' style="display:contents"':'').$attrs.'>'.$html.'</div>';
    }
    /** Ajustes por dispositivo viram data-<prop>-t/-m na raiz do componente; o CSS está em layout.css. `cols` é emitido pelo próprio componente. */
    private static function overrides(string $html,array $responsive): string {
        $attrs='';
        foreach(['tablet'=>'t','mobile'=>'m'] as $bp=>$suffix){
            foreach((array)($responsive[$bp]??[]) as $prop=>$val){
                if(in_array($prop,['gap','pad','size','align'],true)&&preg_match('/^[a-z0-9]{1,12}$/D',(string)$val))$attrs.=' data-'.$prop.'-'.$suffix.'="'.$val.'"';
            }
        }
        return $attrs===''?$html:(string)preg_replace('/^\s*<[a-z][a-z0-9]*/i','$0'.$attrs,$html,1);
    }
    private function passes(array $w,array $ctx): bool {
        switch($w['op']){
            case 'logged_in':return is_user_logged_in();
            case 'logged_out':return !is_user_logged_in();
            case 'mobile':return !empty($ctx['mobile']);
            case 'desktop':return empty($ctx['mobile']);
            case 'in_stock':case 'on_sale':case 'has_items':
                $s=$this->registry->source_def('wc.'.$w['op']);return $s?(bool)($s['resolve'])($ctx):true;
            case 'eq':case 'ne':
                $s=$this->registry->source_def($w['source']);$v=$s?(string)($s['resolve'])($ctx):'';
                return $w['op']==='eq'?$v===$w['value']:$v!==$w['value'];
        }
        return false;
    }
    /** CSS responsivo gerado a partir de props e tokens validados (nunca texto livre). */
    public static function css(string $id,array $responsive,array $map): string {
        $css='';
        foreach(['tablet'=>'(max-width:1023px)','mobile'=>'(max-width:640px)'] as $bp=>$mq){
            if(empty($responsive[$bp]))continue;
            $rules='';
            foreach($responsive[$bp] as $prop=>$val){
                if(isset($map[$prop])&&preg_match('/^[a-zA-Z0-9#.% -]{1,40}$/D',(string)$val))$rules.=$map[$prop].':'.$val.';';
            }
            if($rules)$css.='@media '.$mq.'{[data-ac="'.$id.'"]{'.$rules.'}}';
        }
        return $css;
    }
}
