<?php
/** Favoritos, avaliações e satisfação: regras e dados continuam nos plugins donos. */
defined('ABSPATH') || exit;
if (!function_exists('WC')) return;

if (function_exists('agw_table')) {
    $owner = static fn($user) => !$user ? 'Visitante' : (($u = get_userdata((int) $user)) ? $u->display_name : 'Conta removida');
    archpanel2_resource([
        'id' => 'favoritos', 'label' => 'Listas de desejos', 'singular' => 'Lista', 'module' => 'Relacionamento', 'icon' => 'heart', 'order' => 50,
        'help' => 'Salvar um favorito não autoriza o envio de mensagens.',
        'caps' => ['list' => 'manage_woocommerce'],
        'columns' => [['key' => 'title', 'label' => 'Lista'], ['key' => 'owner', 'label' => 'Titular'], ['key' => 'items', 'label' => 'Itens'], ['key' => 'created', 'label' => 'Criada']],
        'list' => static function (array $q) use ($owner): array {
            global $wpdb;
            $l = agw_table('lists');
            $i = agw_table('items');
            $like = '%' . $wpdb->esc_like($q['search']) . '%';
            $total = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $l WHERE title LIKE %s", $like));
            $rows = $wpdb->get_results($wpdb->prepare("SELECT l.id,l.title,l.created_at,l.owner_user,COUNT(i.id) n FROM $l l LEFT JOIN $i i ON l.id=i.list_id WHERE l.title LIKE %s GROUP BY l.id ORDER BY l.id DESC LIMIT %d OFFSET %d", $like, $q['per_page'], ($q['page'] - 1) * $q['per_page']));
            return ['total' => $total, 'items' => array_map(static fn($r) => ['id' => (string) $r->id, 'title' => $r->title, 'owner' => $owner($r->owner_user), 'items' => (string) $r->n, 'created' => mysql2date('d/m/Y', $r->created_at)], $rows)];
        },
        'get' => static function (string $id) use ($owner) {
            global $wpdb;
            $list = $wpdb->get_row($wpdb->prepare('SELECT id,title,owner_user,created_at FROM ' . agw_table('lists') . ' WHERE id=%d', (int) $id));
            if (!$list) return archpanel2_error('Lista não encontrada.', 404);
            $rows = array_map(static function ($item) {
                $p = wc_get_product((int) ($item['variation_id'] ?: $item['product_id']));
                return ['cells' => [$item['name'] ?? ($p ? $p->get_name() : 'Produto removido'), !empty($item['available']) ? 'Disponível' : 'Indisponível']];
            }, (array) agw_items((int) $id, 1));
            return ['_title' => $list->title, '_panels' => [['type' => 'stats', 'items' => [['label' => 'Titular', 'value' => $owner($list->owner_user)], ['label' => 'Criada', 'value' => mysql2date('d/m/Y', $list->created_at)]]],
                ['type' => 'table', 'title' => 'Produtos salvos', 'columns' => ['Produto', 'Situação'], 'rows' => $rows, 'empty' => 'Lista vazia.']]];
        },
        'fields' => [],
    ]);
    archpanel2_health('Favoritos', static fn() => [true, 'Plugin ativo']);
}

