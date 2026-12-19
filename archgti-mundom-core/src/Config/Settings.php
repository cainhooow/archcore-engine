<?php
namespace ArchGTi\MundoM\Core\Config;
use ArchGTi\MundoM\Core\Assets\Compiler;
defined('ABSPATH') || exit;
final class Settings {
    private ?array $cached=null;
    public function __construct(private Registry $registry,private Repository $repository,private Compiler $compiler) {}
    public function state(): array {
        if($this->cached!==null)return $this->cached;
        $state=$this->repository->state();
        $known=array_intersect_key($state['config']??[],$this->registry->fields());
        $config=$this->registry->validate($known?:$this->registry->defaults());
        if(is_wp_error($config)) $config=$this->registry->defaults();
        $state['config']=$config;
        return $this->cached=$state+['revision'=>0,'schema_version'=>1];
    }
    public function all(): array { return $this->state()['config']; }
    public function get(string $key,mixed $fallback=null): mixed { return $this->all()[$key]??$fallback; }
    public function repository(): Repository { return $this->repository; }
    public function initialize(): array|\WP_Error {
        if($this->repository->state()) return $this->state();
        return $this->publishConfig($this->registry->defaults(),0,'initial');
    }
    public function draft(): array {
        $draft=$this->repository->draft()?:['config'=>$this->all(),'base_revision'=>$this->state()['revision']];
        $normalized=$this->registry->validate(array_intersect_key($draft['config']??[],$this->registry->fields()));
        $draft['config']=is_wp_error($normalized)?$this->all():$normalized;
        $draft['version']=hash('sha256',wp_json_encode($draft['config']));
        return $draft;
    }
    public function inspect(mixed $input): array|\WP_Error {
        $config=$this->registry->validate($input);
        if(is_wp_error($config))return $config;
        $checks=Contrast::inspect($config);
        $dependencies=apply_filters('archgti_mundom/config_checks',[],$config);
        return ['config'=>$config,'contrast'=>$checks,'dependencies'=>$dependencies,'valid'=>!array_filter(array_merge($checks,$dependencies),static fn($c)=>!$c['passed']),'native_conflict'=>$config['theme.engine']==='native'&&$this->darkModeActive()];
    }
    public function saveDraft(mixed $input,int $base): array|\WP_Error {
        $checked=$this->inspect($input);
        if(is_wp_error($checked))return $checked;
        if($base!==(int)($this->repository->state()['revision']??0))return new \WP_Error('ag_stale_revision','A configuração publicada mudou. Recarregue antes de salvar.',['status'=>409]);
        $draft=['config'=>$checked['config'],'base_revision'=>$base,'version'=>hash('sha256',wp_json_encode($checked['config'])),'saved_at'=>gmdate('c'),'author_id'=>get_current_user_id()];
        $this->repository->saveDraft($draft);$this->repository->audit('draft.saved',['base_revision'=>$base]);
        return $draft;
    }
    public function publish(int $base,string $draftVersion): array|\WP_Error {
        $draft=$this->draft();
        if((int)$draft['base_revision']!==$base || !hash_equals((string)$draft['version'],$draftVersion))return new \WP_Error('ag_stale_draft','O rascunho mudou depois da revisão. Revise novamente.',['status'=>409]);
        return $this->publishConfig($draft['config'],$base,'publish');
    }
    public function restore(int $id,int $base): array|\WP_Error {
        $revision=$this->repository->revision($id);
        if(is_wp_error($revision))return $revision;
        // Only persisted v1 revisions may contain fields of inactive adapters.
        // Preserve the immutable source and validate all active values on publish.
        $stored=$revision['config']??null;
        if(($revision['schema_version']??null)!==1 || !is_array($stored) || array_is_list($stored)
            || count($stored)>500 || !array_intersect_key($stored,$this->registry->fields())){
            return new \WP_Error('ag_revision_invalid','Versão inválida.',['status'=>422]);
        }
        $active=array_intersect_key($stored,$this->registry->fields());
        return $this->publishConfig($active,$base,'restore:'.$id);
    }
    private function publishConfig(array $config,int $base,string $reason): array|\WP_Error {
        $checked=$this->inspect($config);
        if(is_wp_error($checked))return $checked;
        if(!$checked['valid'])return new \WP_Error('ag_validation','Corrija os contrastes ou dependências indicados antes de publicar.',['status'=>422,'contrast'=>$checked['contrast'],'dependencies'=>$checked['dependencies']]);
        if($checked['native_conflict'])return new \WP_Error('ag_theme_conflict','O WP Dark Mode ainda está ativo. Valide a migração antes de ativar o motor nativo.',['status'=>409]);
        $token=$this->repository->lock();if(is_wp_error($token))return $token;
        try {
            $previous=$this->repository->state();
            if((int)($previous['revision']??0)!==$base)return new \WP_Error('ag_stale_revision','Outra configuração já foi publicada. Recarregue e revise as diferenças.',['status'=>409]);
            $asset=$this->compiler->write($checked['config']);if(is_wp_error($asset))return $asset;
            $result=$this->repository->commit(['config'=>$checked['config'],'asset'=>$asset],$previous,$reason);
            $this->cached=null;return $result;
        }finally{$this->repository->unlock($token);}
    }
    public function darkModeActive(): bool { return in_array('wp-dark-mode/plugin.php',(array)get_option('active_plugins',[]),true)||isset(get_site_option('active_sitewide_plugins',[])['wp-dark-mode/plugin.php']); }
}
