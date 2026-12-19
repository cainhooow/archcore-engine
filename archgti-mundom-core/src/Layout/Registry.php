<?php
namespace ArchGTi\MundoM\Core\Layout;
defined('ABSPATH') || exit;
/**
 * Registro de componentes do ArchCore Studio (SDK de extensão).
 * Extensões registram em `archgti_mundom/layout/register` e NUNCA enviam código executável:
 * apenas um schema de props e um renderizador PHP do próprio plugin.
 * prop: ['type'=>string|text|int|enum|bool|url|color|media|rich, 'max'=>int, 'min'=>int, 'max_v'=>int,
 *        'options'=>[], 'default'=>mixed, 'responsive'=>bool]
 */
final class Registry {
    public const TYPES=['string','text','int','enum','bool','url','color','media','rich'];
    private array $components=[];
    private array $sources=[];
    public function component(string $type,array $def): void {
        if(!preg_match('/^[a-z][a-z0-9_.-]{0,60}$/D',$type)||isset($this->components[$type])||!is_callable($def['render']??null))throw new \InvalidArgumentException('Componente de layout inválido ou repetido: '.$type);
        foreach(($def['props']??[]) as $name=>$p){
            if(!preg_match('/^[a-z][a-zA-Z0-9_]{0,40}$/D',(string)$name)||!in_array($p['type']??'',self::TYPES,true))throw new \InvalidArgumentException('Prop inválida: '.$type.'.'.$name);
        }
        // st_* é reservado ao ArchCore: a definição comum prevalece sobre a do componente.
        $def['props']=Style::props(!empty($def['container']))+($def['props']??[]);
        $this->components[$type]=$def+['label'=>$type,'category'=>'basic','props'=>[],'container'=>false,'allowed_children'=>null,'assets'=>[],'owner'=>'core','version'=>'1.0.0','hydrate'=>false];
    }
    /** Fonte de dados dinâmica (ex.: wc.product.price). O serviço dono resolve; o ArchCore não calcula. */
    public function source(string $key,callable $resolver,string $kind='string'): void {
        if(!preg_match('/^[a-z][a-z0-9_.]{0,60}$/D',$key))throw new \InvalidArgumentException('Fonte inválida.');
        $this->sources[$key]=['resolve'=>$resolver,'kind'=>$kind];
    }
    public function get(string $type): ?array {return $this->components[$type]??null;}
    public function has(string $type): bool {return isset($this->components[$type]);}
    public function source_def(string $key): ?array {return $this->sources[$key]??null;}
    public function sources(): array {return array_keys($this->sources);}
    public function describe(): array {
        return array_map(static function($d){unset($d['render']);return $d;},$this->components);
    }
}
