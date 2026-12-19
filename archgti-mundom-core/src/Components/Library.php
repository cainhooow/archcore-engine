<?php
namespace ArchGTi\MundoM\Core\Components;
defined('ABSPATH') || exit;
final class Library {
    private array $definitions=[];
    public function register(string $id,array $definition): void {
        if(!preg_match('/^[a-z][a-z0-9_.-]{0,80}$/D',$id)||isset($this->definitions[$id])||!is_callable($definition['render']??null))throw new \InvalidArgumentException('Componente inválido ou repetido.');
        $this->definitions[$id]=$definition+['label'=>$id,'owner'=>'core','version'=>'1.0.0','assets'=>['components'],'tokens'=>[]];
    }
    public function definitions(): array {return array_map(static function($d){unset($d['render'],$d['preview']);return $d;},$this->definitions);}
    public function render(string $id,array $props=[]): string {
        if(!isset($this->definitions[$id]))return '';
        $output=($this->definitions[$id]['render'])($props);
        return is_string($output)?$output:'';
    }
    public function preview(string $id): string {
        $d=$this->definitions[$id]??null;
        if(!$d)return '';
        return isset($d['preview'])&&is_callable($d['preview'])?(string)($d['preview'])():$this->render($id);
    }
    public static function attrs(array $attrs): string {
        $html='';
        foreach($attrs as $name=>$value){
            if(!preg_match('/^(id|class|type|name|value|title|role|tabindex|href|target|rel|disabled|required|checked|min|max|step|placeholder|autocomplete|inputmode|rows|cols|maxlength|pattern|aria-[a-z-]+|data-[a-z0-9_-]+)$/D',(string)$name)||!is_scalar($value))continue;
            if(is_bool($value)){if($value)$html.=' '.esc_attr($name);continue;}
            $html.=' '.esc_attr($name).'="'.($name==='href'?esc_url((string)$value):esc_attr((string)$value)).'"';
        }
        return $html;
    }
    public function defaults(): void {
        Navigation::register($this);
        FormFields::register($this);
        $this->register('button',['label'=>'Botão','tokens'=>['primary','button.radius','button.height'],'render'=>static function($p){
            $tag=isset($p['href'])?'a':'button';$attrs=$p['attributes']??[];
            $attrs['class']=trim((($p['appearance']??'core')==='consumer'?'':'ag-button '.(!empty($p['secondary'])?'ag-button-secondary ':'')).($p['class']??''));
            if($tag==='a')$attrs['href']=$p['href'];else $attrs['type']=$p['type']??'button';
            if(!empty($p['disabled'])){if($tag==='button')$attrs['disabled']=true;else{unset($attrs['href']);$attrs['role']='link';$attrs['aria-disabled']='true';$attrs['tabindex']='-1';}}
            $suffix=isset($p['suffix'])?' <span aria-hidden="true">'.esc_html($p['suffix']).'</span>':'';
            return '<'.$tag.self::attrs($attrs).'>'.esc_html($p['text']??'Continuar').$suffix.'</'.$tag.'>';
        }]);
        $this->register('card',['label'=>'Card','tokens'=>['surface','card.radius','card.padding','card.shadow'],'render'=>static fn($p)=>'<section class="ag-card"><h3>'.esc_html($p['title']??'Um visual consistente').'</h3>'.wp_kses_post($p['content']??'<p>Superfícies, texto e controles usam a mesma configuração publicada.</p>').'</section>']);
        $this->register('badge',['label'=>'Badge','render'=>static fn($p)=>'<span class="ag-badge">'.esc_html($p['text']??'Novidade').'</span>']);
        $this->register('alert',['label'=>'Alerta','render'=>static function($p){$state=in_array($p['state']??'success',['success','warning','error'],true)?($p['state']??'success'):'success';return '<div class="ag-alert ag-alert-'.$state.'" role="status">'.esc_html($p['text']??'As alterações foram salvas.').'</div>';}]);
        $this->register('skeleton',['label'=>'Skeleton','render'=>static fn($p)=>'<div class="ag-skeleton" role="status" aria-label="Carregando conteúdo"><span></span><span></span><span></span></div>']);
        $this->register('loading',['label'=>'Indicador de carregamento','render'=>static fn($p)=>'<span class="ag-loading" role="status"><span class="ag-spinner" aria-hidden="true"></span>'.esc_html($p['text']??'Carregando…').'</span>']);
        $this->register('empty',['label'=>'Estado vazio','render'=>static fn($p)=>'<div class="ag-empty"><h3>'.esc_html($p['title']??'Nada por aqui ainda').'</h3><p>'.esc_html($p['text']??'Os itens aparecerão nesta área.').'</p></div>']);
        $this->register('quantity',['label'=>'Quantidade','render'=>static function($p){$id=wp_unique_id('ag-qty-');return '<div class="ag-quantity" data-ag-component="quantity"><button type="button" data-ag-step="-1" aria-label="Diminuir quantidade">−</button><input id="'.esc_attr($id).'" type="number" min="'.esc_attr($p['min']??1).'" max="'.esc_attr($p['max']??10).'" value="'.esc_attr($p['value']??1).'" aria-label="Quantidade"><button type="button" data-ag-step="1" aria-label="Aumentar quantidade">+</button></div>';}]);
        $this->register('tooltip',['label'=>'Dica contextual','render'=>static function($p){$id=wp_unique_id('ag-tip-');return '<span class="ag-tooltip"><button type="button" class="ag-button ag-button-secondary" aria-describedby="'.esc_attr($id).'">'.esc_html($p['label']??'Informações').'</button><span role="tooltip" id="'.esc_attr($id).'">'.esc_html($p['text']??'Uma dica acessível por foco e pelo mouse.').'</span></span>';}]);
        $this->register('modal',['label'=>'Modal','tokens'=>['modal.radius','modal.width'],'render'=>static function($p){$id=wp_unique_id('ag-dialog-');return '<button type="button" class="ag-button ag-button-secondary" data-ag-open="'.$id.'">Abrir modal</button><dialog class="ag-dialog" id="'.$id.'" aria-labelledby="'.$id.'-title"><header><h3 id="'.$id.'-title">'.esc_html($p['title']??'Confira antes de continuar').'</h3><button type="button" data-ag-close aria-label="Fechar">×</button></header><div><p>'.esc_html($p['text']??'O diálogo usa foco nativo e mantém o conteúdo acessível.').'</p></div><footer><button type="button" class="ag-button" data-ag-close>Entendi</button></footer></dialog>';}]);
    }
}
