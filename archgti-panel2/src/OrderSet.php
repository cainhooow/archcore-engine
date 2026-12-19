<?php
/**
 * MUNDO-209/210/218: conjuntos de pedidos completos. Telas operacionais nunca cortam os N pedidos mais novos antes de filtrar por dia, modalidade ou situação.
 */
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

final class OrderSet {
    private const PAGE = 200;

    /** Todos os IDs que atendem aos argumentos, em paginação estável. @return int[] */
    public static function ids(array $args): array {
        unset($args['limit'], $args['paged']); $out = [];
        for ($page = 1; ; $page++) {
            $batch = wc_get_orders(['limit' => self::PAGE, 'paged' => $page, 'orderby' => 'ID', 'order' => 'DESC', 'return' => 'ids'] + $args + ['type' => 'shop_order']);
            $before = count($out); foreach ($batch as $id) $out[(int) $id] = (int) $id;
            if (count($batch) < self::PAGE || count($out) === $before) return array_values($out);
        }
    }
    /** IDs com o metadado (opcionalmente com valor entre $from e $to), direto na tabela ativa: o filtro por valor do wc_get_orders é ignorado no armazenamento CPT. @return int[] */
    public static function withMeta(string $key, ?string $from = null, ?string $to = null): array {
        global $wpdb;
        $hpos = class_exists('\\Automattic\\WooCommerce\\Utilities\\OrderUtil') && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
        [$table, $col] = $hpos ? [$wpdb->prefix . 'wc_orders_meta', 'order_id'] : [$wpdb->postmeta, 'post_id'];
        $sql = $wpdb->prepare("SELECT DISTINCT $col FROM $table WHERE meta_key=%s", $key);
        if ($from !== null) $sql .= $wpdb->prepare(' AND meta_value BETWEEN %s AND %s', $from, $to ?? $from);
        return array_map('intval', (array) $wpdb->get_col($sql));
    }
    /** IDs de pedidos entregues pela própria loja ou retirados (itens de frete valem igual em HPOS e CPT): transportadoras nem são carregadas. @return int[] */
    public static function local(): array {
        global $wpdb;
        return array_map('intval', (array) $wpdb->get_col("SELECT DISTINCT i.order_id FROM {$wpdb->prefix}woocommerce_order_items i JOIN {$wpdb->prefix}woocommerce_order_itemmeta m ON m.order_item_id=i.order_item_id AND m.meta_key='method_id' WHERE i.order_item_type='shipping' AND (m.meta_value LIKE '%pickup%' OR m.meta_value LIKE '%motorista%' OR m.meta_value LIKE '%delirevey%')"));
    }
    /** Agenda e listas operacionais: todo pedido em aberto, todo pedido com data marcada e os concluídos recentes. @return int[] */
    public static function operational(array $dateKeys, int $recentDays): array {
        $ids = self::ids(['status' => ['processing', 'on-hold']]);
        foreach ($dateKeys as $k) $ids = array_merge($ids, self::withMeta($k));
        $ids = array_merge($ids, self::ids(['status' => ['completed'], 'date_created' => '>' . (time() - $recentDays * DAY_IN_SECONDS)]));
        $ids = array_values(array_intersect(array_unique($ids), self::local())); rsort($ids);
        return $ids;
    }
}
