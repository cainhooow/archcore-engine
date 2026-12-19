<?php
namespace ArchGTi\MundoM\Core\Layout;
defined('ABSPATH') || exit;
/**
 * Layout e estilo comuns a todos os componentes (MUNDO-193). São props `st_*` do próprio schema (responsivas, com revisões).
 * O valor só vira CSS se passar na lista fechada daqui; texto livre nunca chega à folha de estilo.
 */
final class Style {
    private const ALIGN=['flex-start','center','flex-end','stretch','baseline'];
    private const DIST=['flex-start','center','flex-end','space-between','space-around','space-evenly'];
    /** nome => [propriedade CSS, tipo, grupo, rótulo, opções, só contêiner] */
    private const MAP=[
        'st_display'=>['display','enum','layout','Exibição',['block','flex','grid','none'],true],
        'st_dir'=>['flex-direction','enum','layout','Direção',['row','column','row-reverse','column-reverse'],true],
        'st_wrap'=>['flex-wrap','enum','layout','Quebra de linha',['nowrap','wrap','wrap-reverse'],true],
        'st_justify'=>['justify-content','enum','layout','Distribuir (eixo principal)',self::DIST,true],
        'st_items'=>['align-items','enum','layout','Alinhar itens',self::ALIGN,true],
        'st_content'=>['align-content','enum','layout','Alinhar linhas',self::DIST,true],
        'st_jitems'=>['justify-items','enum','layout','Alinhar na célula (grade)',['start','center','end','stretch'],true],
        'st_cols'=>['grid-template-columns','tracks','layout','Colunas da grade',null,true],
        'st_rows'=>['grid-template-rows','tracks','layout','Linhas da grade',null,true],
        'st_gap'=>['gap','plen','layout','Espaço entre itens (livre)',null,true],
        'st_rowgap'=>['row-gap','plen','layout','Espaço entre linhas',null,true],
        'st_colgap'=>['column-gap','plen','layout','Espaço entre colunas',null,true],
        'st_w'=>['width','len','layout','Largura'],'st_h'=>['height','len','layout','Altura'],
        'st_minw'=>['min-width','len','layout','Largura mínima'],'st_maxw'=>['max-width','len','layout','Largura máxima'],
        'st_minh'=>['min-height','len','layout','Altura mínima'],'st_maxh'=>['max-height','len','layout','Altura máxima'],
        'st_pt'=>['padding-top','plen','layout','Interno: cima'],'st_pr'=>['padding-right','plen','layout','Interno: direita'],
        'st_pb'=>['padding-bottom','plen','layout','Interno: baixo'],'st_pl'=>['padding-left','plen','layout','Interno: esquerda'],
        'st_mt'=>['margin-top','slen','layout','Externo: cima'],'st_mr'=>['margin-right','slen','layout','Externo: direita'],
        'st_mb'=>['margin-bottom','slen','layout','Externo: baixo'],'st_ml'=>['margin-left','slen','layout','Externo: esquerda'],
        'st_self'=>['align-self','enum','layout','Alinhar este elemento',self::ALIGN],
        'st_grow'=>['flex-grow','small','layout','Crescer'],'st_shrink'=>['flex-shrink','small','layout','Encolher'],
        'st_basis'=>['flex-basis','len','layout','Tamanho base'],
        'st_color'=>['color','color','style','Cor do texto'],'st_bg'=>['background-color','color','style','Cor de fundo'],
        'st_fs'=>['font-size','plen','style','Tamanho da letra'],
        'st_ta'=>['text-align','enum','style','Alinhamento do texto',['left','center','right']],
        'st_radius'=>['border-radius','plen','style','Cantos arredondados'],'st_opacity'=>['opacity','percent','style','Opacidade (%)'],
        'st_hide_d'=>['display','flag','advanced','Ocultar no computador'],
        'st_hide_t'=>['display','flag','advanced','Ocultar no tablet'],
        'st_hide_m'=>['display','flag','advanced','Ocultar no celular'],
        'st_position'=>['position','enum','advanced','Posição',['static','relative','absolute','fixed','sticky']],
        'st_top'=>['top','slen','advanced','Distância do topo'],'st_right'=>['right','slen','advanced','Distância da direita'],
        'st_bottom'=>['bottom','slen','advanced','Distância de baixo'],'st_left'=>['left','slen','advanced','Distância da esquerda'],
        'st_z'=>['z-index','z','advanced','Camada (z-index)'],
        'st_overflow'=>['overflow','enum','advanced','Conteúdo que sobra',['visible','hidden','auto','scroll']],
    ];

