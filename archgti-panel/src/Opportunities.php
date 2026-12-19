<?php
namespace ArchGTi\Panel;
defined('ABSPATH') || exit;

/**
 * Central de Oportunidades (campanhas, avisos de produto e preferências).
 *
 * NOTA PARA O CODEX
 * - Só apresentação. Regras, estados, gravação (admin-post) e REST ficam no plugin archgti-conversion-engine
 *   (agente CRO). Sem ele ativo as rotas não são registradas. Não duplique regra de negócio aqui.
 * - Registro: Plugin::registerRoutes() ("opportunities" e "opportunity"). Assets: Shell::assets().
 * - Documentação: docs/OPPORTUNITIES.md.
 *
 * RACIOCÍNIO ANTERIOR (mantido a pedido do operador)
 * A primeira versão não tocava no ArchPanel, para não colidir com o trabalho não publicado do Codex: vivia em
 * archgti-conversion-engine/includes/panel.php e entrava pela Extension API 1:
 *
 *     add_action('archpanel/register', static function ($registry) {
 *         $registry->route('opportunities', [..., 'capability' => 'manage_woocommerce', 'render' => 'agce_panel_page']);
 *         $registry->route('opportunity', [..., 'navigation' => false, 'render' => 'agce_panel_editor']);
 *         $registry->action('opportunity-new', [...]);
 *     });
 *     // e carregava assets/operations.css por um admin_enqueue_scripts próprio.
 *
 * Em 04/12/2026 o operador autorizou alterar o ArchPanel; a tela virou este módulo nativo, no mesmo padrão de
 * Coupons (rota de lista + rota de cadastro, classes ap-*). A Extension API continua válida para terceiros.
 */
final class Opportunities {
    public static function available(): bool { return function_exists('agce_campaign_summary') && function_exists('WC'); }

    public static function url($route = 'opportunities', $args = [])
    {
        return add_query_arg(['page' => 'archgti-panel', 'route' => $route] + $args, admin_url('admin.php'));
    }

    public static function table($columns, $rows, $empty)
    {
        if (!$rows) {
            echo '<p class="ap-empty">' . esc_html($empty) . '</p>';
            return;
        }
        echo '<table class="ap-data-table agce-panel-table"><thead><tr>';
        foreach ($columns as $label) echo '<th scope="col">' . esc_html($label) . '</th>';
        echo '</tr></thead><tbody>';
        // Cada célula chega já escapada.
        foreach ($rows as $row) {
            echo '<tr>';
            foreach (array_values($row) as $i => $cell) echo '<td data-label="' . esc_attr(array_values($columns)[$i]) . '">' . $cell . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
            echo '</tr>';
        }
        echo '</tbody></table>';
    }

    public static function page()
    {
        $views = ['campaigns' => 'Campanhas', 'results' => 'Desempenho', 'audience' => 'Interesses e preferências', 'settings' => 'Ativação e saúde'];
        $view = isset($_GET['view'], $views[$_GET['view']]) ? sanitize_key(wp_unslash($_GET['view'])) : 'campaigns';
        echo '<div class="ap-page-heading"><div><h1>Oportunidades</h1><p>Campanhas, avisos de produto e preferências dos clientes.</p></div><div class="ap-list-complete-actions"><a class="ap-button" href="' . esc_url(self::url('opportunity')) . '">Nova campanha</a></div></div>';
        echo '<nav class="agce-panel-tabs" aria-label="Seções de Oportunidades">';
        foreach ($views as $key => $label) echo '<a class="ap-button' . ($key === $view ? '' : ' ap-secondary') . '"' . ($key === $view ? ' aria-current="page"' : '') . ' href="' . esc_url(self::url('opportunities', ['view' => $key])) . '">' . esc_html($label) . '</a>';
        echo '</nav>';
        self::$view();
    }

