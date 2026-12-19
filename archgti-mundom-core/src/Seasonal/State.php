<?php
namespace ArchGTi\MundoM\Core\Seasonal;
defined('ABSPATH') || exit;
/** Estado vivo: qual tema está ativo e por quê. Fonte única para o front, o agendador e o painel. */
final class State {
    public const OPT='archcore_season_state';
    public static function get(): array {$v=get_option(self::OPT);return array_replace(['active'=>'','mode'=>'none','by'=>0,'since'=>0,'next'=>0,'manual_end'=>0,'log'=>[]],is_array($v)?$v:[]);}
    public static function put(array $s): void {$s['log']=array_slice($s['log'],0,30);update_option(self::OPT,$s,true);}
}
