<?php
// Laboratório: o cron precisa enxergar as mesmas telas que um pedido comum e ter executor para cada tarefa agendada pelos módulos.
$cron = ($argv[1] ?? '') === 'cron';
if ($cron) define('DOING_CRON', true);
$_SERVER['HTTP_HOST'] = 'localhost'; require '/var/www/html/wp-load.php';
$ids = ['pedidos', 'produtos', 'motoristas', 'pagamentos', 'painel', 'vitrine', 'studio'];
if (!$cron) {
    \ArchGTi\Panel2\Registry::load();
    echo json_encode(array_values(array_filter($ids, static fn($i) => (bool) \ArchGTi\Panel2\Registry::get($i))));
    exit;
}
$fail = 0; $t = static function (string $n, bool $ok) use (&$fail) { echo ($ok ? 'PASS ' : 'FAIL ') . $n . "\n"; if (!$ok) $fail++; };
$web = json_decode((string) shell_exec('php -d memory_limit=512M ' . escapeshellarg(__FILE__) . ' web'), true);
$seen = array_values(array_filter($ids, static fn($i) => (bool) \ArchGTi\Panel2\Registry::get($i)));
$t('cron registra as mesmas telas: ' . implode(',', $seen), is_array($web) && $web === $seen);
$t('tela que depende de tipo registrado no init', in_array('motoristas', $seen, true));
foreach (['ap2_cq_cron', 'archpanel2_vitrine_collection', 'archpanel2_vitrine_refresh'] as $hook) $t("executor de $hook", has_action($hook) !== false);
$t('varredura do catálogo agendada', (bool) wp_next_scheduled('ap2_cq_cron'));
echo $fail ? "FAIL $fail\n" : "tudo ok\n"; exit($fail ? 1 : 0);
