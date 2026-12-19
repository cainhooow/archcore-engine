<?php
namespace ArchGTi\MundoM\Core\Diagnostics;
use ArchGTi\MundoM\Core\Runtime;
defined('ABSPATH') || exit;
final class Inspector {
    public function __construct(private Runtime $core) {}
    public function inspect(): array {
        $state=$this->core->config()->state();$warnings=[];
        if($this->core->config()->darkModeActive())$warnings[]='WP Dark Mode ativo: o motor nativo fica bloqueado. A compatibilidade visual atual é preservada.';
        if(empty($state['asset']['url']))$warnings[]='Ainda não há folha publicada. Publique a configuração padrão para inicializar.';
        foreach($this->core->integrations()->all() as $item)if(!$item['compatible'])$warnings[]='API incompatível: '.$item['label'];
        return ['version'=>ARCHGTI_MUNDOM_VERSION,'api_version'=>$this->core->apiVersion(),'modules'=>$this->core->modules(),'theme'=>wp_get_theme()->get('Name'),'wordpress'=>get_bloginfo('version'),'php'=>PHP_VERSION,'configuration_revision'=>$state['revision'],'tokens_bytes'=>$state['asset']['bytes']??0,'integrations'=>$this->core->integrations()->all(),'components'=>$this->core->ui()->definitions(),'assets'=>$this->core->assets()->definitions(),'warnings'=>$warnings,'native_theme_available'=>!$this->core->config()->darkModeActive(),'last_invalidation'=>get_option('archgti_mundom_last_invalidation',[]),'contexts'=>array_values(array_unique(array_merge(...array_values(array_map(static fn($i)=>$i['contexts'],$this->core->integrations()->all())))))];
    }
}
