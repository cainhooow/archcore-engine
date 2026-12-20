<?php
/* MUNDO-161: processos simultâneos no MySQL reservam o mesmo envio uma única vez (primeira tentativa e repetição). Só no laboratório. */
require '/var/www/html/wp-load.php';
$m = static function (string $name) { $x = new ReflectionMethod(\ArchGTi\Panel2\Push::class, $name); $x->setAccessible(true); return $x; };
if (($argv[1] ?? '') === 'worker') {
    while (microtime(true) < (float) $argv[2]) usleep(500);   // todos disparam no mesmo instante
    echo $m('claim')->invoke(null, 999999001, str_repeat('a', 24)) ? '1' : '0'; exit;
}
$m('install')->invoke(null); global $wpdb; $t = $wpdb->prefix . 'archpanel2_push_log'; $fail = 0;
$race = static function (): string {
    $at = microtime(true) + 4; $p = $pipes = [];
    for ($i = 0; $i < 12; $i++) $p[$i] = proc_open([PHP_BINARY, '-d', 'memory_limit=512M', __FILE__, 'worker', (string) $at], [1 => ['pipe', 'w']], $pipes[$i]);
    $out = ''; foreach ($p as $i => $h) { $out .= trim(stream_get_contents($pipes[$i][1])); proc_close($h); } return $out;
};
$wpdb->delete($t, ['notification_id' => 999999001]);
foreach (['primeira tentativa', 'repetição após falha'] as $round => $name) {
    if ($round) $wpdb->update($t, ['status' => 'retry'], ['notification_id' => 999999001]);
    $r = $race(); $ok = strlen($r) === 12 && substr_count($r, '1') === 1; $fail += !$ok;
    echo ($ok ? 'ok   ' : 'FALHA ') . "$name: $r\n";
}
$wpdb->delete($t, ['notification_id' => 999999001]);
echo $fail ? "falhou\n" : "tudo ok\n";
