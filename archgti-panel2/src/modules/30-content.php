<?php
/** Conteúdo, mídia, comentários, menus e usuários da equipe, pelas APIs nativas do WordPress. */
defined('ABSPATH') || exit;

function ap2_external_editor(int $id): string {
    if (get_post_meta($id, '_elementor_edit_mode', true) === 'builder') return 'Elementor';
    $post = get_post($id);
    return $post && has_blocks($post->post_content) ? 'Gutenberg' : '';
}

function ap2_post_resource(string $screen, string $type, string $label, string $singular, int $order): void {
    $object = static fn() => get_post_type_object($type);
    $caps = $type === 'page'
        ? ['list' => 'edit_pages', 'create' => 'edit_pages', 'update' => 'edit_pages', 'delete' => 'delete_pages']
        : ['list' => 'edit_posts', 'create' => 'edit_posts', 'update' => 'edit_posts', 'delete' => 'delete_posts'];
    $publish = $type === 'page' ? 'publish_pages' : 'publish_posts';
    $find = static function (string $id) use ($type) {
        $post = get_post((int) $id);
        return $post && $post->post_type === $type ? $post : archpanel2_error('Conteúdo não encontrado.', 404);
    };
    $fields = static function (?string $id) use ($type): array {
        $builder = $id ? ap2_external_editor((int) $id) : '';
        $fields = [
            ['key' => 'title', 'label' => 'Título', 'type' => 'text', 'required' => true, 'max' => 200],
            ['key' => 'slug', 'label' => 'Endereço (slug)', 'type' => 'text', 'max' => 150],
            ['key' => 'status', 'label' => 'Situação', 'type' => 'select', 'options' => archpanel2_options(['draft' => 'Rascunho', 'pending' => 'Aguardando revisão', 'publish' => 'Publicado', 'private' => 'Privado'])],
            $builder ? ['key' => 'content', 'label' => 'Conteúdo', 'type' => 'readonly', 'help' => "Esta página usa o {$builder}. Edite o conteúdo pelo botão “Abrir no {$builder}” para não perder o layout."]
                     : ['key' => 'content', 'label' => 'Conteúdo (aceita HTML simples)', 'type' => 'html'],
            ['key' => 'password', 'label' => 'Senha para ver (vazio: sem senha)', 'type' => 'text', 'max' => 100, 'help' => 'Não vale para conteúdo privado.'],
            ['key' => 'excerpt', 'label' => 'Resumo', 'type' => 'textarea'],
            ['key' => 'image', 'label' => 'Imagem destacada', 'type' => 'media'],
        ];
        if ($type === 'post') {
            $fields[] = ['key' => 'categories', 'label' => 'Categorias', 'type' => 'multiselect', 'options' => ap2_terms_options_any('category')];
            $fields[] = ['key' => 'tags', 'label' => 'Tags', 'type' => 'multiselect', 'options' => ap2_terms_options_any('post_tag')];
        }
        return $fields;
    };
    $save = static function (array $data, int $id = 0) use ($type, $publish) {
        $post = ['post_type' => $type];
        if ($id) $post['ID'] = $id;
        if (array_key_exists('password', $data)) {
            // Senha e “privado” não se combinam no WordPress; e trocar a senha de algo publicado é publicar de novo.
            $status = $data['status'] ?? ($id ? get_post_status($id) : 'draft');
            if ($data['password'] !== '' && $status === 'private') return archpanel2_error('Conteúdo privado não usa senha. Mude a situação primeiro.', 422);
            $changed = (string) $data['password'] !== ($id ? (string) get_post_field('post_password', $id, 'raw') : '');
            if ($changed && in_array($status, ['publish', 'private', 'future'], true) && !current_user_can($publish)) return archpanel2_error('Você não pode mudar a senha de conteúdo publicado.', 403);
            $post['post_password'] = (string) $data['password'];
        }
        foreach (['title' => 'post_title', 'slug' => 'post_name', 'status' => 'post_status', 'content' => 'post_content', 'excerpt' => 'post_excerpt'] as $key => $column) if (array_key_exists($key, $data)) $post[$column] = $data[$key];
        if (isset($data['status']) && in_array($data['status'], ['publish', 'private'], true) && !current_user_can($publish)) return archpanel2_error('Você não pode publicar.', 403);
        $result = $id ? wp_update_post(wp_slash($post), true) : wp_insert_post(wp_slash($post + ['post_status' => 'draft']), true);
        if (is_wp_error($result)) return archpanel2_error($result->get_error_message());
        if (array_key_exists('image', $data)) $data['image'] ? set_post_thumbnail($result, $data['image']) : delete_post_thumbnail($result);
        if (isset($data['categories'])) wp_set_object_terms($result, array_map('intval', $data['categories']), 'category');
        if (isset($data['tags'])) wp_set_object_terms($result, array_map('intval', $data['tags']), 'post_tag');
        return (int) $result;
    };
    $statuses = ['publish' => 'Publicado', 'draft' => 'Rascunho', 'pending' => 'Em revisão', 'private' => 'Privado', 'future' => 'Agendado', 'trash' => 'Lixeira'];
    archpanel2_resource([
        'id' => $screen, 'label' => $label, 'singular' => $singular, 'module' => 'Conteúdo', 'icon' => 'page', 'order' => $order, 'caps' => $caps,
        'object_cap' => static fn(string $verb, string $id) => !get_post((int) $id) || current_user_can($verb === 'delete' ? 'delete_post' : 'edit_post', (int) $id),
        'columns' => [['key' => 'title', 'label' => 'Título'], ['key' => 'editor', 'label' => 'Editor'], ['key' => 'date', 'label' => 'Atualizado'], ['key' => 'status', 'label' => 'Situação', 'type' => 'status']],
        'filters' => [['key' => 'status', 'label' => 'Situação', 'options' => archpanel2_options($statuses)]],
        'list' => static function (array $q) use ($type, $statuses): array {
            $args = ['post_type' => $type, 'post_status' => $q['filters']['status'] ?? ['publish', 'draft', 'pending', 'private', 'future'], 'posts_per_page' => $q['per_page'], 'paged' => $q['page'], 's' => $q['search'], 'orderby' => 'modified', 'perm' => 'editable'];
            if (!current_user_can($type === 'page' ? 'edit_others_pages' : 'edit_others_posts')) $args['author'] = get_current_user_id();
            $query = new WP_Query($args);
            return ['total' => (int) $query->found_posts, 'items' => array_map(static fn($p) => ['id' => (string) $p->ID, 'title' => $p->post_title ?: '(sem título)', 'editor' => ap2_external_editor($p->ID) ?: 'ArchPanel',
                'date' => mysql2date('d/m/Y H:i', $p->post_modified), 'status' => $statuses[$p->post_status] ?? $p->post_status], $query->posts)];
        },
        'fields' => $fields, 'defaults' => ['status' => 'draft'],
        'get' => static function (string $id) use ($find, $type) {
            $p = $find($id);
            if (is_wp_error($p)) return $p;
            $builder = ap2_external_editor($p->ID);
            $values = ['title' => $p->post_title, 'slug' => $p->post_name, 'status' => $p->post_status, 'content' => $p->post_content, 'excerpt' => $p->post_excerpt, 'image' => (int) get_post_thumbnail_id($p),
                'password' => $p->post_password, '_title' => $p->post_title ?: '(sem título)', '_status' => $p->post_status, '_links' => []];
            $menus = ap2_menus_linking($p->ID, $type);
            if ($menus) $values['_panels'] = [['type' => 'stats', 'items' => [['label' => 'Nos menus', 'value' => implode(', ', $menus)]]]];
            if ($builder) $values['content'] = wp_trim_words(wp_strip_all_tags($p->post_content), 60);
            if ($type === 'post') {
                $values['categories'] = array_map('strval', wp_get_post_categories($p->ID));
                $values['tags'] = array_map('strval', wp_get_post_tags($p->ID, ['fields' => 'ids']));
            }
            if ($p->post_status === 'publish') $values['_links'][] = ['label' => 'Ver no site', 'url' => get_permalink($p), 'external' => true];
            $values['_links'][] = $builder === 'Elementor' ? ['label' => 'Abrir no Elementor', 'legacy' => 'post.php?post=' . $p->ID . '&action=elementor']
                : ['label' => $builder === 'Gutenberg' ? 'Abrir no Gutenberg' : 'Abrir no editor de blocos', 'legacy' => 'post.php?post=' . $p->ID . '&action=edit'];
            return $values;
        },
        'create' => static fn(array $data) => $save($data),
        'update' => static function (string $id, array $data) use ($find, $save) {
            $p = $find($id);
            if (is_wp_error($p)) return $p;
            $result = $save($data, $p->ID);
            return is_wp_error($result) ? $result : true;
        },
        'delete' => static function (string $id) use ($find) {
            $p = $find($id);
            if (is_wp_error($p)) return $p;
            $ok = $p->post_status === 'trash' ? wp_delete_post($p->ID, true) : wp_trash_post($p->ID);
            return $ok ? true : archpanel2_error('Não foi possível excluir.');
        },
        'actions' => ['restaurar' => ['label' => 'Restaurar da lixeira', 'visible' => static fn($v) => $v['_status'] === 'trash', 'run' => static fn(string $id) => wp_untrash_post((int) $id) ? true : archpanel2_error('Não foi possível restaurar.')]],
    ]);
}
/** Menus clássicos que têm um item apontando para este conteúdo (só leitura). @return string[] */
function ap2_menus_linking(int $id, string $type): array {
    $items = get_posts(['post_type' => 'nav_menu_item', 'post_status' => 'publish', 'numberposts' => 100, 'fields' => 'ids',
        'meta_query' => [['key' => '_menu_item_object_id', 'value' => (string) $id], ['key' => '_menu_item_object', 'value' => $type]]]);
    $names = [];
    foreach ($items as $item) foreach ((array) wp_get_object_terms($item, 'nav_menu') as $menu) if ($menu instanceof WP_Term) $names[$menu->term_id] = html_entity_decode($menu->name, ENT_QUOTES, 'UTF-8');
    return array_values($names);
}
function ap2_terms_options_any(string $taxonomy): array {
    $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false, 'number' => 500]);
    return is_wp_error($terms) ? [] : array_map(static fn($t) => ['value' => (string) $t->term_id, 'label' => html_entity_decode($t->name, ENT_QUOTES, 'UTF-8')], $terms);
}

