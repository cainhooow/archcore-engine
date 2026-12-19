<?php
namespace ArchGTi\Panel2;
defined('ABSPATH') || exit;

final class PostRevisions {
    private static function parentPost(\WP_REST_Request $r): \WP_Post|\WP_Error {
        $post = get_post((int) $r['item']);
        $type = ['paginas' => 'page', 'posts' => 'post', 'padroes-sincronizados' => 'wp_block', 'menus-de-blocos' => 'wp_navigation'][$r['screen']] ?? '';
        if (!$post || $post->post_type !== $type) return \archpanel2_error('Conteúdo não encontrado.', 404);
        if (!current_user_can(get_post_type_object($type)->cap->edit_posts) || !current_user_can('edit_post', $post->ID))
            return \archpanel2_error('Você não pode editar este conteúdo.', 403);
        return $post;
    }

    private static function fields(\WP_Post $post): array {
        return ['title' => $post->post_title, 'excerpt' => $post->post_excerpt, 'content' => $post->post_content];
    }

    private static function version(\WP_Post $post): string {
        $meta = [];
        foreach (wp_post_revision_meta_keys($post->post_type) as $key) $meta[$key] = get_post_meta($post->ID, $key);
        return hash('sha256', serialize([self::fields($post), $post->post_status, $meta]));
    }

    private static function selected(int $id, \WP_Post $parent): \WP_Post|\WP_Error {
        $revision = $id > 0 ? wp_get_post_revision($id) : null;
        return $revision && (int) $revision->post_parent === (int) $parent->ID ? $revision : \archpanel2_error('Revisão não encontrada.', 404);
    }

    private static function restorable(\WP_Post $post): bool {
        return wp_revisions_enabled($post) && !in_array($post->post_status, ['trash','auto-draft'], true)
            && get_post_meta($post->ID, '_elementor_edit_mode', true) !== 'builder';
    }

    public static function read(\WP_REST_Request $r): array|\WP_Error {
        $post = self::parentPost($r);
        if (is_wp_error($post)) return $post;
        $page = max(1, min(100000, (int) $r->get_param('page')));
        $query = new \WP_Query(['post_type' => 'revision', 'post_parent' => $post->ID, 'post_status' => 'inherit',
            'posts_per_page' => 20, 'paged' => $page, 'orderby' => 'ID', 'order' => 'DESC', 'update_post_term_cache' => false]);
        $result = ['items' => [], 'pages' => (int) $query->max_num_pages, 'version' => self::version($post), 'restorable' => self::restorable($post)];
        foreach ($query->posts as $revision) {
            $user = get_userdata((int) $revision->post_author);
            $result['items'][] = ['id' => $revision->ID, 'date' => get_the_date('d/m/Y H:i:s', $revision),
                'author' => $user ? $user->display_name : 'Usuário removido', 'autosave' => (bool) wp_is_post_autosave($revision)];
        }
        if ($r->get_param('revision')) {
            $revision = self::selected((int) $r->get_param('revision'), $post);
            if (is_wp_error($revision)) return $revision;
            $result['selectedVersion'] = self::version($revision);
            $result['current'] = self::fields($post);
            $result['selected'] = self::fields($revision);
        }
        return $result;
    }

    public static function restore(\WP_REST_Request $r): array|\WP_Error {
        $post = self::parentPost($r);
        if (is_wp_error($post)) return $post;
        $body = (array) $r->get_json_params();
        if (($body['confirm'] ?? null) !== true) return \archpanel2_error('Confirme a restauração.', 428);
        if (!self::restorable($post)) return \archpanel2_error('A restauração está indisponível para este conteúdo.', 409);
        require_once ABSPATH . 'wp-admin/includes/post.php';
        if (wp_check_post_lock($post->ID) || !hash_equals(self::version($post), (string) ($body['version'] ?? '')))
            return \archpanel2_error('O conteúdo está em edição ou mudou. Reabra a comparação.', 409);
        $revision = self::selected((int) ($body['revision'] ?? 0), $post);
        if (is_wp_error($revision)) return $revision;
        if (!hash_equals(self::version($revision), (string) ($body['selectedVersion'] ?? '')))
            return \archpanel2_error('A revisão mudou. Reabra a comparação.', 409);
        // Uma política de retenção finita pode excluir a única cópia anterior ao restaurar.
        if (wp_revisions_to_keep($post) === 1) return \archpanel2_error('A retenção de uma única revisão impede a recuperação da versão atual.', 409);
        wp_save_post_revision($post->ID);
        $latest = wp_get_latest_revision_id_and_total_count($post->ID);
        $latestId = is_wp_error($latest) ? 0 : (int) ($latest['latest_id'] ?? 0);
        $backup = $latestId ? wp_get_post_revision($latestId) : null;
        if (!$backup || self::fields($backup) !== self::fields($post))
            return \archpanel2_error('Não foi possível confirmar a revisão do conteúdo atual.', 409);
        $restored = wp_restore_post_revision($revision->ID);
        if (!$restored || is_wp_error($restored)) return \archpanel2_error('Não foi possível restaurar a revisão.', 409);
        Audit::log('restaurar-revisao', $r['screen'], (string) $post->ID, ['revision-' . $revision->ID]);
        return ['ok' => true];
    }
}
