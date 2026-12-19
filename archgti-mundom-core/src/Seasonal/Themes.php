<?php
namespace ArchGTi\MundoM\Core\Seasonal;
defined('ABSPATH') || exit;
/** Temas sazonais do lojista: rascunho x publicado, revisões e rollback (mesmo contrato do Layout\Store). */
final class Themes {
    public const OPT='archcore_seasons';
    public const KEEP=20;
    public const MAX=40;
    private static function load(): array {$v=get_option(self::OPT);return is_array($v)?array_map([self::class,'normalize'],$v):[];}
    /** Migração na leitura: temas criados antes de um campo existir ganham o padrão do modelo de origem (ex.: efeito do Natal). Um só lugar. */
    public static function normalize(array $t): array {
        $fx=static function(array $d)use($t){$b=$t['base']??($d['id']??'');
            if(!array_key_exists('fx',$d))$d['fx']=Catalog::FX[$b]??'none';
            if(!array_key_exists('ornament',$d))$d['ornament']=Catalog::ORN[$b]??'none';
            return $d;};
        foreach(['draft','published'] as $k)if(!empty($t[$k])&&is_array($t[$k]))$t[$k]=$fx($t[$k]);
        foreach((array)($t['revisions']??[]) as $i=>$r)if(!empty($r['doc'])&&is_array($r['doc']))$t['revisions'][$i]['doc']=$fx($r['doc']);
        return $t;
    }
    private static function save(array $a): void {update_option(self::OPT,$a,false);}
    public static function all(): array {return self::load();}
    public static function get(string $id): ?array {return self::load()[$id]??null;}
    /** Documento de aparência válido; qualquer campo fora da lista é descartado. */
    public static function clean(array $in,array $base): array {
        $o=$base;
        $o['name']=isset($in['name'])?mb_substr(sanitize_text_field($in['name']),0,60):$base['name'];
        if($o['name']==='')$o['name']=$base['name'];
        foreach(['dark','light'] as $m)foreach(Catalog::COLOR_KEYS as $k){
            $v=$in['colors'][$m][$k]??null;
            if(is_string($v)&&preg_match('/^#[0-9a-fA-F]{6}$/D',$v))$o['colors'][$m][$k]=strtolower($v);
        }
        if(isset($in['banner'])&&is_array($in['banner'])){
            $b=$in['banner'];if(array_key_exists('on',$b))$o['banner']['on']=!empty($b['on']);
            foreach(['title'=>80,'text'=>160,'cta'=>30] as $k=>$max)if(isset($b[$k]))$o['banner'][$k]=mb_substr(sanitize_text_field($b[$k]),0,$max);
            if(isset($b['url'])){$u=(string)$b['url'];$o['banner']['url']=$u===''?'':self::collectionUrl($u);}
            if(isset($b['art'])&&in_array($b['art'],Catalog::ART,true))$o['banner']['art']=$b['art'];
        }
        if(isset($in['fx'])&&isset(Catalog::FX_KINDS[$in['fx']]))$o['fx']=(string)$in['fx'];
        if(isset($in['ornament'])&&isset(Catalog::ORN_KINDS[$in['ornament']]))$o['ornament']=(string)$in['ornament'];
        if(array_key_exists('overlay',$in))$o['overlay']=!empty($in['overlay']);
        if(array_key_exists('motion',$in))$o['motion']=!empty($in['motion']);
        return $o;
    }
    /** Só endereços da própria loja (caminho relativo ou mesmo host), sem credenciais nem fragmentos estranhos. */
    private static function collectionUrl(string $u): string {
        $p=wp_parse_url($u);if(!$p||isset($p['user'])||isset($p['pass']))return '';
        $home=wp_parse_url(home_url());
        if(isset($p['scheme'])&&(!in_array($p['scheme'],['http','https'],true)||($p['host']??'')!==($home['host']??'')))return '';
        if(!isset($p['scheme'])&&!str_starts_with($u,'/'))return '';
        return esc_url_raw($u,['https','http']);
    }
    /** Cria uma instância editável a partir de um preset da galeria (ou duplica outra instância). */
    public function create(string $presetOrTheme,string $name=''): array|\WP_Error {
        $all=self::load();
        if(count($all)>=self::MAX)return new \WP_Error('season_limit','Limite de temas atingido. Remova algum tema que não usa mais.');
        $src=Catalog::get($presetOrTheme)??($all[$presetOrTheme]['draft']??null);
        if(!$src)return new \WP_Error('season_nf','Modelo inexistente.');
        $id='t'.substr(md5(uniqid('',true)),0,8);
        $doc=$src;$doc['builtin']=false;$doc['id']=$id;
        $doc['name']=$name!==''?mb_substr(sanitize_text_field($name),0,60):$src['name'].(isset($all[$presetOrTheme])?' (cópia)':'');
        $all[$id]=['id'=>$id,'base'=>Catalog::get($presetOrTheme)?$presetOrTheme:($all[$presetOrTheme]['base']??'custom'),'draft'=>$doc,'published'=>null,'revisions'=>[],'schedule'=>['start'=>'','end'=>'','priority'=>10,'authorized'=>0,'by'=>0],'rev'=>1,'created'=>time()];
        self::save($all);return $all[$id];
    }
    /** $rev (opcional) é a versão que o editor viu: se outra pessoa salvou antes, recusa em vez de sobrescrever. */
    public function saveDraft(string $id,array $in,?int $rev=null): array|\WP_Error {
        $all=self::load();if(!isset($all[$id]))return new \WP_Error('season_nf','Tema inexistente.');
        if($rev!==null&&$rev!==(int)($all[$id]['rev']??1))return new \WP_Error('season_stale','Outra pessoa alterou este tema. Recarregue a tela para ver a versão mais recente.');
        $all[$id]['draft']=self::clean($in,$all[$id]['draft']);$all[$id]['rev']=(int)($all[$id]['rev']??1)+1;self::save($all);return $all[$id]['draft'];
    }
    public function publish(string $id,string $note=''): bool|\WP_Error {
        $all=self::load();if(!isset($all[$id]))return new \WP_Error('season_nf','Tema inexistente.');
        $pr=Contrast::problems($all[$id]['draft']);
        if($pr)return new \WP_Error('season_contrast',implode(' ',array_unique($pr)));
        $t=&$all[$id];
        if($t['published']){array_unshift($t['revisions'],['t'=>time(),'u'=>get_current_user_id(),'note'=>mb_substr(sanitize_text_field($note),0,120),'doc'=>$t['published']]);$t['revisions']=array_slice($t['revisions'],0,self::KEEP);}
        $t['published']=$t['draft'];$t['rev']=(int)($t['rev']??1)+1;self::save($all);
        do_action('archgti_mundom/season_published',$id);return true;
    }
    public function rollback(string $id,int $i): bool|\WP_Error {
        $all=self::load();if(!isset($all[$id]))return new \WP_Error('season_nf','Tema inexistente.');
        $doc=$all[$id]['revisions'][$i]['doc']??null;if(!$doc)return new \WP_Error('season_rev','Revisão inexistente.');
        $all[$id]['draft']=$doc;self::save($all);return $this->publish($id,'rollback para revisão '.$i);
    }
    /** Volta o rascunho ao preset de origem (a versão publicada só muda ao publicar). */
    public function reset(string $id): array|\WP_Error {
        $all=self::load();if(!isset($all[$id]))return new \WP_Error('season_nf','Tema inexistente.');
        $b=Catalog::get($all[$id]['base'])??Catalog::get('custom');$b['id']=$id;$b['builtin']=false;$b['name']=$all[$id]['draft']['name'];
        $all[$id]['draft']=$b;$all[$id]['rev']=(int)($all[$id]['rev']??1)+1;self::save($all);return $b;
    }
    public function delete(string $id): bool|\WP_Error {
        $all=self::load();if(!isset($all[$id]))return new \WP_Error('season_nf','Tema inexistente.');
        if(State::get()['active']===$id)return new \WP_Error('season_live','Desative o tema antes de removê-lo.');
        unset($all[$id]);self::save($all);return true;
    }
    /** Agenda: datas locais (fuso do site). Salvar a agenda exige autorização explícita do lojista. */
    public function schedule(string $id,array $in,bool $authorize): array|\WP_Error {
        $all=self::load();if(!isset($all[$id]))return new \WP_Error('season_nf','Tema inexistente.');
        $s=Schedule::parse((string)($in['start']??''));$e=Schedule::parse((string)($in['end']??''));
        if(($in['start']??'')!==''&&$s===null||($in['end']??'')!==''&&$e===null)return new \WP_Error('season_date','Data inválida.');
        if($s!==null&&$e!==null&&$e<=$s)return new \WP_Error('season_range','O fim precisa ser depois do início.');
        if($authorize&&!$all[$id]['published'])return new \WP_Error('season_unpub','Publique o tema antes de agendar.');
        if($authorize&&($s===null||$e===null))return new \WP_Error('season_open','Para agendar, informe início e fim.');
        $all[$id]['schedule']=['start'=>$s!==null?Schedule::fmt($s):'','end'=>$e!==null?Schedule::fmt($e):'','priority'=>max(0,min(100,(int)($in['priority']??10))),'authorized'=>$authorize?1:0,'by'=>$authorize?get_current_user_id():0];
        self::save($all);return $all[$id]['schedule'];
    }
}