ap2_post_resource('paginas', 'page', 'Páginas', 'Página', 30);
ap2_post_resource('posts', 'post', 'Posts', 'Post', 31);
if (function_exists('ap2_taxonomy_resource')) {
    ap2_taxonomy_resource('categorias-de-posts', 'category', 'Categorias de posts', 'Categoria', 'Conteúdo', 32, 'manage_categories');
    ap2_taxonomy_resource('tags-de-posts', 'post_tag', 'Tags de posts', 'Tag', 'Conteúdo', 33, 'manage_categories');
}

/* ---------- Padrões sincronizados e menus de blocos (MUNDO-139) ---------- */
/** Estrutura navegável: um item por bloco, recuada pela profundidade. O conteúdo dos blocos não é reescrito aqui. */
function ap2_block_outline(array $blocks, int $depth = 0, array &$lines = []): array {
    foreach ($blocks as $block) {
        if (!$block['blockName']) continue;
        $type = class_exists('WP_Block_Type_Registry') ? WP_Block_Type_Registry::get_instance()->get_registered($block['blockName']) : null;
        $text = $block['attrs']['label'] ?? wp_trim_words(wp_strip_all_tags($block['innerHTML']), 12);
        $url = isset($block['attrs']['url']) ? ' → ' . $block['attrs']['url'] : '';
        $lines[] = str_repeat('— ', $depth) . ($type && $type->title ? $type->title : $block['blockName']) . ($text !== '' ? ': ' . html_entity_decode((string) $text, ENT_QUOTES, 'UTF-8') : '') . $url;
        if (count($lines) >= 200) break;
        ap2_block_outline($block['innerBlocks'], $depth + 1, $lines);
    }
    return $lines;
}
/** Quantos conteúdos referenciam cada padrão ou menu (uma única consulta para a página inteira da lista). */
function ap2_block_usage(array $ids): array {
    global $wpdb;
    $count = array_fill_keys($ids, 0);
    if (!$ids) return $count;
    foreach ($wpdb->get_col("SELECT post_content FROM $wpdb->posts WHERE post_status NOT IN ('trash','auto-draft','inherit') AND post_content LIKE '%\"ref\":%'") as $content) {
        preg_match_all('/"ref":(\d+)[,}]/', $content, $found);
        foreach (array_unique($found[1]) as $id) if (isset($count[(int) $id])) $count[(int) $id]++;
    }
    return $count;
}
function ap2_block_resource(string $screen, string $type, string $label, string $singular, int $order): void {
    $object = get_post_type_object($type);
    if (!$object) return;
    $find = static function (string $id) use ($type) {
        $post = get_post((int) $id);
        return $post && $post->post_type === $type ? $post : archpanel2_error('Conteúdo não encontrado.', 404);
    };
    archpanel2_resource([
        'id' => $screen, 'label' => $label, 'singular' => $singular, 'module' => 'Conteúdo', 'icon' => 'page', 'order' => $order,
        'caps' => ['list' => $object->cap->edit_posts, 'update' => $object->cap->edit_posts],
        'object_cap' => static fn(string $verb, string $id) => !get_post((int) $id) || current_user_can('edit_post', (int) $id),
        'columns' => [['key' => 'title', 'label' => 'Título'], ['key' => 'uses', 'label' => 'Usado em'], ['key' => 'date', 'label' => 'Atualizado']],
        'list' => static function (array $q) use ($type): array {
            $query = new WP_Query(['post_type' => $type, 'post_status' => ['publish', 'draft'], 'posts_per_page' => $q['per_page'], 'paged' => $q['page'], 's' => $q['search'], 'orderby' => 'modified']);
            $uses = ap2_block_usage(wp_list_pluck($query->posts, 'ID'));
            return ['total' => (int) $query->found_posts, 'items' => array_map(static fn($p) => ['id' => (string) $p->ID, 'title' => $p->post_title ?: '(sem título)',
                'uses' => (string) $uses[$p->ID], 'date' => mysql2date('d/m/Y H:i', $p->post_modified)], $query->posts)];
        },
        'fields' => static fn() => [
            ['key' => 'title', 'label' => 'Título', 'type' => 'text', 'required' => true, 'max' => 200],
            ['key' => 'structure', 'label' => 'Estrutura dos blocos', 'type' => 'readonly', 'help' => 'Para mudar os blocos, use “Editar no editor de blocos”. Aqui você renomeia, confere onde é usado e restaura versões.'],
            ['key' => 'uses', 'label' => 'Usado em', 'type' => 'readonly'],
        ],
        'get' => static function (string $id) use ($find) {
            $p = $find($id);
            if (is_wp_error($p)) return $p;
            $uses = ap2_block_usage([$p->ID])[$p->ID];
            return ['title' => $p->post_title, 'structure' => implode("\n", ap2_block_outline(parse_blocks($p->post_content))) ?: 'Sem blocos.',
                'uses' => $uses . ($uses === 1 ? ' conteúdo' : ' conteúdos'), '_title' => $p->post_title ?: '(sem título)', '_status' => $p->post_status,
                '_links' => [['label' => 'Editar no editor de blocos', 'legacy' => 'post.php?post=' . $p->ID . '&action=edit']]];
        },
        'update' => static function (string $id, array $data) use ($find) {
            $p = $find($id);
            if (is_wp_error($p)) return $p;
            // Só o título: o wp_update_post regravaria o conteúdo pelos filtros e poderia alterar os blocos.
            if (!array_key_exists('title', $data) || $data['title'] === $p->post_title) return true;
            require_once ABSPATH . 'wp-admin/includes/post.php';
            if (wp_check_post_lock($p->ID)) return archpanel2_error('Outra pessoa está editando este conteúdo no editor de blocos.', 409);
            global $wpdb;
            if ($wpdb->update($wpdb->posts, ['post_title' => $data['title'], 'post_modified' => current_time('mysql'), 'post_modified_gmt' => current_time('mysql', true)], ['ID' => $p->ID]) === false) return archpanel2_error('Não foi possível salvar.');
            clean_post_cache($p->ID);
            return true;
        },
    ]);
}
ap2_block_resource('padroes-sincronizados', 'wp_block', 'Padrões sincronizados', 'Padrão', 33);
ap2_block_resource('menus-de-blocos', 'wp_navigation', 'Menus de blocos', 'Menu de blocos', 35);

