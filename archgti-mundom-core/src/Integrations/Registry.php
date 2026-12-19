<?php
namespace ArchGTi\MundoM\Core\Integrations;
defined('ABSPATH') || exit;
final class Registry {
    private array $items=[];
    public function register(string $id,array $definition): bool {
        if(!preg_match('/^[a-z][a-z0-9_-]{0,80}$/D',$id))return false;
        $definition+=['label'=>$id,'version'=>'0.0.0','requires_api'=>'1.0.0','components'=>[],'status'=>'registered','contexts'=>[],'description'=>''];
        $definition['compatible']=version_compare('1.0.0',$definition['requires_api'],'>=');
        $this->items[$id]=$definition;return $definition['compatible'];
    }
    public function entries(): array {return $this->items;}
    public function all(): array {return array_map(static function($item){unset($item['urls'],$item['active']);return $item;},$this->items);}
}