if (function_exists('agr_table')) {
    $can = static fn(string $id) => ($c = get_comment((int) $id)) && $c->comment_type === 'review' && !$c->comment_parent ? $c : archpanel2_error('Avaliação não encontrada.', 404);
    $moderate = static function (string $status, string $label, array $extra = []) use ($can) {
        return ['label' => $label, 'bulk' => true, 'cap' => 'moderate_comments', 'run' => static function (string $id) use ($status, $can) {
            $c = $can($id);
            if (is_wp_error($c)) return $c;
            if (!current_user_can('edit_comment', (int) $id)) return archpanel2_error('Avaliação não autorizada.', 403);
            return agr_lock(static fn() => wp_set_comment_status((int) $id, $status) ? true : archpanel2_error('Não foi possível alterar.', 409));
        }] + $extra;
    };
    archpanel2_resource([
        'id' => 'avaliacoes', 'label' => 'Avaliações', 'singular' => 'Avaliação', 'module' => 'Relacionamento', 'icon' => 'star', 'order' => 51,
        'caps' => ['list' => 'moderate_comments', 'update' => 'moderate_comments'],
        'columns' => [['key' => 'product', 'label' => 'Produto'], ['key' => 'rating', 'label' => 'Nota'], ['key' => 'author', 'label' => 'Cliente'], ['key' => 'text', 'label' => 'Comentário'], ['key' => 'status', 'label' => 'Situação', 'type' => 'status']],
        'filters' => [['key' => 'status', 'label' => 'Situação', 'options' => [['value' => 'hold', 'label' => 'Pendentes'], ['value' => 'approve', 'label' => 'Aprovadas'], ['value' => 'spam', 'label' => 'Spam'], ['value' => 'trash', 'label' => 'Lixeira']]]],
        'list' => static function (array $q): array {
            $args = ['type' => 'review', 'status' => $q['filters']['status'] ?? 'all', 'parent' => 0, 'search' => $q['search']];
            $rows = get_comments($args + ['number' => $q['per_page'], 'offset' => ($q['page'] - 1) * $q['per_page'], 'orderby' => 'comment_ID']);
            $labels = ['approved' => 'Aprovada', 'unapproved' => 'Pendente', 'spam' => 'Spam', 'trash' => 'Lixeira'];
            return ['total' => (int) get_comments($args + ['count' => true]), 'items' => array_map(static fn($c) => ['id' => $c->comment_ID, 'product' => get_the_title($c->comment_post_ID), 'rating' => (int) get_comment_meta($c->comment_ID, 'rating', true) . '/5', 'author' => $c->comment_author, 'text' => wp_trim_words($c->comment_content, 16), 'status' => $labels[wp_get_comment_status($c)] ?? ''], $rows)];
        },
        'get' => static function (string $id) use ($can) {
            $c = $can($id);
            if (is_wp_error($c)) return $c;
            $replies = get_comments(['parent' => $c->comment_ID, 'status' => 'all', 'number' => 50]);
            return ['_title' => 'Avaliação de ' . $c->comment_author, '_panels' => [
                ['type' => 'stats', 'items' => [['label' => 'Produto', 'value' => get_the_title($c->comment_post_ID)], ['label' => 'Nota', 'value' => (int) get_comment_meta($c->comment_ID, 'rating', true) . '/5'], ['label' => 'Situação', 'value' => ['approved' => 'Aprovado', 'unapproved' => 'Pendente', 'spam' => 'Spam', 'trash' => 'Lixeira'][wp_get_comment_status($c)] ?? '—']]],
                ['type' => 'text', 'title' => 'Comentário do cliente', 'text' => $c->comment_content],
                ['type' => 'table', 'title' => 'Respostas da loja', 'columns' => ['Autor', 'Resposta'], 'rows' => array_map(static fn($r) => ['cells' => [$r->comment_author, $r->comment_content]], $replies), 'empty' => 'Sem resposta.'],
            ]];
        },
        'fields' => [],
        'actions' => [
            'aprovar' => $moderate('approve', 'Aprovar', ['featured' => true]), 'reter' => $moderate('hold', 'Tornar pendente'), 'spam' => $moderate('spam', 'Marcar spam'),
            'lixeira' => $moderate('trash', 'Mover para a lixeira', ['danger' => true, 'confirm' => 'Mover para a lixeira?']),
            'responder' => ['label' => 'Responder', 'featured' => true, 'cap' => 'moderate_comments', 'fields' => [['key' => 'reply', 'label' => 'Resposta pública', 'type' => 'textarea', 'required' => true, 'max' => 10000]],
                'run' => static function (string $id, array $d) use ($can) {
                    $c = $can($id);
                    if (is_wp_error($c)) return $c;
                    if (!current_user_can('manage_woocommerce')) return archpanel2_error('Sem permissão.', 403);
                    $u = wp_get_current_user();
                    return wp_insert_comment(['comment_post_ID' => $c->comment_post_ID, 'comment_parent' => $c->comment_ID, 'comment_author' => $u->display_name, 'comment_author_email' => $u->user_email, 'user_id' => $u->ID, 'comment_content' => $d['reply'], 'comment_approved' => 1, 'comment_type' => 'comment']) ? true : archpanel2_error('Falha ao salvar.', 503);
                }],
        ],
    ]);
    archpanel2_view([
        'id' => 'satisfacao', 'label' => 'Satisfação', 'module' => 'Relacionamento', 'icon' => 'smile', 'order' => 52, 'cap' => 'manage_woocommerce',
        'blocks' => static function (): array {
            global $wpdb;
            $t = agr_table('surveys');
            $avg = $wpdb->get_row("SELECT COUNT(*) n, AVG(overall) overall, AVG(product) product, AVG(service) service, AVG(delivery) delivery, AVG(recommend) recommend FROM $t", ARRAY_A);
            $rows = (array) $wpdb->get_results("SELECT * FROM $t ORDER BY id DESC LIMIT 30", ARRAY_A);
            $f = static fn($v) => $v === null ? '—' : number_format_i18n((float) $v, 1);
            return [
                ['type' => 'stats', 'items' => [['label' => 'Respostas', 'value' => (string) ($avg['n'] ?? 0)], ['label' => 'Geral', 'value' => $f($avg['overall'] ?? null)], ['label' => 'Produto', 'value' => $f($avg['product'] ?? null)], ['label' => 'Atendimento', 'value' => $f($avg['service'] ?? null)], ['label' => 'Entrega', 'value' => $f($avg['delivery'] ?? null)]]],
                ['type' => 'table', 'title' => 'Respostas recentes', 'columns' => ['Pedido', 'Geral', 'Comentário'], 'rows' => array_map(static fn($r) => ['cells' => ['#' . $r['order_id'], (string) $r['overall'], (string) $r['feedback']], 'to' => 'pedidos/' . $r['order_id']], $rows), 'empty' => 'Nenhuma resposta.'],
            ];
        },
        'actions' => ['convite' => ['label' => 'Gerar link de avaliação', 'cap' => 'manage_woocommerce', 'fields' => [['key' => 'order', 'label' => 'Número do pedido', 'type' => 'integer', 'required' => true, 'min' => 1], ['key' => 'days', 'label' => 'Validade em dias', 'type' => 'integer', 'required' => true, 'min' => 1]],
            'run' => static function (array $d) {
                $r = agr_issue_link((int) $d['order'], (int) $d['days']);
                return is_wp_error($r) ? archpanel2_error($r->get_error_message()) : ['message' => 'Link criado. Copie agora: ele não é mostrado de novo.', 'secretLink' => $r['url']];
            }]],
    ]);
    archpanel2_health('Avaliações', static fn() => [true, 'Plugin ativo']);
}