/* ---------- Comentários ---------- */
$ap2_comment_status = static function (string $status, string $label, array $extra = []): array {
    return ['label' => $label, 'bulk' => true, 'cap' => 'moderate_comments', 'run' => static function (string $id) use ($status) {
        if (!current_user_can('edit_comment', (int) $id)) return archpanel2_error('Sem permissão.', 403);
        return wp_set_comment_status((int) $id, $status) ? true : archpanel2_error('Não foi possível alterar.', 409);
    }] + $extra;
};
archpanel2_resource([
    'id' => 'comentarios', 'label' => 'Comentários', 'singular' => 'Comentário', 'module' => 'Conteúdo', 'icon' => 'chat', 'order' => 34,
    'caps' => ['list' => 'moderate_comments', 'update' => 'moderate_comments'],
    'object_cap' => static fn(string $verb, string $id) => current_user_can('edit_comment', (int) $id),
    'columns' => [['key' => 'author', 'label' => 'Autor'], ['key' => 'text', 'label' => 'Comentário'], ['key' => 'post', 'label' => 'Em'], ['key' => 'status', 'label' => 'Situação', 'type' => 'status']],
    'filters' => [['key' => 'status', 'label' => 'Situação', 'options' => [['value' => 'hold', 'label' => 'Pendentes'], ['value' => 'approve', 'label' => 'Aprovados'], ['value' => 'spam', 'label' => 'Spam'], ['value' => 'trash', 'label' => 'Lixeira']]]],
    'list' => static function (array $q): array {
        $args = ['status' => $q['filters']['status'] ?? 'all', 'search' => $q['search'], 'type' => 'comment'];
        $rows = get_comments($args + ['number' => $q['per_page'], 'offset' => ($q['page'] - 1) * $q['per_page']]);
        $labels = ['approved' => 'Aprovado', 'unapproved' => 'Pendente', 'spam' => 'Spam', 'trash' => 'Lixeira'];
        return ['total' => (int) get_comments($args + ['count' => true]), 'items' => array_map(static fn($c) => ['id' => $c->comment_ID, 'author' => $c->comment_author, 'text' => wp_trim_words($c->comment_content, 18), 'post' => get_the_title($c->comment_post_ID),
            'status' => $labels[wp_get_comment_status($c)] ?? ''], $rows)];
    },
    'fields' => [['key' => 'content', 'label' => 'Texto', 'type' => 'textarea', 'required' => true]],
    'get' => static function (string $id) {
        $c = get_comment((int) $id);
        if (!$c || $c->comment_type !== 'comment') return archpanel2_error('Comentário não encontrado.', 404);
        return ['content' => $c->comment_content, '_title' => 'Comentário de ' . $c->comment_author, '_status' => wp_get_comment_status($c),
            '_panels' => [['type' => 'stats', 'items' => [['label' => 'Autor', 'value' => $c->comment_author], ['label' => 'E-mail', 'value' => $c->comment_author_email], ['label' => 'Em', 'value' => get_the_title($c->comment_post_ID)], ['label' => 'Situação', 'value' => ['approved' => 'Aprovado', 'unapproved' => 'Pendente', 'spam' => 'Spam', 'trash' => 'Lixeira'][wp_get_comment_status($c)] ?? '—']]]]];
    },
    'update' => static fn(string $id, array $data) => is_wp_error(wp_update_comment(['comment_ID' => (int) $id, 'comment_content' => $data['content'] ?? get_comment((int) $id)->comment_content], true)) ? archpanel2_error('Não foi possível salvar.') : true,
    'actions' => [
        'aprovar' => ['featured' => true] + $ap2_comment_status('approve', 'Aprovar'),
        'reter' => $ap2_comment_status('hold', 'Tornar pendente'),
        'spam' => $ap2_comment_status('spam', 'Marcar como spam'),
        'lixeira' => $ap2_comment_status('trash', 'Mover para a lixeira', ['danger' => true, 'confirm' => 'Mover para a lixeira?']),
        'responder' => ['label' => 'Responder', 'featured' => true, 'cap' => 'moderate_comments', 'fields' => [['key' => 'reply', 'label' => 'Resposta pública', 'type' => 'textarea', 'required' => true]],
            'run' => static function (string $id, array $data) {
                $c = get_comment((int) $id);
                $user = wp_get_current_user();
                return wp_insert_comment(['comment_post_ID' => $c->comment_post_ID, 'comment_parent' => $c->comment_ID, 'comment_content' => $data['reply'], 'user_id' => $user->ID, 'comment_author' => $user->display_name, 'comment_author_email' => $user->user_email, 'comment_approved' => 1]) ? true : archpanel2_error('Não foi possível responder.');
            }],
    ],
]);

