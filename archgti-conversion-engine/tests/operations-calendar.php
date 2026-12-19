<?php
define('ABSPATH', '/');
function add_action(...$args) {}
function add_filter(...$args) {}
function add_shortcode(...$args) {}
function apply_filters($name, $value) { return $value; }
function get_option($name) { return $GLOBALS['business_option'] ?? null; }
class WP_Error { public function __construct(public string $code, public string $message, public array $data) {} }
require __DIR__ . '/../includes/business.php';
require __DIR__ . '/../includes/operations-calendar.php';

$failed = 0;
function verify_calendar(string $name, bool $ok): void { global $failed; echo ($ok ? 'PASS ' : 'FAIL ') . $name . "\n"; if (!$ok) $failed++; }
$registro = agce_operations_calendar('registro', '2026-12-07', 8);
verify_calendar('semana informada da loja Registro', is_array($registro) && count($registro['days']) === 8);
verify_calendar('segunda usa horário informado', $registro['days'][0]['intervals'] === [['start'=>'09:30','end'=>'18:00']]);
verify_calendar('domingo fechado', $registro['days'][6]['state'] === 'closed');
$pariquera = agce_operations_calendar('pariquera', '2026-12-07', 1);
verify_calendar('horário não confirmado permanece desconhecido', $pariquera['days'][0]['state'] === 'unknown');
verify_calendar('loja inexistente rejeitada', agce_operations_calendar('inventada', '2026-12-07') instanceof WP_Error);
verify_calendar('data inexistente rejeitada', agce_operations_calendar('registro', '2026-02-30') instanceof WP_Error);
verify_calendar('janela excessiva rejeitada', agce_operations_calendar('registro', '2026-12-07', 32) instanceof WP_Error);
$GLOBALS['business_option'] = agce_business_defaults();
$GLOBALS['business_option']['locations']['registro']['hours']['mon'] = [['09:00','12:00'],['13:00','18:00']];
$GLOBALS['business_option']['locations']['registro']['exceptions'] = [
    ['date'=>'2026-12-08','hours'=>[['10:00','14:00']],'service_hours'=>null,'label'=>'Feriado local'],
];
$GLOBALS['business_option']['locations']['registro']['closure'] = ['from'=>'2026-12-09','to'=>'2026-12-09','message'=>'Fechada temporariamente'];
$changed = agce_operations_calendar('registro', '2026-12-07', 3);
verify_calendar('dois intervalos independentes', count($changed['days'][0]['intervals']) === 2);
verify_calendar('exceção supera jornada semanal', $changed['days'][1]['intervals'] === [['start'=>'10:00','end'=>'14:00']]);
verify_calendar('fechamento supera jornada semanal', $changed['days'][2]['state'] === 'closed' && $changed['days'][2]['temporary_closure']);
exit($failed ? 1 : 0);
