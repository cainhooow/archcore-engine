<?php
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

/**
 * Avisos da equipe. Uma linha por usuário e evento: o par (usuário, chave) é único, então repetir o
 * mesmo evento não duplica. O pedido que gera o evento só enfileira; a distribuição é do Action Scheduler.
 * Nada aqui envia comunicação a clientes nem toca consentimento de marketing.
 */
final class Notifications {
    public const CATEGORIES = [
        'pedidos' => ['Pedidos e entregas', 'edit_shop_orders'], 'pagamentos' => ['Pagamentos', 'edit_shop_orders'],
        'estoque' => ['Estoque', 'edit_products'], 'clientes' => ['Clientes', 'list_users'],
        'avaliacoes' => ['Avaliações', 'moderate_comments'], 'marketing' => ['Campanhas', 'manage_woocommerce'],
        'resumo' => ['Resumo de vendas', 'view_woocommerce_reports'], 'sistema' => ['Sistema e segurança', 'manage_options'],
    ];
    private const SCHEMA = '2';
    private const PAGE = 200;

    public static function table(): string { global $wpdb; return $wpdb->prefix . 'archpanel2_notifications'; }

    public static function install(): void {
        if (get_option('archpanel2_notify_schema') === self::SCHEMA) return;
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $t = self::table();
        dbDelta("CREATE TABLE $t (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            user_id bigint(20) unsigned NOT NULL,
            event_key varchar(150) NOT NULL,
            category varchar(20) NOT NULL,
            priority tinyint(3) unsigned NOT NULL DEFAULT 2,
            title varchar(190) NOT NULL,
            body varchar(400) NOT NULL DEFAULT '',
            link varchar(190) NOT NULL DEFAULT '',
            created_at datetime NOT NULL,
            read_at datetime NULL,
            in_app tinyint(1) unsigned NOT NULL DEFAULT 1,
            PRIMARY KEY  (id),
            UNIQUE KEY user_event (user_id, event_key),
            KEY user_read (user_id, read_at),
            KEY created (created_at)
        ) {$wpdb->get_charset_collate()};");
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $t)) === $t) update_option('archpanel2_notify_schema', self::SCHEMA);
    }

    /** @param array{category:string,priority?:int,title:string,body?:string,link?:string,stock?:int,summary?:string} $event */
    public static function emit(string $key, array $event): void {
        if (!isset(self::CATEGORIES[$event['category'] ?? ''])) return;
        if (!Modules::enabled('notifications')) return; // desativado: novos avisos param; histórico e consulta continuam
        if (function_exists('as_enqueue_async_action')) as_enqueue_async_action('archpanel2_notify', [$key, $event], 'archpanel2'); // sem "unique": ele ignora os argumentos; a chave única do banco deduplica
        else self::deliver($key, $event);
    }

    public static function deliver(string $key, array $event): void {
        global $wpdb;
        self::install();
        [$label, $cap] = self::CATEGORIES[$event['category']];
        // A capacidade do painel é calculada em tempo real (não fica no perfil): percorre a equipe inteira, em páginas por ID, e confere um a um.
        for ($page = 1; ; $page++) {
            $users = get_users(['role__not_in' => ['customer', 'subscriber'], 'fields' => 'ID', 'number' => self::PAGE, 'paged' => $page, 'orderby' => 'ID', 'order' => 'ASC']);
            foreach ($users as $id) {
                $id = (int) $id;
                if (!user_can($id, 'archpanel_access') || !user_can($id, $cap) || !self::wants($id, $event)) continue;
                // A linha existe mesmo com o painel desligado: é dela que o aviso no aparelho lê o texto. A coluna in_app decide se aparece na central.
                $inserted = $wpdb->query($wpdb->prepare(
                    'INSERT IGNORE INTO ' . self::table() . ' (user_id,event_key,category,priority,title,body,link,created_at,in_app) VALUES (%d,%s,%s,%d,%s,%s,%s,%s,%d)',
                    $id, mb_substr($key, 0, 150), $event['category'], $event['priority'] ?? 2, mb_substr(wp_strip_all_tags($event['title']), 0, 190),
                    mb_substr(wp_strip_all_tags($event['body'] ?? ''), 0, 400), mb_substr($event['link'] ?? '', 0, 190), current_time('mysql', true), self::preferences($id)['in_app'] ? 1 : 0
                ));
                if ($inserted) do_action('archpanel2/notification_created', $id, (int) $wpdb->insert_id, $event);
            }
            if (count($users) < self::PAGE) break;
        }
    }

    public static function preferences(int $user): array {
        $saved = get_user_meta($user, 'archpanel2_notify', true);
        return (is_array($saved) ? $saved : []) + [
            'in_app' => true, 'push' => true, 'muted' => [], 'min_priority' => 1, 'quiet' => false, 'quiet_from' => '22:00', 'quiet_to' => '07:00',
            'low_stock' => (int) get_option('woocommerce_notify_low_stock_amount', 2), 'summary' => 'diario',
        ];
    }

    private static function wants(int $user, array $event): bool {
        $p = self::preferences($user);
        if ((!$p['in_app'] && !$p['push']) || in_array($event['category'], $p['muted'], true) || ($event['priority'] ?? 2) < $p['min_priority']) return false;
        if (isset($event['stock']) && $event['stock'] > 0 && $event['stock'] > $p['low_stock']) return false;
        return !isset($event['summary']) || $event['summary'] === $p['summary'];
    }

    /** Horário de silêncio vale para o aviso no aparelho; o histórico no painel continua completo. */
    public static function quiet(int $user, ?string $now = null): bool {
        $p = self::preferences($user);
        if (!$p['quiet']) return false;
        $now ??= wp_date('H:i');
        return $p['quiet_from'] <= $p['quiet_to'] ? ($now >= $p['quiet_from'] && $now < $p['quiet_to']) : ($now >= $p['quiet_from'] || $now < $p['quiet_to']);
    }

    private static function visible(int $user): array {
        return array_keys(array_filter(self::CATEGORIES, static fn($c) => user_can($user, $c[1])));
    }

    /** Permissão é conferida de novo na leitura: quem perdeu o acesso deixa de ver o histórico daquela categoria. */
    public static function list(\WP_REST_Request $r): array {
        global $wpdb;
        self::install();
        if (function_exists('as_has_scheduled_action') && !as_has_scheduled_action('archpanel2_daily'))
            as_schedule_recurring_action((new \DateTimeImmutable('tomorrow 08:00', wp_timezone()))->getTimestamp(), DAY_IN_SECONDS, 'archpanel2_daily', [], 'archpanel2');
        $user = get_current_user_id();
        $allowed = self::visible($user);
        $categories = array_map(static fn($k) => ['value' => $k, 'label' => self::CATEGORIES[$k][0]], $allowed);
        if (!$allowed) return ['items' => [], 'unread' => 0, 'total' => 0, 'page' => 1, 'categories' => []];
        $in = implode(',', array_fill(0, count($allowed), '%s'));
        $t = self::table();
        $unread = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE user_id=%d AND in_app=1 AND read_at IS NULL AND category IN ($in)", $user, ...$allowed));
        $where = "user_id=%d AND in_app=1 AND category IN ($in)";
        $args = [$user, ...$allowed];
        if ($r->get_param('unread')) $where .= ' AND read_at IS NULL';
        if (in_array($r->get_param('category'), $allowed, true)) { $where .= ' AND category=%s'; $args[] = $r->get_param('category'); }
        if ((int) $r->get_param('priority') > 1) { $where .= ' AND priority>=%d'; $args[] = (int) $r->get_param('priority'); }
        $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $t WHERE $where", ...$args));
        $page = max(1, (int) $r->get_param('page'));
        $per = min(30, max(1, (int) ($r->get_param('per_page') ?: 20)));
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id,category,priority,title,body,link,created_at,read_at FROM $t WHERE $where ORDER BY id DESC LIMIT %d OFFSET %d", ...[...$args, $per, ($page - 1) * $per]), ARRAY_A);
        $items = array_map(static fn($n) => ['id' => (int) $n['id'], 'category' => $n['category'], 'priority' => (int) $n['priority'], 'title' => $n['title'], 'body' => $n['body'], 'link' => $n['link'], 'created' => mysql_to_rfc3339($n['created_at']) . 'Z', 'read' => $n['read_at'] !== null], (array) $rows);
        return ['items' => $items, 'unread' => $unread, 'total' => $total, 'page' => $page, 'categories' => $categories];
    }

    public static function read(\WP_REST_Request $r): array|\WP_Error {
        global $wpdb;
        self::install();
        $body = (array) $r->get_json_params();
        $t = self::table();
        $now = current_time('mysql', true);
        // Ler só vale para o que aparece na central: uma linha oculta continua pendente para o aviso no aparelho.
        if (!empty($body['all'])) {
            $wpdb->query($wpdb->prepare("UPDATE $t SET read_at=%s WHERE user_id=%d AND in_app=1 AND read_at IS NULL", $now, get_current_user_id()));
        } else {
            $id = (int) ($body['id'] ?? 0);
            if ($id < 1) return \archpanel2_error('Aviso inválido.', 422);
            $value = ($body['read'] ?? true) ? $wpdb->prepare('%s', $now) : 'NULL';
            $wpdb->query($wpdb->prepare("UPDATE $t SET read_at=$value WHERE id=%d AND user_id=%d AND in_app=1", $id, get_current_user_id()));
        }
        return ['ok' => true];
    }

    public static function readPreferences(): array {
        $allowed = self::visible(get_current_user_id());
        return ['values' => self::preferences(get_current_user_id()), 'categories' => array_map(static fn($k) => ['value' => $k, 'label' => self::CATEGORIES[$k][0]], $allowed)];
    }

    public static function savePreferences(\WP_REST_Request $r): array|\WP_Error {
        $b = (array) $r->get_json_params();
        $time = static fn($v) => is_string($v) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v);
        if (!is_array($b['muted'] ?? null) || array_diff($b['muted'], array_keys(self::CATEGORIES)) || !in_array($b['summary'] ?? '', ['diario', 'semanal', 'nunca'], true)
            || !in_array((int) ($b['min_priority'] ?? 0), [1, 2, 3], true) || !$time($b['quiet_from'] ?? null) || !$time($b['quiet_to'] ?? null)
            || !is_numeric($b['low_stock'] ?? null) || $b['low_stock'] < 0 || $b['low_stock'] > 20) return \archpanel2_error('Preferências inválidas.', 422);
        update_user_meta(get_current_user_id(), 'archpanel2_notify', [
            'in_app' => !empty($b['in_app']), 'push' => (bool) ($b['push'] ?? self::preferences(get_current_user_id())['push']), 'muted' => array_values(array_unique($b['muted'])), 'min_priority' => (int) $b['min_priority'], 'quiet' => !empty($b['quiet']),
            'quiet_from' => $b['quiet_from'], 'quiet_to' => $b['quiet_to'], 'low_stock' => (int) $b['low_stock'], 'summary' => $b['summary'],
        ]);
        return self::readPreferences();
    }

    public static function purge(): void {
        global $wpdb;
        self::install();
        $days = max(7, min(365, (int) get_option('archpanel2_notify_retention', 90)));
        $wpdb->query($wpdb->prepare('DELETE FROM ' . self::table() . ' WHERE created_at < %s LIMIT 5000', gmdate('Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS)));
        Push::purge($days);
    }
}