/* ---------- Menus ---------- */
$ap2_menu = static function (string $id) {
    $menu = wp_get_nav_menu_object((int) $id);
    return $menu ?: archpanel2_error('Menu não encontrado.', 404);
};
$ap2_menu_fields = static function (): array {
    $locations = get_registered_nav_menus();
    $fields = [['key' => 'name', 'label' => 'Nome do menu', 'type' => 'text', 'required' => true, 'max' => 100]];
    if ($locations) $fields[] = ['key' => 'locations', 'label' => 'Onde aparece', 'type' => 'multiselect', 'options' => archpanel2_options($locations)];
    $fields[] = ['key' => 'items', 'label' => 'Itens', 'type' => 'repeater', 'sortable' => true, 'fields' => [
        ['key' => 'id', 'label' => 'Código', 'type' => 'integer', 'hidden' => true],
        ['key' => 'title', 'label' => 'Texto', 'type' => 'text', 'required' => true, 'max' => 200],
        ['key' => 'url', 'label' => 'Endereço', 'type' => 'text', 'max' => 500, 'help' => 'Itens ligados a páginas mantêm o destino original.'],
        ['key' => 'depth', 'label' => 'Nível', 'type' => 'select', 'default' => '0', 'help' => 'Um subitem fica dentro do item de nível anterior logo acima dele.', 'options' => archpanel2_options(['0' => 'Item principal', '1' => 'Subitem', '2' => 'Subitem de subitem', '3' => 'Quarto nível'])],
    ]];
    return $fields;
};
/** Endereço de menu: página, caminho relativo, âncora, e-mail ou telefone. */
function ap2_menu_url_ok(string $url): bool {
    return $url === '' || $url[0] === '#' || ($url[0] === '/' && !str_starts_with($url, '//')) || esc_url_raw($url, ['http', 'https', 'mailto', 'tel']) !== '' && preg_match('#^(https?://|mailto:|tel:)#i', $url) === 1;
}
function ap2_menu_check(array $rows): true|WP_Error {
    foreach (array_values($rows) as $i => $row) if (!ap2_menu_url_ok(trim((string) ($row['url'] ?? '')))) return archpanel2_error('Endereço inválido no item ' . ($i + 1) . '.', 422, ['items' => 'Linha ' . ($i + 1) . ': endereço inválido.']);
    return true;
}
$ap2_menu_save = static function (int $menu_id, array $data) {
    // Tudo é conferido antes da primeira gravação.
    $check = isset($data['items']) ? ap2_menu_check($data['items']) : true;
    if (is_wp_error($check)) return $check;
    if (isset($data['name'])) {
        $result = wp_update_nav_menu_object($menu_id, wp_slash(['menu-name' => $data['name']]));
        if (is_wp_error($result)) return archpanel2_error($result->get_error_message(), 422, ['name' => 'Nome indisponível.']);
    }
    if (isset($data['locations'])) {
        $locations = (array) get_nav_menu_locations();
        foreach ($locations as $key => $value) if ((int) $value === $menu_id) $locations[$key] = 0;
        foreach ($data['locations'] as $key) $locations[$key] = $menu_id;
        set_theme_mod('nav_menu_locations', $locations);
    }
    if (isset($data['items'])) {
        $existing = [];
        foreach (wp_get_nav_menu_items($menu_id, ['post_status' => 'any']) ?: [] as $item) $existing[$item->ID] = $item;
        $stack = [];
        foreach (array_values($data['items']) as $index => $row) {
            $old = $existing[(int) ($row['id'] ?? 0)] ?? null;
            $depth = min((int) ($row['depth'] ?? 0), count($stack));
            $stack = array_slice($stack, 0, $depth);
            $args = ['menu-item-title' => $row['title'], 'menu-item-position' => $index + 1, 'menu-item-status' => 'publish', 'menu-item-parent-id' => $depth ? $stack[$depth - 1] : 0];
            $url = trim((string) ($row['url'] ?? ''));
            if ($old) {
                // Situação e textos próprios são os gravados, não os derivados pelo WordPress.
                $post = get_post($old->ID);
                $args['menu-item-status'] = $post->post_status;
                $args += ['menu-item-type' => $old->type, 'menu-item-object' => $old->object, 'menu-item-object-id' => (int) $old->object_id, 'menu-item-url' => $old->type === 'custom' ? $url : '', 'menu-item-classes' => implode(' ', (array) $old->classes), 'menu-item-target' => $old->target, 'menu-item-description' => $post->post_content, 'menu-item-attr-title' => $post->post_excerpt, 'menu-item-xfn' => $old->xfn];
            } else $args += ['menu-item-type' => 'custom', 'menu-item-url' => $url ?: '#'];
            $saved = wp_update_nav_menu_item($menu_id, $old ? $old->ID : 0, wp_slash($args));
            if (is_wp_error($saved)) return archpanel2_error($saved->get_error_message());
            $stack[$depth] = (int) $saved;
            unset($existing[$saved]);
        }
        foreach (array_keys($existing) as $removed) wp_delete_post($removed, true);
    }
    return true;
};
archpanel2_resource([
    'id' => 'menus', 'label' => 'Menus', 'singular' => 'Menu', 'module' => 'Conteúdo', 'icon' => 'menu', 'order' => 35,
    'caps' => ['list' => 'edit_theme_options', 'create' => 'edit_theme_options', 'update' => 'edit_theme_options', 'delete' => 'edit_theme_options'],
    'columns' => [['key' => 'name', 'label' => 'Menu'], ['key' => 'count', 'label' => 'Itens']],
    'list' => static function (array $q): array {
        $menus = array_values(array_filter(wp_get_nav_menus(), static fn($m) => $q['search'] === '' || mb_stripos($m->name, $q['search']) !== false));
        return ['total' => count($menus), 'items' => array_map(static fn($m) => ['id' => (string) $m->term_id, 'name' => $m->name, 'count' => (string) $m->count], array_slice($menus, ($q['page'] - 1) * $q['per_page'], $q['per_page']))];
    },
    'fields' => $ap2_menu_fields,
    'get' => static function (string $id) use ($ap2_menu) {
        $menu = $ap2_menu($id);
        if (is_wp_error($menu)) return $menu;
        $items = wp_get_nav_menu_items($menu->term_id, ['post_status' => 'any']) ?: [];
        // Ordem de árvore: cada filho logo abaixo do pai, com o nível explícito.
        $ids = array_column($items, 'ID');
        $children = [];
        foreach ($items as $item) $children[in_array((int) $item->menu_item_parent, $ids, true) ? (int) $item->menu_item_parent : 0][] = $item;
        $rows = [];
        $walk = static function (int $parent, int $depth) use (&$walk, &$rows, $children): void {
            foreach ($children[$parent] ?? [] as $i) {
                $rows[] = ['id' => (int) $i->ID, 'title' => html_entity_decode($i->title, ENT_QUOTES, 'UTF-8'), 'url' => (string) $i->url, 'depth' => (string) min(3, $depth)];
                $walk((int) $i->ID, $depth + 1);
            }
        };
        $walk(0, 0);
        $values = ['name' => $menu->name, '_title' => $menu->name, 'items' => $rows];
        if (get_registered_nav_menus()) $values['locations'] = array_keys(array_filter((array) get_nav_menu_locations(), static fn($v) => (int) $v === (int) $menu->term_id));
        return $values;
    },
    'create' => static function (array $data) use ($ap2_menu_save) {
        $check = isset($data['items']) ? ap2_menu_check($data['items']) : true;
        if (is_wp_error($check)) return $check;
        $id = wp_create_nav_menu(wp_slash($data['name']));
        if (is_wp_error($id)) return archpanel2_error($id->get_error_message(), 422, ['name' => 'Nome indisponível.']);
        unset($data['name']);
        $result = $ap2_menu_save($id, $data);
        return is_wp_error($result) ? $result : $id;
    },
    'update' => static function (string $id, array $data) use ($ap2_menu, $ap2_menu_save) {
        $menu = $ap2_menu($id);
        return is_wp_error($menu) ? $menu : $ap2_menu_save($menu->term_id, $data);
    },
    'delete' => static fn(string $id) => wp_delete_nav_menu((int) $id) === true ? true : archpanel2_error('Não foi possível excluir.'),
]);

