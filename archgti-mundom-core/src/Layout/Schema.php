<?php
namespace ArchGTi\MundoM\Core\Layout;
defined('ABSPATH') || exit;
/**
 * Schema de layout versionado. Valida e SANITIZA no servidor; o cliente nunca é confiável.
 * Documento: {schema:1, kind:page|header|footer|section|template, root:Node}
 * Node: {id, type, props, meta:{name?:string,locked?:bool}, responsive:{tablet:{},mobile:{}}, when:Cond, bind:{prop:fonte}, children:[Node]}
 */
final class Schema {
    public const VERSION=1;
    public const KINDS=['page','header','footer','section','template'];
    public const MAX_DEPTH=12;
    public const MAX_NODES=400;
    public const CONDS=['logged_in','logged_out','in_stock','on_sale','has_items','mobile','desktop','eq','ne'];
    private array $errors=[];
    private int $count=0;
    private array $ids=[];
    public function __construct(private Registry $registry){}
    public function errors(): array {return $this->errors;}
    /** @return array|null documento limpo, ou null se inválido (ver errors()). */
    public function clean(mixed $doc): ?array {
        $this->errors=[];$this->count=0;$this->ids=[];
        if(!is_array($doc)){$this->errors[]='Documento inválido.';return null;}
        $doc=$this->migrate($doc);
        if(($doc['schema']??0)!==self::VERSION){$this->errors[]='Versão de schema não suportada.';return null;}
        if(!in_array($doc['kind']??'',self::KINDS,true)){$this->errors[]='Tipo de documento inválido.';return null;}
        $root=$this->node($doc['root']??null,0,'raiz');
        if($this->errors)return null;
        return ['schema'=>self::VERSION,'kind'=>$doc['kind'],'root'=>$root];
    }
    /** Migrações sequenciais entre versões (hoje só a v1). */
    public function migrate(array $doc): array {
        if(!isset($doc['schema']))$doc['schema']=self::VERSION;
        return $doc;
    }
    private function node(mixed $n,int $depth,string $path): ?array {
        if(!is_array($n)){$this->errors[]="$path: nó inválido.";return null;}
        if($depth>self::MAX_DEPTH){$this->errors[]="$path: profundidade máxima excedida.";return null;}
        if(++$this->count>self::MAX_NODES){$this->errors[]='Limite de nós excedido.';return null;}
        $type=(string)($n['type']??'');$def=$this->registry->get($type);
        if(!$def){$this->errors[]="$path: componente desconhecido '$type'.";return null;}
        if(array_key_exists('id',$n)&&$n['id']!==''&&(!is_string($n['id'])||!preg_match('/^[a-zA-Z0-9_-]{1,40}$/D',$n['id']))){
            $this->errors[]="$path: identificador de componente inválido.";return null;
        }
        $id=($n['id']??'')!==''?$n['id']:'n'.substr(md5($path.$this->count),0,10);
        if(isset($this->ids[$id])){$this->errors[]="$path: identificador de componente repetido '$id'.";return null;}
        $this->ids[$id]=true;
        $out=['id'=>$id,'type'=>$type,'props'=>$this->props($def,(array)($n['props']??[]),"$path/$type")];
        if(array_key_exists('meta',$n)){
            if(!is_array($n['meta'])){$this->errors[]="$path/$type: metadados inválidos.";return null;}
            $meta=[];
            if(array_key_exists('name',$n['meta'])){
                $name=$n['meta']['name'];
                if(!is_string($name)||mb_strlen($name)>80){$this->errors[]="$path/$type: nome do bloco inválido.";return null;}
                $meta['name']=sanitize_text_field($name);
            }
            if(array_key_exists('locked',$n['meta'])){
                if(!is_bool($n['meta']['locked'])){$this->errors[]="$path/$type: bloqueio do bloco inválido.";return null;}
                $meta['locked']=$n['meta']['locked'];
            }
            if($meta)$out['meta']=$meta;
        }
        foreach(['tablet','mobile'] as $bp){
            if(!empty($n['responsive'][$bp])){
                $r=$this->props($def,(array)$n['responsive'][$bp],"$path/$type@$bp",true);
                if($r)$out['responsive'][$bp]=$r;
            }
        }
        if(!empty($n['when'])){$w=$this->cond($n['when'],"$path/$type");if($w)$out['when']=$w;}
        if(!empty($n['bind'])&&is_array($n['bind'])){
            foreach($n['bind'] as $prop=>$src){
                if(isset($def['props'][$prop])&&is_string($src)&&$this->registry->source_def($src))$out['bind'][$prop]=$src;
                else $this->errors[]="$path/$type: vínculo inválido '$prop'.";
            }
        }
        $kids=(array)($n['children']??[]);
        if($kids&&!$def['container']){$this->errors[]="$path/$type: não aceita filhos.";return $out;}
        $out['children']=[];
        foreach(array_values($kids) as $i=>$k){
            $c=$this->node($k,$depth+1,"{$path}/{$type}[{$i}]");
            if($c&&(is_array($def['allowed_children'])&&!in_array($c['type'],$def['allowed_children'],true)))$this->errors[]="$path/$type: filho '{$c['type']}' não permitido.";
            elseif($c)$out['children'][]=$c;
        }
        return $out;
    }
    private function cond(mixed $w,string $path): ?array {
        if(!is_array($w)||!in_array($w['op']??'',self::CONDS,true)){$this->errors[]="$path: condição inválida.";return null;}
        $o=['op'=>$w['op']];
        if(in_array($w['op'],['eq','ne'],true)){
            if(!is_string($w['source']??null)||!$this->registry->source_def($w['source'])){$this->errors[]="$path: fonte de condição inválida.";return null;}
            $o['source']=$w['source'];$o['value']=mb_substr(sanitize_text_field((string)($w['value']??'')),0,120);
        }
        return $o;
    }
    private function props(array $def,array $in,string $path,bool $responsiveOnly=false): array {
        $out=[];
        foreach($in as $name=>$value){
            $p=$def['props'][$name]??null;
            if(!$p){$this->errors[]="$path: prop desconhecida '$name'.";continue;}
            if($responsiveOnly&&empty($p['responsive'])){$this->errors[]="$path: '$name' não é responsiva.";continue;}
            if(str_starts_with((string)$name,'st_')&&$value!==''&&Style::declaration((string)$name,$value)===''){
                $this->errors[]="$path: valor de estilo inválido em '$name'.";continue;
            }
            $v=$this->value($p,$value);
            if($v===null){$this->errors[]="$path: valor inválido em '$name'.";continue;}
            if(str_starts_with((string)$name,'st_')&&$v!==''&&Style::declaration((string)$name,$v)===''){
                $this->errors[]="$path: valor de estilo inválido em '$name'.";continue;
            }
            $out[$name]=$v;
        }
        return $out;
    }
    private function value(array $p,mixed $v): mixed {
        switch($p['type']){
            case 'string':if(!is_scalar($v))return null;return mb_substr(sanitize_text_field((string)$v),0,$p['max']??200);
            case 'text':if(!is_scalar($v))return null;return mb_substr(sanitize_textarea_field((string)$v),0,$p['max']??2000);
            case 'rich':if(!is_string($v))return null;return mb_substr(wp_kses($v,self::rich()),0,$p['max']??5000);
            case 'int':if(!is_numeric($v))return null;return max($p['min']??0,min($p['max_v']??10000,(int)$v));
            case 'bool':return is_bool($v)?$v:null;
            case 'enum':return in_array($v,$p['options']??[],true)?$v:null;
            case 'color':return is_string($v)&&preg_match('/^#[0-9a-fA-F]{6}$/D',$v)?strtolower($v):null;
            case 'media':return is_numeric($v)&&(int)$v>=0?(int)$v:null;
            case 'url':
                if(!is_string($v))return null;if($v==='')return '';
                $u=esc_url_raw($v,['http','https','tel','mailto']);
                return $u!==''&&!preg_match('/^\s*(javascript|data|vbscript):/i',$v)?$u:null;
        }
        return null;
    }
    /** Conjunto fechado de HTML permitido em campos ricos: sem script, estilo, iframe, formulário ou eventos. */
    public static function rich(): array {
        return ['p'=>[],'br'=>[],'strong'=>[],'em'=>[],'b'=>[],'i'=>[],'ul'=>[],'ol'=>[],'li'=>[],'a'=>['href'=>true,'rel'=>true,'target'=>true]];
    }
}