    public static function campaigns()
    {
        $rows = [];
        foreach (get_posts(['post_type' => 'agce_campaign', 'post_status' => ['publish', 'draft'], 'numberposts' => 100]) as $post) {
            $c = agce_campaign_summary($post);
            $toggle = wp_nonce_url(admin_url('admin-post.php?action=agce_toggle&campaign=' . $post->ID), 'agce_toggle_' . $post->ID);
            $actions = '<a href="' . esc_url(self::url('opportunity', ['id' => $post->ID])) . '">Editar</a>';
            $actions .= ' <a href="' . esc_url($toggle) . '">' . ($c['paused'] ? 'Ativar' : 'Pausar') . '</a>';
            if (function_exists('agce_duplicate_campaign')) $actions .= ' <a href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=agce_duplicate&campaign=' . $post->ID), 'agce_duplicate_' . $post->ID)) . '">Duplicar</a>';
            // Antes: link para a tela nativa admin.php?page=agce-preview; agora abre na Modal API (assets/opportunities.js).
            if ($c['preview_url']) $actions .= ' <a data-agce-preview target="_blank" href="' . esc_url($c['preview_url']) . '">Prévia</a>';
            $rows[] = [
                '<strong>' . esc_html($post->post_title ?: '(sem título)') . '</strong>',
                esc_html(AGCE_TYPES[$c['type']] ?? $c['type']),
                '<span class="ap-badge">' . esc_html($c['state']) . '</span>' . ($c['problem'] ? '<br><small>' . esc_html($c['problem']) . '</small>' : ''),
                esc_html(implode(', ', array_intersect_key(AGCE_PLACEMENTS, array_flip($c['placements'])))),
                (int) $c['priority'],
                '<span class="agce-panel-actions">' . $actions . '</span>',
            ];
        }
        echo '<section class="ap-card ap-list-card">';
        self::table(['Campanha', 'Tipo', 'Estado', 'Locais', 'Prioridade', 'Ações'], $rows, 'Nenhuma campanha cadastrada.');
        echo '</section>';
    }

    public static function results()
    {
        $rows = [];
        foreach (agce_report()['campaigns'] as $r) {
            $rows[] = [esc_html($r['title']), esc_html($r['state']), (int) $r['impression'], (int) $r['click'], (int) $r['coupon'], (int) $r['lead_confirmed'], (int) $r['orders'], esc_html(wp_strip_all_tags(html_entity_decode(wc_price($r['revenue']), ENT_QUOTES, 'UTF-8')))];
        }
        echo '<section class="ap-card"><h2>Desempenho por campanha</h2>';
        self::table(['Campanha', 'Estado', 'Exibições', 'Cliques', 'Cupons', 'Avisos confirmados', 'Pedidos pagos', 'Receita'], $rows, 'Sem dados de campanha.');
        echo '<p class="ap-field-help">Receita considera pedidos pagos com clique prévio na campanha. Pedidos PagBank sem ID de cobrança não entram.</p></section>';
    }

    public static function audience()
    {
        $rows = [];
        foreach (agce_interest_summary(100) as $r) $rows[] = [esc_html($r['name']), esc_html(AGCE_INTEREST_TYPES[$r['type']] ?? $r['type']), esc_html($r['status']), (int) $r['n']];
        echo '<section class="ap-card"><h2>Interesse por produto e variação</h2>';
        self::table(['Produto ou variação', 'Tipo', 'Situação', 'Pedidos'], $rows, 'Nenhum pedido de aviso registrado.');
        echo '</section><section class="ap-card"><h2>Preferências confirmadas</h2>';
        $prefs = [];
        foreach (agce_preference_summary() as $key => $total) $prefs[] = [esc_html(AGCE_PREFERENCES[$key]), (int) $total];
        self::table(['Assunto', 'Pessoas'], $prefs, 'Sem preferências.');
        echo '<p class="ap-field-help">Somente totais. Os contatos ficam no Mail Mint.</p></section>';
    }

    public static function check($name, $value, $label, $checked, $disabled = false)
    {
        echo '<label class="ap-checkbox"><input type="checkbox" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '"' . checked($checked, true, false) . disabled($disabled, true, false) . '> ' . esc_html($label) . '</label>';
    }

    public static function settings()
    {
        $s = agce_lead_settings();
        $page = (int) get_option('wp_page_for_privacy_policy');
        $privacy = $page && 'publish' === get_post_status($page);
        if (!$privacy) echo '<p class="ap-feedback" role="status">A política de privacidade não está publicada: os formulários permanecem ocultos mesmo se ativados.</p>';
        echo '<form class="ap-card ap-form-card" method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><h2>Ativação</h2>';
        wp_nonce_field('agce_panel_flags');
        echo '<input type="hidden" name="action" value="agce_panel_flags"><div class="ap-stack">';
        foreach (['enabled' => 'Formulários de aviso e preferências', 'interest' => 'Aviso de preço e contato em produtos disponíveis', 'alerts' => 'Enviar os avisos confirmados quando estoque ou preço mudar', 'mint' => 'Registrar preferências de marketing no Mail Mint'] as $flag => $label) self::check($flag, '1', $label, (bool) $s[$flag]);
        echo '</div><div class="ap-form-actions"><button class="ap-button" type="submit">Salvar ativação</button></div></form>';
        $run = get_option('agce_reconcile_last');
        $hook = (int) get_option('agce_webhook_last');
        echo '<section class="ap-card"><h2>Pagamentos PagBank</h2>';
        self::table(['Indicador', 'Valor'], [
            ['Último webhook processado', esc_html($hook ? wp_date('d/m/Y H:i', $hook) : 'nenhum desde a versão 0.4.0')],
            ['Última reconciliação', esc_html($run ? wp_date('d/m/Y H:i', $run['time']) : 'ainda não registrada')],
            ['Fila / consultados / atualizados / sem resposta', esc_html($run ? "{$run['due']} / {$run['checked']} / {$run['changed']} / {$run['unknown']}" : '—')],
        ], '');
        echo '</section>';
        // Antes: um link para a tela clássica "Resultados de campanhas" do motor.
        if (function_exists('agce_ga4_health')) self::analytics();
    }

    public static function analytics()
    {
        $h = agce_ga4_health();
        $when = static function ($t) { return $t ? esc_html(wp_date('d/m/Y H:i', $t)) : '—'; };
        echo '<section class="ap-card"><h2>Google Analytics 4</h2>';
        if (isset($_GET['invalid'])) echo '<p class="ap-feedback ap-error" role="alert">ID inválido: use o formato G-XXXXXXXXXX. Nada foi alterado.</p>';
        self::table(['Indicador', 'Valor'], [
            ['Propriedade ativa', esc_html($h['id'] ?: 'não configurada')],
            ['Destino alterado em', $when($h['since'])],
            ['Compra confirmada pelo servidor', $h['server'] ? '<span class="ap-badge" data-status="completed">ativa</span>' : '<span class="ap-badge" data-status="pending">inativa</span>'],
            ['Último envio do servidor aceito', $when($h['last'])],
            ['Envios na fila', (int) $h['pending']],
        ], '');
        if (!$h['server']) echo '<p class="ap-field-help">' . esc_html($h['stale_secret_for'] ? 'O segredo guardado é de ' . $h['stale_secret_for'] . ' e não é usado nesta propriedade. ' : 'Sem segredo do Measurement Protocol. ') . 'A compra é enviada pelo navegador quando o cliente abre a página do pedido já pago.</p>';
        echo '<p class="ap-field-help">“Aceito” é a resposta do Google ao envio; a ingestão deve ser conferida nos relatórios em tempo real.</p>';
        echo '<form class="ap-form-card" method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('agce_panel_ga4');
        echo '<input type="hidden" name="action" value="agce_panel_ga4"><div class="ap-form-grid">';
        self::field('ga4_id', 'ID de métricas', $h['id'], 'text', 'Trocar o ID marca um novo corte; compras anteriores não são reenviadas.');
        echo '<label class="ap-field"><span>Segredo do Measurement Protocol</span><input type="password" name="ga4_secret" autocomplete="new-password" placeholder="' . ($h['server'] ? 'configurado' : 'cole o segredo deste fluxo') . '"><small class="ap-field-help">Vazio: mantém o atual.</small></label>';
        echo '</div><div class="ap-form-actions"><button class="ap-button" type="submit">Salvar Analytics</button></div></form></section>';
    }

    /*
     * Seletor com busca, miniatura, disponibilidade e chips. O valor continua no mesmo campo CSV que o motor já grava;
     * sem JavaScript o campo de texto permanece utilizável.
     * Antes: campos "IDs de produtos/variações" digitados à mão e <select multiple> de categorias e marcas.
     */
    public static function picker($name, $label, $type, $csv, $help = '', $wide = true)
    {
        $chips = [];
        foreach (array_filter(array_map('absint', explode(',', $csv))) as $id) {
            $chips[] = agce_pick_item('variation' === $type ? 'product' : $type, $id) ?: ['id' => $id, 'label' => '#' . $id . ' (não encontrado)', 'meta' => '', 'thumb' => ''];
        }
        echo '<div class="ap-field agce-picker' . ($wide ? ' ap-field-wide' : '') . '" data-type="' . esc_attr($type) . '" data-chips="' . esc_attr(wp_json_encode($chips)) . '"><span>' . esc_html($label) . '</span><input type="text" class="agce-picker-value" name="' . esc_attr($name) . '" value="' . esc_attr($csv) . '" aria-label="' . esc_attr($label) . ' (IDs)">';
        if ($help) echo '<small class="ap-field-help">' . esc_html($help) . '</small>';
        echo '</div>';
    }

    public static function field($name, $label, $value, $type = 'text', $help = '', $wide = false)
    {
        echo '<label class="ap-field' . ($wide ? ' ap-field-wide' : '') . '"><span>' . esc_html($label) . '</span><input type="' . esc_attr($type) . '" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '">';
        if ($help) echo '<small class="ap-field-help">' . esc_html($help) . '</small>';
        echo '</label>';
    }

    public static function select($name, $label, $options, $selected, $multiple = false)
    {
        echo '<label class="ap-field"><span>' . esc_html($label) . '</span><select name="' . esc_attr($name) . ($multiple ? '[]" multiple size="6"' : '"') . '>';
        foreach ($options as $value => $text) echo '<option value="' . esc_attr($value) . '"' . (in_array((string) $value, array_map('strval', (array) $selected), true) ? ' selected' : '') . '>' . esc_html($text) . '</option>';
        echo '</select></label>';
    }

    public static function editorPage()
    {
        $id = absint($_GET['id'] ?? 0);
        $post = $id ? get_post($id) : null;
        if ($id && (!$post || 'agce_campaign' !== $post->post_type)) {
            echo '<p class="ap-feedback ap-error">Campanha não encontrada.</p>';
            return;
        }
        $m = static function ($k) use ($id) { return $id ? (string) get_post_meta($id, '_agce_' . $k, true) : ''; };
        $c = $post ? agce_campaign($post) : null;
        $csv = static function ($v) { return array_filter(explode(',', $v)); };
        echo '<div class="ap-page-heading"><div><a href="' . esc_url(self::url()) . '">← Oportunidades</a><h1>' . ($post ? 'Editar campanha' : 'Nova campanha') . '</h1>';
        if ($c) echo '<p>Estado: <span class="ap-badge">' . esc_html(agce_state($c)) . '</span> ' . esc_html(agce_problem($c)) . '</p>';
        echo '</div></div>';
        if (isset($_GET['saved'])) echo '<p class="ap-feedback" role="status">Campanha salva.</p>';

        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('agce_panel_save_' . $id);
        echo '<input type="hidden" name="action" value="agce_panel_save"><input type="hidden" name="id" value="' . (int) $id . '">';

        echo '<section class="ap-card ap-form-card"><h2>Conteúdo</h2><div class="ap-form-grid">';
        echo '<label class="ap-field ap-field-wide"><span>Título</span><input type="text" name="title" required maxlength="120" value="' . esc_attr($post->post_title ?? '') . '"></label>';
        echo '<label class="ap-field ap-field-wide"><span>Texto</span><textarea name="content" rows="4">' . esc_textarea($post->post_content ?? '') . '</textarea></label>';
        self::select('agce[_agce_type]', 'Tipo', AGCE_TYPES, $m('type') ?: 'geral');
        self::field('agce[_agce_coupon]', 'Cupom do WooCommerce', $m('coupon'), 'text', 'Regras e validade vêm do próprio cupom.');
        self::field('agce[_agce_cta_label]', 'Texto do botão', $m('cta_label'));
        self::field('agce[_agce_cta_url]', 'Link do botão', $m('cta_url'), 'url');
        self::field('agce[_agce_whatsapp]', 'WhatsApp (DDI e DDD)', $m('whatsapp'), 'text', 'Se preenchido, substitui o link.');
        self::field('agce[_agce_form]', 'ID de formulário Mail Mint', $m('form'), 'number', 'Opcional; apenas embutido.');
        echo '</div></section>';

        echo '<section class="ap-card ap-form-card"><h2>Agenda e prioridade</h2><div class="ap-form-grid">';
        self::field('agce[_agce_start]', 'Início', $m('start'), 'datetime-local', 'Vazio: imediato.');
        self::field('agce[_agce_end]', 'Término', $m('end'), 'datetime-local', 'Obrigatório em relâmpago e tempo limitado.');
        self::field('agce[_agce_priority]', 'Prioridade (0 a 100)', $m('priority'), 'number');
        self::select('status', 'Publicação', ['draft' => 'Rascunho', 'publish' => 'Publicada'], $post->post_status ?? 'draft');
        echo '</div>';
        self::check('agce[_agce_paused]', '1', 'Pausada', '1' === $m('paused'));
        echo '</section>';

        echo '<section class="ap-card ap-form-card"><h2>Locais e alvo</h2><fieldset class="agce-panel-checks"><legend>Onde aparece</legend>';
        $places = $c ? $c['placements'] : ['product'];
        foreach (AGCE_PLACEMENTS as $key => $label) self::check('agce[_agce_placement][]', $key, $label, in_array($key, $places, true));
        echo '</fieldset><div class="ap-form-grid">';
        self::picker('agce[_agce_products]', 'Produtos', 'product', $m('products'), 'Busque por nome ou SKU. Todos os alvos vazios: loja inteira.');
        self::picker('agce[_agce_variations]', 'Variações', 'variation', $m('variations'), 'Escolha o produto e depois a variação (local “Seletor de variação”).');
        self::picker('agce[_agce_categories]', 'Categorias', 'category', $m('categories'));
        self::picker('agce[_agce_brands]', 'Marcas', 'brand', $m('brands'));
        echo '</div>';
        self::check('agce[_agce_audience]', 'cliente', 'Somente quem está conectado e já comprou', 'cliente' === $m('audience'));
        echo '</section>';

        echo '<section class="ap-card ap-form-card"><h2>Diálogo e frequência</h2><div class="ap-form-grid">';
        self::select('agce[_agce_open]', 'Abertura', ['auto' => 'Abrir sozinho uma vez (home, categoria, produto)', 'click' => 'Somente ao clicar'], $m('open') ?: 'auto');
        self::field('agce[_agce_dismiss_days]', 'Dias sem reabrir após fechar', $m('dismiss_days'), 'number', 'Mínimo de 1.');
        self::field('agce[_agce_max_views]', 'Aberturas automáticas por dia', $m('max_views'), 'number', '0 = sem limite.');
        echo '</div></section>';

        echo '<div class="ap-form-actions ap-sticky-actions"><button class="ap-button" type="submit">Salvar campanha</button>';
        if ($c && ($preview = agce_campaign_summary($post)['preview_url'])) echo '<a class="ap-button ap-secondary" data-agce-preview target="_blank" href="' . esc_url($preview) . '">Prévia responsiva</a>';
        echo '</div></form>';
    }
}
