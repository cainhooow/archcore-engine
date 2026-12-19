<?php
/**
 * Indicadores por campanha, somente com o que há prova. "Aceita" é aceite do provedor, não entrega. Devoluções e
 * reclamações são as registradas. Abertura e clique não são medidos. Receita: pedidos com pagamento confirmado (livro de
 * compras) cuja origem, gravada pelo WooCommerce, é o link desta campanha.
 */

defined('ABSPATH') || exit;

/** @return array contagens sem dados pessoais; revenue é null quando não se aplica (ensaio ou não aprovada) */
function agme_campaign_indicators($row)
{
    global $wpdb;
    $like = 'camp:' . (int) $row['id'] . ':%';
    $m = (array) $wpdb->get_row($wpdb->prepare("SELECT COUNT(*) total, SUM(status='accepted') accepted, SUM(status IN ('queued','retry','sending')) pending, SUM(status='failed') failed, SUM(status='ambiguous') ambiguous, SUM(status='suppressed') suppressed, SUM(status IN ('held','cancelled')) not_sent, SUM(feedback='bounce') bounce, SUM(feedback='soft_bounce') soft_bounce, SUM(feedback='complaint') complaint, SUM(unsubscribed_at IS NOT NULL) unsubscribed FROM " . agme_table('messages') . ' WHERE idempotency_key LIKE %s', $like), ARRAY_A);
    $out = array_map('intval', $m) + ['orders' => null, 'revenue' => null, 'shared_slug' => false];
    $slug = (string) (((array) json_decode((string) $row['doc'], true))['campaign'] ?? '');
    if (empty($row['live']) || '' === $slug || !function_exists('wc_get_order')) return $out;
    $out['orders'] = 0;
    $out['revenue'] = 0.0;
    foreach ((array) $wpdb->get_results($wpdb->prepare('SELECT order_id,total FROM ' . agme_table('orders') . ' WHERE paid_at>=%s ORDER BY paid_at LIMIT 2000', $row['scheduled_at']), ARRAY_A) as $paid) {
        $order = wc_get_order((int) $paid['order_id']);
        if (!$order || 'archgti' !== $order->get_meta('_wc_order_attribution_utm_source') || rawurldecode((string) $order->get_meta('_wc_order_attribution_utm_campaign')) !== $slug) continue;
        $out['orders']++;
        $out['revenue'] += (float) $paid['total'];
    }
    foreach ((array) $wpdb->get_col($wpdb->prepare('SELECT doc FROM ' . agme_table('campaigns') . " WHERE id<>%d AND live=1 AND doc<>''", $row['id'])) as $doc) {
        if ((((array) json_decode($doc, true))['campaign'] ?? '') === $slug) $out['shared_slug'] = true;
    }
    return $out;
}

function agme_campaign_indicators_view($row)
{
    $i = agme_campaign_indicators($row);
    if (!$i['total']) return;
    $rate = static function ($n) use ($i) { return $i['accepted'] ? ' (' . number_format_i18n(100 * $n / $i['accepted'], 1) . '% das aceitas)' : ''; };
    $lines = [
        'Mensagens criadas' => $i['total'], 'Aceitas pelo provedor' => $i['accepted'], 'Aguardando' => $i['pending'], 'Falharam' => $i['failed'], 'Envio não confirmado' => $i['ambiguous'],
        'Bloqueadas por falta de autorização' => $i['suppressed'], 'Retidas ou canceladas' => $i['not_sent'],
        'Devoluções definitivas registradas' => $i['bounce'] . $rate($i['bounce']), 'Devoluções temporárias registradas' => $i['soft_bounce'] . $rate($i['soft_bounce']),
        'Reclamações registradas' => $i['complaint'] . $rate($i['complaint']), 'Descadastros pelo link desta campanha' => $i['unsubscribed'] . $rate($i['unsubscribed']),
    ];
    if (null !== $i['revenue']) $lines += ['Pedidos pagos atribuídos' => $i['orders'], 'Receita paga atribuída' => 'R$ ' . number_format_i18n($i['revenue'], 2)];
    echo '<h3>Indicadores' . (empty($row['live']) ? ' do ensaio (não representam clientes)' : '') . '</h3><ul>';
    foreach ($lines as $label => $value) echo '<li>' . esc_html($label . ': ' . $value) . '</li>';
    echo '</ul><p><small>Aceite não comprova entrega. Devoluções e reclamações aparecem só quando o aviso é registrado. Abertura e clique não são medidos.'
        . (null !== $i['revenue'] ? ' Receita: pedidos com pagamento confirmado cuja última origem registrada é o link desta campanha.' : ' Ensaios não têm receita atribuída.')
        . ($i['shared_slug'] ? ' Outra campanha usa o mesmo identificador: a receita não pode ser separada entre elas.' : '') . '</small></p>';
}
