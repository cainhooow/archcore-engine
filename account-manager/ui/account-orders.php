<?php
/** Histórico consultado no servidor e sempre limitado ao usuário autenticado. */
defined('ABSPATH') || exit;
if (!is_user_logged_in()) {
    echo '<p>Entre na sua conta para consultar os pedidos.</p>';
    return;
}
$current_page = isset($_GET['cas_order_page']) && is_scalar($_GET['cas_order_page']) ? max(1, absint($_GET['cas_order_page'])) : max(1, absint($atts['page'] ?? 1));
$orders = array();
$total_pages = 0;
$orders_error = false;
try {
    if (!function_exists('wc_get_orders')) {
        throw new RuntimeException('WooCommerce indisponível');
    }
    $result = wc_get_orders(array(
        'customer_id' => get_current_user_id(),
        'limit' => 5,
        'page' => $current_page,
        'paginate' => true,
        'orderby' => 'date',
        'order' => 'DESC',
    ));
    $orders = $result->orders;
    $total_pages = (int) $result->max_num_pages;
} catch (Throwable $error) {
    $orders_error = true;
    // A falha continua observável, sem registrar conteúdo de consultas ou dados pessoais.
    if (function_exists('wc_get_logger')) {
        wc_get_logger()->error('Não foi possível consultar o histórico da conta: ' . get_class($error), array('source' => 'cas-account'));
    }
}
?>
<section class="cas-card cas-history" aria-labelledby="cas-orders-title">
    <div class="cas-history-heading">
        <h2 id="cas-orders-title">Seus pedidos</h2>
        <span>Acompanhe suas compras</span>
    </div>
    <?php if ($orders_error): ?>
        <div class="cas-empty" role="alert">
            <h3>Não foi possível carregar seus pedidos</h3>
            <p>Tente novamente em alguns instantes.</p>
            <a class="cas-text-link" href="<?php echo esc_url(remove_query_arg('cas_order_page')); ?>">Tentar novamente <svg aria-hidden="true" focusable="false" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M6 18 18 6M6 6h12v12"/></svg></a>
        </div>
    <?php elseif (empty($orders)): ?>
        <div class="cas-empty" role="status">
            <span class="cas-empty-icon"><svg aria-hidden="true" focusable="false" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M6 18 18 6M6 6h12v12"/></svg></span>
            <h3><?php echo $current_page > 1 ? 'Nenhum pedido nesta página' : 'Sua próxima escolha começa aqui'; ?></h3>
            <p><?php echo $current_page > 1 ? 'Volte ao início para ver seus pedidos.' : 'Você ainda não fez nenhum pedido. Quando fizer, todos os detalhes estarão aqui.'; ?></p>
            <a class="cas-text-link" href="<?php echo esc_url($current_page > 1 ? remove_query_arg('cas_order_page') : wc_get_page_permalink('shop')); ?>"><?php echo $current_page > 1 ? 'Voltar aos pedidos' : 'Explorar produtos'; ?> <svg aria-hidden="true" focusable="false" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M6 18 18 6M6 6h12v12"/></svg></a>
        </div>
    <?php else: ?>
        <div class="cas-orders-wrapper">
            <table class="cas-orders">
                <caption class="cas-sr-only">Histórico dos seus pedidos</caption>
                <thead><tr><th scope="col">Número</th><th scope="col">Data</th><th scope="col">Status</th><th scope="col">Total</th><th scope="col"><span class="cas-sr-only">Detalhes</span></th></tr></thead>
                <tbody>
                <?php foreach ($orders as $order):
                    $created = $order->get_date_created(); ?>
                    <tr>
                        <td data-label="Número"><a class="cas-order-number" href="<?php echo esc_url($order->get_view_order_url()); ?>">#<?php echo esc_html($order->get_order_number()); ?></a></td>
                        <td data-label="Data"><?php echo esc_html($created ? wc_format_datetime($created, 'd/m/Y') : '—'); ?></td>
                        <td data-label="Status"><span class="cas-order-status"><?php echo esc_html(wc_get_order_status_name($order->get_status())); ?></span></td>
                        <td data-label="Total"><?php echo wp_kses_post($order->get_formatted_order_total()); ?></td>
                        <td class="cas-order-details"><div class="cas-order-actions"><a href="<?php echo esc_url($order->get_view_order_url()); ?>" aria-label="<?php echo esc_attr('Ver detalhes do pedido ' . $order->get_order_number()); ?>">Ver pedido <svg aria-hidden="true" focusable="false" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M6 18 18 6M6 6h12v12"/></svg></a>
                        <?php foreach (wc_get_account_orders_actions($order) as $action_key => $action): if ($action_key === 'view') continue; ?>
                            <a href="<?php echo esc_url($action['url']); ?>" aria-label="<?php echo esc_attr($action['name'] . ' pedido ' . $order->get_order_number()); ?>"><?php echo esc_html($action['name']); ?></a>
                        <?php endforeach; ?></div></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
    <?php if ($total_pages > 1): ?>
        <nav class="cas-pagination" aria-label="Páginas de pedidos">
            <?php if ($current_page > 1): ?><a href="<?php echo esc_url(add_query_arg('cas_order_page', $current_page - 1)); ?>">← Anterior</a><?php endif; ?>
            <span aria-current="page"><?php echo esc_html(sprintf('Página %d de %d', $current_page, $total_pages)); ?></span>
            <?php if ($current_page < $total_pages): ?><a href="<?php echo esc_url(add_query_arg('cas_order_page', $current_page + 1)); ?>">Próxima →</a><?php endif; ?>
        </nav>
    <?php endif; ?>
</section>