/* ---------- Mídia ---------- */
archpanel2_lookup('media', 'upload_files', static function (string $search, array $ids): array {
    $args = ['post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => 30, 's' => $search, 'meta_query' => [['key' => '_m_nfe_order_id', 'compare' => 'NOT EXISTS']]];
    if ($ids) { $args['post__in'] = $ids; $args['posts_per_page'] = count($ids); $args['orderby'] = 'post__in'; }
    return array_map(static fn($p) => ['id' => $p->ID, 'label' => $p->post_title, 'image' => (string) wp_get_attachment_image_url($p->ID, 'thumbnail'), 'url' => (string) wp_get_attachment_url($p->ID), 'alt' => (string) get_post_meta($p->ID, '_wp_attachment_image_alt', true)], get_posts($args));
});
$ap2_media = static function (string $id) {
    $post = get_post((int) $id);
    // Documentos fiscais ficam fora da biblioteca.
    return $post && $post->post_type === 'attachment' && !get_post_meta($post->ID, '_m_nfe_order_id', true) ? $post : archpanel2_error('Arquivo não encontrado.', 404);
};
archpanel2_resource([
    'id' => 'midia', 'label' => 'Mídia', 'singular' => 'Arquivo', 'module' => 'Conteúdo', 'icon' => 'image', 'order' => 36,
    'caps' => ['list' => 'upload_files', 'update' => 'upload_files', 'delete' => 'upload_files'],
    'object_cap' => static fn(string $verb, string $id) => !get_post((int) $id) || current_user_can($verb === 'delete' ? 'delete_post' : 'edit_post', (int) $id),
    'columns' => [['key' => 'image', 'label' => '', 'type' => 'image'], ['key' => 'title', 'label' => 'Arquivo'], ['key' => 'mime', 'label' => 'Tipo'], ['key' => 'date', 'label' => 'Enviado em']],
    'filters' => [['key' => 'mime', 'label' => 'Tipo', 'options' => [['value' => 'image', 'label' => 'Imagens'], ['value' => 'video', 'label' => 'Vídeos'], ['value' => 'application/pdf', 'label' => 'PDF']]]],
    'upload' => true,
    'list' => static function (array $q): array {
        $query = new WP_Query(['post_type' => 'attachment', 'post_status' => 'inherit', 'posts_per_page' => $q['per_page'], 'paged' => $q['page'], 's' => $q['search'], 'post_mime_type' => $q['filters']['mime'] ?? '', 'meta_query' => [['key' => '_m_nfe_order_id', 'compare' => 'NOT EXISTS']]]);
        return ['total' => (int) $query->found_posts, 'upload' => true, 'items' => array_map(static fn($p) => ['id' => (string) $p->ID, 'image' => (string) wp_get_attachment_image_url($p->ID, 'thumbnail'), 'title' => $p->post_title, 'mime' => $p->post_mime_type, 'date' => mysql2date('d/m/Y', $p->post_date)], $query->posts)];
    },
    'fields' => [['key' => 'title', 'label' => 'Título', 'type' => 'text', 'required' => true], ['key' => 'alt', 'label' => 'Texto alternativo (acessibilidade e SEO)', 'type' => 'text'], ['key' => 'caption', 'label' => 'Legenda', 'type' => 'textarea']],
    'get' => static function (string $id) use ($ap2_media) {
        $p = $ap2_media($id);
        if (is_wp_error($p)) return $p;
        return ['title' => $p->post_title, 'alt' => (string) get_post_meta($p->ID, '_wp_attachment_image_alt', true), 'caption' => $p->post_excerpt, '_title' => $p->post_title,
            '_links' => [['label' => 'Abrir arquivo', 'url' => wp_get_attachment_url($p->ID), 'external' => true]],
            '_panels' => wp_attachment_is_image($p->ID) ? [['type' => 'image', 'url' => (string) wp_get_attachment_image_url($p->ID, 'medium')]] : []];
    },
    'update' => static function (string $id, array $data) use ($ap2_media) {
        $p = $ap2_media($id);
        if (is_wp_error($p)) return $p;
        $post = ['ID' => $p->ID];
        if (isset($data['title'])) $post['post_title'] = $data['title'];
        if (isset($data['caption'])) $post['post_excerpt'] = $data['caption'];
        wp_update_post(wp_slash($post));
        if (isset($data['alt'])) update_post_meta($p->ID, '_wp_attachment_image_alt', wp_slash($data['alt']));
        return true;
    },
    'delete' => static function (string $id) use ($ap2_media) {
        $p = $ap2_media($id);
        return is_wp_error($p) ? $p : (wp_delete_attachment($p->ID, true) ? true : archpanel2_error('Não foi possível excluir.'));
    },
]);

/* ---------- Usuários da equipe ---------- */
function ap2_assignable_roles(): array {
    require_once ABSPATH . 'wp-admin/includes/user.php';
    $roles = [];
    $mine = wp_get_current_user()->allcaps;
    foreach (get_editable_roles() as $key => $role) {
        // Ninguém concede um papel com capacidades que não possui.
        if (!array_diff_key(array_filter($role['capabilities']), array_filter($mine))) $roles[$key] = translate_user_role($role['name']);
    }
    return $roles;
}
function ap2_user_fields(?string $id): array {
    $fields = [
        ['key' => 'login', 'label' => 'Usuário de acesso', 'type' => $id ? 'readonly' : 'text', 'required' => !$id, 'max' => 60],
        ['key' => 'email', 'label' => 'E-mail', 'type' => 'email', 'required' => true],
        ['key' => 'name', 'label' => 'Nome exibido', 'type' => 'text', 'max' => 100],
        ['key' => 'role', 'label' => 'Função', 'type' => 'select', 'required' => true, 'options' => archpanel2_options(ap2_assignable_roles())],
    ];
    if (current_user_can('manage_options') && current_user_can('archpanel_legacy')) $fields[] = ['key' => 'legacy', 'label' => 'Pode abrir a administração legada', 'type' => 'boolean'];
    return $fields;
}
function ap2_user_find(string $id): WP_User|WP_Error {
    $user = get_userdata((int) $id);
    return $user && (!is_multisite() || is_user_member_of_blog($user->ID)) ? $user : archpanel2_error('Usuário não encontrado.', 404);
}
archpanel2_resource([
    'id' => 'usuarios', 'label' => 'Usuários e funções', 'singular' => 'Usuário', 'module' => 'Administração', 'icon' => 'users', 'order' => 80,
    'help' => 'Contas de acesso. Ao criar, a senha é definida pela própria pessoa no link “Esqueci minha senha”.',
    'caps' => ['list' => 'list_users', 'create' => 'create_users', 'update' => 'edit_users', 'delete' => 'delete_users'],
    'object_cap' => static function (string $verb, string $id): bool {
        if ($verb === 'read') return true;
        $user = get_userdata((int) $id);
        if (!$user) return true;
        // Quem tem o legado só é administrado por quem também tem: evita obtê-lo trocando e-mail e senha.
        if (get_user_meta($user->ID, 'archpanel2_legacy', true) === '1' && !current_user_can('archpanel_legacy')) return false;
        // Não é possível administrar quem tem mais poderes que você.
        // Os nomes de papéis também aparecem em allcaps e não são poderes.
        if (array_diff_key(array_filter($user->allcaps), array_filter(wp_get_current_user()->allcaps), wp_roles()->roles)) return false;
        return $verb === 'delete' ? (int) $id !== get_current_user_id() && current_user_can('delete_user', (int) $id) : current_user_can('edit_user', (int) $id);
    },
    'columns' => [['key' => 'name', 'label' => 'Nome'], ['key' => 'email', 'label' => 'E-mail'], ['key' => 'role', 'label' => 'Função', 'type' => 'status']],
    'filters' => static fn() => [['key' => 'role', 'label' => 'Função', 'options' => archpanel2_options(array_map(static fn($r) => translate_user_role($r['name']), wp_roles()->roles))]],
    'list' => static function (array $q): array {
        $args = ['number' => $q['per_page'], 'paged' => $q['page'], 'count_total' => true, 'orderby' => 'ID'];
        if (isset($q['filters']['role'])) $args['role'] = $q['filters']['role'];
        else $args['role__not_in'] = ['customer', 'subscriber'];
        if ($q['search'] !== '') $args['search'] = '*' . $q['search'] . '*';
        $query = new WP_User_Query($args);
        return ['total' => (int) $query->get_total(), 'items' => array_map(static fn($u) => ['id' => (string) $u->ID, 'name' => $u->display_name, 'email' => $u->user_email, 'role' => implode(', ', array_map(static fn($r) => translate_user_role(wp_roles()->roles[$r]['name'] ?? $r), $u->roles))], $query->get_results())];
    },
    'fields' => 'ap2_user_fields',
    'get' => static function (string $id) {
        $u = ap2_user_find($id);
        if (is_wp_error($u)) return $u;
        return ['login' => $u->user_login, 'email' => $u->user_email, 'name' => $u->display_name, 'role' => (string) (reset($u->roles) ?: ''), 'legacy' => get_user_meta($u->ID, 'archpanel2_legacy', true) === '1', '_title' => $u->display_name];
    },
    'create' => static function (array $data) {
        if (username_exists($data['login'])) return archpanel2_error('Usuário já existe.', 422, ['login' => 'Já em uso.']);
        if (email_exists($data['email'])) return archpanel2_error('E-mail já está em uso.', 422, ['email' => 'Já cadastrado.']);
        if (!isset(ap2_assignable_roles()[$data['role']])) return archpanel2_error('Função não permitida.', 403);
        if (!empty($data['legacy']) && !current_user_can('archpanel_legacy')) return archpanel2_error('Somente quem tem o legado pode autorizá-lo.', 403);
        $id = wp_insert_user(['user_login' => $data['login'], 'user_email' => $data['email'], 'display_name' => ($data['name'] ?? '') ?: $data['login'], 'role' => $data['role'], 'user_pass' => wp_generate_password(32)]);
        if (is_wp_error($id)) return archpanel2_error($id->get_error_message());
        if (!empty($data['legacy'])) update_user_meta($id, 'archpanel2_legacy', '1');
        return $id;
    },
    'update' => static function (string $id, array $data) {
        $u = ap2_user_find($id);
        if (is_wp_error($u)) return $u;
        $update = ['ID' => $u->ID];
        if (isset($data['legacy']) && !current_user_can('archpanel_legacy')) return archpanel2_error('Somente quem tem o legado pode autorizá-lo.', 403);
        if (isset($data['email'])) {
            $owner = email_exists($data['email']);
            if ($owner && $owner !== $u->ID) return archpanel2_error('E-mail já está em uso.', 422, ['email' => 'Já cadastrado.']);
            $update['user_email'] = $data['email'];
        }
        if (!empty($data['name'])) $update['display_name'] = $data['name'];
        if (isset($data['role']) && !in_array($data['role'], $u->roles, true)) {
            if ($u->ID === get_current_user_id()) return archpanel2_error('Você não pode mudar a própria função.', 403);
            if (!current_user_can('promote_user', $u->ID) || !isset(ap2_assignable_roles()[$data['role']])) return archpanel2_error('Função não permitida.', 403);
            $update['role'] = $data['role'];
        }
        $result = wp_update_user($update);
        if (is_wp_error($result)) return archpanel2_error($result->get_error_message());
        if (isset($data['legacy'])) update_user_meta($u->ID, 'archpanel2_legacy', $data['legacy'] ? '1' : '0');
        return true;
    },
    'delete' => static function (string $id) {
        require_once ABSPATH . 'wp-admin/includes/user.php';
        return wp_delete_user((int) $id, get_current_user_id()) ? true : archpanel2_error('Não foi possível excluir.');
    },
]);
