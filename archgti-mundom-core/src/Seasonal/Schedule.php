<?php
namespace ArchGTi\MundoM\Core\Seasonal;
defined('ABSPATH') || exit;
/** Agendamento determinístico. Datas locais (fuso do site) -> instantes UTC; resolução sem efeitos colaterais. */
final class Schedule {
    public const FMT='Y-m-d\TH:i';
    public static function parse(string $local): ?int {
        if($local==='')return null;
        $d=\DateTimeImmutable::createFromFormat(self::FMT,$local,wp_timezone());
        return $d&&$d->format(self::FMT)===$local?$d->getTimestamp():null;
    }
    public static function fmt(int $ts): string {return (new \DateTimeImmutable('@'.$ts))->setTimezone(wp_timezone())->format(self::FMT);}
    /** Temas agendados e autorizados que cobrem $now. Empate: maior prioridade, início mais recente, id (estável). */
    public static function resolve(int $now,?array $themes=null): string {
        $best=null;
        foreach($themes??Themes::all() as $id=>$t){
            if(empty($t['published'])||empty($t['schedule']['authorized']))continue;
            $s=self::parse($t['schedule']['start']);$e=self::parse($t['schedule']['end']);
            if($s===null||$e===null||$now<$s||$now>=$e)continue;
            $k=[-(int)$t['schedule']['priority'],-$s,(string)$id];
            if($best===null||$k<$best[0])$best=[$k,$id];
        }
        return $best[1]??'';
    }
    /** Próximo instante (>now) em que a resolução pode mudar; 0 se nenhum. */
    public static function nextBoundary(int $now,?array $themes=null): int {
        $n=0;
        foreach($themes??Themes::all() as $t){
            if(empty($t['published'])||empty($t['schedule']['authorized']))continue;
            foreach(['start','end'] as $k){$x=self::parse($t['schedule'][$k]);if($x!==null&&$x>$now&&($n===0||$x<$n))$n=$x;}
        }
        return $n;
    }
    /** Idempotente: só grava e invalida cache quando o tema ativo realmente muda. Jobs antigos recalculam do estado atual. */
    public static function tick(?int $now=null,bool $force=false): bool {
        $now??=time();$s=State::get();
        if(!$force&&$s['next']>$now)return false;
        $themes=Themes::all();
        if($s['mode']==='manual'){
            $live=!empty($themes[$s['active']]['published']);
            $ended=!empty($s['manual_end'])&&$now>=$s['manual_end'];
            if($live&&!$ended){$s['next']=$s['manual_end']?:PHP_INT_MAX;State::put($s);self::arm($s['next']);return false;}
            $s['mode']='none';$s['manual_end']=0;
        }
        $target=self::resolve($now,$themes);
        $next=self::nextBoundary($now,$themes);
        $before=$s['active'];
        $changed=$target!==$before;
        $s['next']=$next?:PHP_INT_MAX;
        if($changed)$s['log']=array_merge([['t'=>$now,'from'=>$before,'to'=>$target,'why'=>$target===''?'expirou':'agenda']],$s['log']);
        $s['active']=$target;$s['mode']=$target===''?'none':'schedule';
        if($changed)$s['since']=$now;
        State::put($s);self::arm($s['next']);
        if($changed)do_action('archgti_mundom/season_changed',$target,$s);
        return $changed;
    }
    /** Agenda um disparo exato na próxima virada (além do cron horário). */
    private static function arm(int $at): void {if($at>0&&$at<PHP_INT_MAX&&function_exists('wp_schedule_single_event'))wp_schedule_single_event($at+1,'archgti_mundom_season_tick');}
    /** Ativação manual (lojista autorizado, tema publicado). $end opcional (instante UTC): o manual acaba sozinho. */
    public static function activate(string $id,int $user,?int $end=null): bool|\WP_Error {
        $t=Themes::get($id);
        if(!$t||empty($t['published']))return new \WP_Error('season_unpub','Publique o tema antes de ativar.');
        $now=time();if($end!==null&&$end<=$now)return new \WP_Error('season_range','O fim do manual precisa ser no futuro.');
        $s=State::get();
        $s['log']=array_merge([['t'=>$now,'from'=>$s['active'],'to'=>$id,'why'=>'manual','u'=>$user]],$s['log']);
        $s['active']=$id;$s['mode']='manual';$s['by']=$user;$s['since']=$now;$s['manual_end']=$end??0;$s['next']=$end??PHP_INT_MAX;State::put($s);
        self::arm($s['next']);
        do_action('archgti_mundom/season_changed',$id,$s);return true;
    }
    /** Desativa o manual e volta ao tema agendado elegível, ou à loja original. */
    public static function deactivate(int $user): bool {
        $s=State::get();if($s['active']===''&&$s['mode']==='none')return false;
        $now=time();$to=self::resolve($now);
        $s['log']=array_merge([['t'=>$now,'from'=>$s['active'],'to'=>$to,'why'=>'desativado','u'=>$user]],$s['log']);
        $s['active']=$to;$s['mode']=$to===''?'none':'schedule';$s['by']=$user;$s['since']=$now;$s['manual_end']=0;$s['next']=0;State::put($s);
        do_action('archgti_mundom/season_changed',$to,$s);return true;
    }
}
