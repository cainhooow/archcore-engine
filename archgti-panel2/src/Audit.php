<?php
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

/** Trilha de auditoria: quem, o quê e quais campos. Nunca grava valores. */
final class Audit {
    public static function table(): string { global $wpdb; return $wpdb->prefix . 'archpanel2_audit'; }
    public static function install(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta('CREATE TABLE ' . self::table() . " (
            id bigint unsigned NOT NULL AUTO_INCREMENT,
            created_at datetime NOT NULL,
            user_id bigint unsigned NOT NULL,
            action varchar(60) NOT NULL,
            resource varchar(60) NOT NULL,
            object_id varchar(120) NOT NULL DEFAULT '',
            fields text NOT NULL,
            PRIMARY KEY  (id),
            KEY created_at (created_at)
        ) " . $wpdb->get_charset_collate() . ';');
    }
    public static function log(string $action, string $resource, string|int $object = '', array $fields = []): void {
        global $wpdb;
        $wpdb->insert(self::table(), [
            'created_at' => current_time('mysql', true),
            'user_id' => get_current_user_id(),
            'action' => substr($action, 0, 60),
            'resource' => substr($resource, 0, 60),
            'object_id' => substr((string) $object, 0, 120),
            'fields' => implode(', ', array_slice(array_map('strval', $fields), 0, 60)),
        ]);
    }
    public static function rows(int $page, int $per = 25, string $search = ''): array {
        global $wpdb;
        $table = self::table();
        $where = $search !== '' ? $wpdb->prepare(' WHERE resource LIKE %s OR action LIKE %s', '%' . $wpdb->esc_like($search) . '%', '%' . $wpdb->esc_like($search) . '%') : '';
        $total = (int) $wpdb->get_var("SELECT COUNT(*) FROM $table$where");
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table$where ORDER BY id DESC LIMIT %d OFFSET %d", $per, ($page - 1) * $per), ARRAY_A);
        return ['rows' => $rows ?: [], 'total' => $total];
    }
}