    public static function props(bool $container): array {
        $out=[];
        foreach(self::MAP as $name=>$d){
            if(!empty($d[5])&&!$container)continue;
            $out[$name]=['type'=>'string','max'=>24,'default'=>'','responsive'=>$d[1]!=='flag','css'=>$d[1],'group'=>$d[2],'label'=>$d[3]]+(empty($d[4])?[]:['choices'=>$d[4]]);
        }
        return $out;
    }

    public static function declaration(string $name,mixed $value): string {
        $d=self::MAP[$name]??null;$v=is_string($value)||is_int($value)?(string)$value:'';
        if(!$d||$v==='')return '';
        $unit='(?:\d{1,4}(?:\.\d{1,2})?(?:px|%|rem|em|vw|vh)|0)';
        $ok=match($d[1]){
            'enum'=>in_array($v,$d[4],true),
            'len'=>preg_match("/^(?:auto|$unit)$/D",$v)===1,
            'slen'=>preg_match("/^(?:auto|-?$unit)$/D",$v)===1,
            'plen'=>preg_match("/^$unit$/D",$v)===1,
            'color'=>preg_match('/^#[0-9a-fA-F]{6}$/D',$v)===1,
            'tracks'=>preg_match('/^(?:[1-9]|1[0-2])$/D',$v)===1,
            'small'=>preg_match('/^(?:[0-9]|1[0-2])$/D',$v)===1,
            'z'=>preg_match('/^-?\d{1,4}$/D',$v)===1,
            'percent'=>preg_match('/^(?:100|\d{1,2})$/D',$v)===1,
            'flag'=>$v==='1',
            default=>false,
        };
        if(!$ok)return '';
        if($d[1]==='tracks')$v='repeat('.$v.',minmax(0,1fr))';
        if($d[1]==='flag')$v='none';
        if($d[1]==='percent')$v=(string)((int)$v/100);
        return $d[0].':'.$v.';';
    }

    /** CSS do nó com a mesma cascata dos demais ajustes. @return array{0:string,1:string} chave e CSS, vazios sem estilo */
    public static function css(array $props,array $responsive): array {
        $rules=[];
        foreach([''=>$props,'(max-width:1023px)'=>(array)($responsive['tablet']??[]),'(max-width:640px)'=>(array)($responsive['mobile']??[])] as $mq=>$values){
            $r='';foreach($values as $name=>$v)if(!str_starts_with((string)$name,'st_hide_'))$r.=self::declaration((string)$name,$v);
            if($r!=='')$rules[$mq]=$r;
        }
        foreach(['d'=>'(min-width:1024px)','t'=>'(min-width:641px) and (max-width:1023px)','m'=>'(max-width:640px)'] as $x=>$mq){
            if(($props['st_hide_'.$x]??'')==='1')$rules['hide '.$mq]='display:none!important;';
        }
        if(!$rules)return ['',''];
        $key='s'.substr(md5(serialize($rules)),0,10);$sel="[data-acs=\"$key\"][data-acs][data-acs]";$css='';
        foreach($rules as $mq=>$r)$css.=str_starts_with((string)$mq,'hide ')?'@media '.substr((string)$mq,5)."{{$sel}{{$r}}}":($mq===''?"$sel{{$r}}":"@media $mq{{$sel}{{$r}}}");
        return [$key,$css];
    }

    /** O HTML tem um único elemento raiz? Só então os atributos vão nele, sem caixa extra. */
    public static function singleRoot(string $html): bool {
        $depth=0;$roots=0;
        preg_match_all('#<(/?)([a-zA-Z][a-zA-Z0-9-]*)\b[^>]*?(/?)>#',$html,$m,PREG_SET_ORDER);
        foreach($m as $t){
            if($t[1]==='/'){$depth--;continue;}
            if($depth===0)$roots++;
            if($t[3]!=='/'&&!in_array(strtolower($t[2]),['area','base','br','col','embed','hr','img','input','link','meta','source','track','wbr'],true))$depth++;
        }
        return $roots===1&&str_starts_with(ltrim($html),'<');
    }
}
