<?php
/**
 * MUNDO-235 · reconciliação histórica de vagas de retirada. Padrão: simulação (nada muda).
 *   wp eval-file pickup-reconcile.php                 lista vagas presas em pedidos sem pagamento elegível
 *   wp eval-file pickup-reconcile.php apply <pasta>   grava cópia das linhas e libera
 *   wp eval-file pickup-reconcile.php restore <json>  devolve as linhas da cópia
 */
defined('ABSPATH') || exit;
use ArchGTi\Panel2\Pickup as P;
global $wpdb; $mode = $args[0] ?? 'dry-run'; $t = P::table();
if ($mode === 'restore') {
    $d = json_decode((string) file_get_contents((string) ($args[1] ?? '')), true); if (!is_array($d)) { echo "cópia inválida\n"; exit(1); }
    foreach ($d['rows'] as $r) $wpdb->replace($t, $r['row']);
    foreach ($d['rows'] as $r) if (($o = wc_get_order((int) $r['row']['order_id'])) && $r['meta'] !== null) { $o->update_meta_data(P::META, $r['meta']); $o->save_meta_data(); }
    echo 'restauradas ' . count($d['rows']) . "\n"; return;
}
$stuck = [];
foreach ((array) $wpdb->get_results("SELECT * FROM $t", ARRAY_A) as $row) {
    $o = wc_get_order((int) $row['order_id']); $status = $o ? $o->get_status() : 'ausente';
    if ($o && !in_array($status, ['failed', 'cancelled', 'refunded', 'trash'], true)) continue;
    $stuck[] = ['row' => $row, 'status' => $status, 'meta' => $o ? (P::booking($o) ?: null) : null];
}
foreach ($stuck as $s) echo "pedido {$s['row']['order_id']} · {$s['status']} · {$s['row']['day']} {$s['row']['slot']}\n";
echo count($stuck) . " vaga(s) presa(s)\n";
if ($mode !== 'apply' || !$stuck) return;
$dir = rtrim((string) ($args[1] ?? ''), '/'); if ($dir === '' || !is_dir($dir) || str_starts_with(realpath($dir), realpath(ABSPATH))) { echo "informe uma pasta de cópia fora do site\n"; exit(1); }
$file = $dir . '/pickup-reconcile-' . gmdate('Ymd\THis\Z') . '.json'; umask(077);
if (!file_put_contents($file, wp_json_encode(['rows' => $stuck]))) { echo "não foi possível gravar a cópia\n"; exit(1); }
foreach ($stuck as $s) P::invalidate((int) $s['row']['order_id'], $s['status'] === 'ausente' ? 'trash' : $s['status']);
echo "liberadas; cópia em $file\n";
