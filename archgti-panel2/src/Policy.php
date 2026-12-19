<?php
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

final class Policy {
    public const LEGACY_META = 'archpanel2_legacy';

    public static function boot(): void {
        add_filter('map_meta_cap', static fn(array $caps, string $cap): array => in_array($cap, ['edit_themes', 'edit_plugins', 'edit_files'], true) ? ['do_not_allow'] : $caps, 20, 2);
        add_filter('user_has_cap', static function (array $all, array $caps, array $args, \WP_User $user): array {
            // Acesso ao painel: equipe. Clientes e assinantes não recebem.
            if (!empty($all['edit_posts']) || !empty($all['manage_woocommerce']) || !empty($all['manage_options'])) $all['archpanel_access'] = true;
            foreach (Roles::CAPS as $c) if (!empty($all[$c])) $all['archpanel_access'] = true; // funções operacionais entram no painel só pelas telas que suas capacidades liberam
            // Legado: apenas quem foi autorizado nominalmente.
            if (!empty($all['archpanel_access']) && get_user_meta($user->ID, self::LEGACY_META, true) === '1') $all['archpanel_legacy'] = true;
            return $all;
        }, 20, 4);
    }
}
