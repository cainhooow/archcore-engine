<?php
namespace ArchGTi\MundoM\Core\Layout;
defined('ABSPATH') || exit;
/** Persistência: rascunho x publicado, revisões, rollback por template, import/export versionado. */
final class Store {
    public const CPT='archcore_layout';
    public const KEEP=30;
    public function __construct(private Schema $schema){}
    public function boot(): void {
        add_action('init',fn()=>register_post_type(self::CPT,['public'=>false,'show_ui'=>false,'rewrite'=>false,'supports'=>['title'],'capability_type'=>'post','map_meta_cap'=>true]));
    }
    public function create(string $title,string $kind,?array $doc=null): int|\WP_Error {
        $doc??=['schema'=>Schema::VERSION,'kind'=>$kind,'root'=>['type'=>'container','props'=>[],'children'=>[]]];
        $clean=$this->schema->clean($doc);
        if(!$clean)return new \WP_Error('archcore_invalid',implode(' | ',$this->schema->errors()));
        $id=wp_insert_post(['post_type'=>self::CPT,'post_status'=>'publish','post_title'=>sanitize_text_field($title)],true);
        if(is_wp_error($id))return $id;
        update_post_meta($id,'_ac_kind',$kind);
        update_post_meta($id,'_ac_draft',wp_slash(wp_json_encode($clean)));
        return $id;
    }
    public function saveDraft(int $id,mixed $doc): array|\WP_Error {
        if(!$this->exists($id))return new \WP_Error('archcore_nf','Modelo inexistente.');
        $current=$this->draft($id)??$this->published($id);
        if($current&&(!is_array($doc)||($doc['kind']??null)!==($current['kind']??null)))return new \WP_Error('archcore_kind','Tipo do documento não corresponde ao rascunho existente.');
        $clean=$this->schema->clean($doc);
        if(!$clean)return new \WP_Error('archcore_invalid',implode(' | ',$this->schema->errors()));
        update_post_meta($id,'_ac_draft',wp_slash(wp_json_encode($clean)));
        return $clean;
    }
    public function draft(int $id): ?array {return $this->read($id,'_ac_draft');}
    public function published(int $id): ?array {return $this->read($id,'_ac_published');}
    public function publish(int $id,string $note=''): bool|\WP_Error {
        if(!$this->exists($id))return new \WP_Error('archcore_nf','Modelo inexistente.');
        $d=$this->draft($id);if(!$d)return new \WP_Error('archcore_empty','Sem rascunho.');
        $clean=$this->schema->clean($d);
        if(!$clean)return new \WP_Error('archcore_invalid',implode(' | ',$this->schema->errors()));
        $cur=$this->published($id);
        if($cur){
            $rev=$this->revs($id);
            array_unshift($rev,['t'=>time(),'u'=>get_current_user_id(),'note'=>mb_substr(sanitize_text_field($note),0,120),'doc'=>$cur]);
            update_post_meta($id,'_ac_revisions',array_slice($rev,0,self::KEEP));
        }
        update_post_meta($id,'_ac_published',wp_slash(wp_json_encode($clean)));
        do_action('archgti_mundom/layout_published',$id,get_post_meta($id,'_ac_kind',true));
        return true;
    }
    public function revisions(int $id): array {
        return array_map(static fn($r)=>['t'=>$r['t'],'u'=>$r['u'],'note'=>$r['note']],$this->revs($id));
    }
    /** Restaura a revisão N como rascunho E publicado (rollback imediato); a versão atual vira revisão. */
    public function rollback(int $id,int $index): bool|\WP_Error {
        if(!$this->exists($id))return new \WP_Error('archcore_nf','Modelo inexistente.');
        $rev=$this->revs($id);
        if(!isset($rev[$index]['doc']))return new \WP_Error('archcore_rev','Revisão inexistente.');
        $d=$this->saveDraft($id,$rev[$index]['doc']);
        if(is_wp_error($d))return $d;
        return $this->publish($id,'rollback para revisão '.$index);
    }
    public function export(int $id): ?array {
        $d=$this->published($id)??$this->draft($id);
        return $d?['archcore'=>'layout','schema'=>Schema::VERSION,'title'=>get_the_title($id),'kind'=>$d['kind'],'document'=>$d,'sha256'=>hash('sha256',wp_json_encode($d))]:null;
    }
    /** Importa SOMENTE documento que passa no schema atual e cujo hash confere. Entra como rascunho. */
    public function import(array $pack): int|\WP_Error {
        if(($pack['archcore']??'')!=='layout'||!is_array($pack['document']??null))return new \WP_Error('archcore_pack','Pacote inválido.');
        if(!hash_equals((string)($pack['sha256']??''),hash('sha256',wp_json_encode($pack['document']))))return new \WP_Error('archcore_hash','Integridade do pacote não confere.');
        return $this->create((string)($pack['title']??'Importado'),(string)($pack['kind']??'page'),$pack['document']);
    }
    public function revisionDoc(int $id,int $i): ?array {return $this->revs($id)[$i]['doc']??null;}
    private function revs(int $id): array {$v=get_post_meta($id,'_ac_revisions',true);return is_array($v)?$v:[];}
    private function exists(int $id): bool {return $id>0&&get_post_type($id)===self::CPT&&get_post_status($id)==='publish';}
    private function read(int $id,string $key): ?array {
        $j=get_post_meta($id,$key,true);$a=is_string($j)?json_decode($j,true):null;
        return is_array($a)?$a:null;
    }
}
