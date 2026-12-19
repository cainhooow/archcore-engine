<?php
defined('ABSPATH') || exit;

add_action('add_meta_boxes_agce_campaign', static function () {
    remove_meta_box('postcustom', 'agce_campaign', 'normal');
    add_meta_box('agce', 'Regras da campanha', 'agce_meta_box', 'agce_campaign', 'normal', 'high');
});

function agce_meta_box($post)
{
    wp_nonce_field('agce_save', 'agce_nonce');
    $v = static function ($k) use ($post) { return (string) get_post_meta($post->ID, '_agce_' . $k, true); };
    $row = static function ($key, $label, $type = 'text', $help = '') use ($v) {
        printf('<p><label><strong>%s</strong><br><input type="%s" class="regular-text" name="agce[_agce_%s]" value="%s"></label>%s</p>',
            esc_html($label), esc_attr($type), esc_attr($key), esc_attr($v($key)), $help ? '<br><span class="description">' . esc_html($help) . '</span>' : '');
    };
    $c = agce_campaign($post);
    echo '<p><strong>Estado atual:</strong> ' . esc_html(agce_state($c)) . (agce_problem($c) ? ' — ' . esc_html(agce_problem($c)) : '') . '</p>';
    echo '<p><label><strong>Tipo</strong><br><select name="agce[_agce_type]">';
    foreach (AGCE_TYPES as $key => $label) echo '<option value="' . esc_attr($key) . '" ' . selected($c['type'], $key, false) . '>' . esc_html($label) . '</option>';
    echo '</select></label><br><span class="description">Relâmpago e tempo limitado exigem término. Relâmpago e redução de preço sem cupom só aparecem com promoção real no WooCommerce.</span></p>';
    echo '<p><label><input type="checkbox" name="agce[_agce_paused]" value="1" ' . checked($v('paused'), '1', false) . '> Pausada</label></p>';
    $row('start', 'Início', 'datetime-local', 'Horário do site. Vazio: imediato.');
    $row('end', 'Fim', 'datetime-local', 'Vazio: sem prazo (nenhuma data é exibida).');
    $row('priority', 'Prioridade (0 a 100)', 'number', 'Só a campanha de maior prioridade aparece em cada local.');
    echo '<fieldset><legend><strong>Locais</strong></legend>';
    foreach (AGCE_PLACEMENTS as $key => $label) echo '<label style="display:inline-block;margin:4px 16px 4px 0"><input type="checkbox" name="agce[_agce_placement][]" value="' . esc_attr($key) . '" ' . checked(in_array($key, $c['placements'], true), true, false) . '> ' . esc_html($label) . '</label>';
    echo '</fieldset>';
    $row('products', 'IDs de produtos', 'text', 'Separados por vírgula. Todos os campos de alvo vazios: loja inteira.');
    $row('categories', 'IDs de categorias', 'text', 'Separados por vírgula.');
    $row('brands', 'IDs de marcas', 'text', 'Separados por vírgula (Produtos → Marcas).');
    $row('variations', 'IDs de variações', 'text', 'Para o local “Seletor de variação”: aparece quando uma delas é escolhida.');
    echo '<p><label><input type="checkbox" name="agce[_agce_audience]" value="cliente" ' . checked($v('audience'), 'cliente', false) . '> Somente quem está conectado e já comprou</label></p>';
    $row('coupon', 'Código de cupom do WooCommerce', 'text', 'Regras, validade e limites vêm do próprio cupom.');
    // function_exists: o cache de PHP pode servir o arquivo principal antigo por alguns segundos apos a troca.
    if (function_exists('agce_coupon_rules') && ($rules = agce_coupon_rules($c['coupon']))) echo '<p class="description"><strong>Condições do cupom salvo:</strong> ' . esc_html($rules) . '</p>';
    $row('cta_label', 'Texto do botão');
    $row('cta_url', 'Link do botão', 'url');
    $row('whatsapp', 'WhatsApp com DDI e DDD', 'text', 'Ex.: 55DDNNNNNNNNN. Se preenchido, substitui o link.');
    $row('form', 'ID do formulário Mail Mint', 'number', 'Opcional. Apenas formulário embutido (popup é ignorado) e com política de privacidade publicada.');
    echo '<p><label><strong>Abertura do diálogo</strong><br><select name="agce[_agce_open]"><option value="auto" ' . selected($c['open'], 'auto', false) . '>Abrir sozinho uma vez (home, categoria e produto)</option><option value="click" ' . selected($c['open'], 'click', false) . '>Somente quando o visitante clicar</option></select></label></p>';
    $row('dismiss_days', 'Dias sem abrir sozinho após fechar', 'number', 'Mínimo de 1 dia. O atalho na página continua disponível.');
    $row('max_views', 'Exibições por visitante por dia', 'number', '0 = sem limite.');
    if ($post->ID && 'auto-draft' !== $post->post_status && agce_campaign_summary($post)['preview_url']) {
        echo '<p><a class="button" target="_blank" href="' . esc_url(admin_url('admin.php?page=agce-preview&campaign=' . $post->ID)) . '">Pré-visualizar em 375, 768 e 1366 px</a></p>';
    }
}

add_action('save_post_agce_campaign', static function ($post_id) {
    if (!isset($_POST['agce_nonce']) || !wp_verify_nonce(sanitize_key(wp_unslash($_POST['agce_nonce'])), 'agce_save') || !current_user_can('manage_woocommerce')) return;
    $input = isset($_POST['agce']) && is_array($_POST['agce']) ? wp_unslash($_POST['agce']) : [];
    if (is_array($input['_agce_placement'] ?? null)) $input['_agce_placement'] = implode(',', array_filter($input['_agce_placement'], 'is_scalar'));
    foreach (array_keys(agce_meta_schema()) as $key) {
        update_post_meta($post_id, $key, wp_slash(is_scalar($input[$key] ?? '') ? (string) ($input[$key] ?? '') : ''));
    }
});

/* Listagem: tipo, estado, locais, prioridade e pausa em um clique. */
add_filter('manage_agce_campaign_posts_columns', static function ($columns) {
    return array_slice($columns, 0, 2, true) + ['agce_type' => 'Tipo', 'agce_state' => 'Estado', 'agce_places' => 'Locais', 'agce_priority' => 'Prioridade'] + $columns;
});
add_action('manage_agce_campaign_posts_custom_column', static function ($column, $post_id) {
    if (0 !== strpos($column, 'agce_')) return;
    $c = agce_campaign(get_post($post_id));
    $values = ['agce_type' => AGCE_TYPES[$c['type']] ?? $c['type'], 'agce_state' => agce_state($c) . (agce_problem($c) ? ' — ' . agce_problem($c) : ''),
        'agce_places' => implode(', ', array_intersect_key(AGCE_PLACEMENTS, array_flip($c['placements']))), 'agce_priority' => $c['priority']];
    echo esc_html($values[$column] ?? '');
}, 10, 2);
add_filter('post_row_actions', static function ($actions, $post) {
    if ('agce_campaign' !== $post->post_type || !current_user_can('manage_woocommerce')) return $actions;
    $paused = agce_campaign($post)['paused'];
    $url = wp_nonce_url(admin_url('admin-post.php?action=agce_toggle&campaign=' . $post->ID), 'agce_toggle_' . $post->ID);
    return $actions + ['agce_toggle' => '<a href="' . esc_url($url) . '">' . ($paused ? 'Ativar' : 'Pausar') . '</a>'];
}, 10, 2);
add_action('admin_post_agce_toggle', static function () {
    $id = absint($_GET['campaign'] ?? 0);
    if (!current_user_can('manage_woocommerce') || 'agce_campaign' !== get_post_type($id)) wp_die('Sem permissão.', '', ['response' => 403]);
    check_admin_referer('agce_toggle_' . $id);
    agce_set_paused($id, !agce_campaign(get_post($id))['paused']);
    // Antes: wp_safe_redirect(admin_url('edit.php?post_type=agce_campaign')); — voltava sempre à lista nativa.
    // Agora respeita a origem para quem pausa/ativa pela tela Oportunidades do ArchPanel.
    wp_safe_redirect(agce_return_url(admin_url('edit.php?post_type=agce_campaign')));
    exit;
});

add_action('admin_menu', static function () {
    add_submenu_page('', 'Pré-visualização de campanha', '', 'manage_woocommerce', 'agce-preview', static function () {
        $post = get_post(absint($_GET['campaign'] ?? 0));
        $url = $post && 'agce_campaign' === $post->post_type ? agce_campaign_summary($post)['preview_url'] : '';
        echo '<div class="wrap"><h1>Pré-visualização</h1>';
        if (!$url) {
            echo '<p>Defina um local ou um alvo para pré-visualizar.</p></div>';
            return;
        }
        echo '<p>Visível somente para administradores; não conta métricas.</p><div style="display:flex;gap:16px;overflow-x:auto;align-items:flex-start">';
        foreach ([375, 768, 1366] as $width) echo '<figure style="margin:0"><figcaption>' . (int) $width . ' px</figcaption><iframe title="Prévia ' . (int) $width . ' px" loading="lazy" width="' . (int) $width . '" height="720" style="border:1px solid #c3c4c7;background:#fff" src="' . esc_url($url) . '"></iframe></figure>';
        echo '</div></div>';
    });
});

add_action('admin_menu', static function () {
    add_submenu_page('woocommerce', 'Resultados de campanhas', 'Resultados de campanhas', 'manage_woocommerce', 'agce-report', 'agce_report_page');
}, 60);

add_action('admin_post_agce_settings', static function () {
    if (!current_user_can('manage_woocommerce')) wp_die('Sem permissão.', '', ['response' => 403]);
    check_admin_referer('agce_settings');
    $flags = [];
    foreach (['enabled', 'interest', 'alerts', 'mint'] as $flag) $flags[$flag] = empty($_POST[$flag]) ? '' : '1';
    update_option('agce_leads_settings', $flags, false);
    $id = strtoupper(sanitize_text_field(wp_unslash($_POST['ga4_id'] ?? '')));
    $secret = sanitize_text_field(wp_unslash($_POST['ga4_secret'] ?? ''));
    agce_ga4_save($id, $secret);
    agce_purge();
    wp_safe_redirect(admin_url('admin.php?page=agce-report'));
    exit;
});

/*
 * Até a 0.6.0 a opção guardava só id e segredo. Agora o segredo fica associado ao ID para o qual foi digitado
 * (deixar o campo vazio preserva o anterior sem reativá-lo em outra propriedade) e a troca de ID marca o corte.
 */
function agce_ga4_save($id, $secret)
{
    $old = wp_parse_args((array) get_option('agce_ga4', []), ['id' => '', 'secret' => '', 'secret_for' => '', 'since' => 0]);
    $id = preg_match('/^G-[A-Z0-9]{6,12}$/D', $id) ? $id : '';
    update_option('agce_ga4', [
        'id' => $id,
        'secret' => $secret ?: $old['secret'],
        'secret_for' => $secret ? $id : ($old['secret'] ? ($old['secret_for'] ?: $old['id']) : ''),
        'since' => $old['id'] && $old['id'] !== $id ? time() : (int) $old['since'],
    ], false);
}

function agce_report_page()
{
    $report = agce_report();
    $settings = agce_lead_settings();
    $ga4 = agce_ga4_settings();
    echo '<div class="wrap"><h1>Resultados de campanhas</h1><p>Contagens agregadas. Pedidos e receita consideram apenas pedidos pagos no WooCommerce com clique prévio na campanha.</p>';
    echo '<table class="widefat striped"><thead><tr>';
    $cols = ['title' => 'Campanha', 'state' => 'Estado', 'impression' => 'Exibições', 'click' => 'Cliques', 'copy' => 'Cópias do cupom', 'coupon' => 'Aplicações do cupom', 'dismiss' => 'Dispensas', 'lead' => 'Pedidos de aviso', 'lead_confirmed' => 'Confirmados', 'orders' => 'Pedidos pagos', 'revenue' => 'Receita (R$)', 'discount' => 'Descontos (R$)'];
    foreach ($cols as $label) echo '<th>' . esc_html($label) . '</th>';
    echo '</tr></thead><tbody>';
    foreach ($report['campaigns'] as $row) {
        echo '<tr>';
        foreach (array_keys($cols) as $key) echo '<td>' . esc_html(in_array($key, ['revenue', 'discount'], true) ? number_format_i18n($row[$key], 2) : $row[$key]) . '</td>';
        echo '</tr>';
    }
    echo '</tbody></table><p class="description">A aplicação do cupom conta qualquer uso do código enquanto a campanha está ativa.</p>';
    echo '<h2>Pedidos de aviso e interesse</h2><ul>';
    foreach ($report['leads'] as $l) echo '<li>' . esc_html("{$l['type']} / {$l['status']}: {$l['n']} pedidos, {$l['people']} e-mails únicos") . '</li>';
    if (!$report['leads']) echo '<li>Nenhum.</li>';
    echo '</ul>';
    if ($report['interests']) {
        echo '<h2>Interesse por produto</h2><table class="widefat striped"><thead><tr><th>Produto/variação</th><th>Tipo</th><th>Situação</th><th>Pedidos</th></tr></thead><tbody>';
        foreach ($report['interests'] as $r) echo '<tr><td>' . esc_html($r['name']) . '</td><td>' . esc_html(AGCE_INTEREST_TYPES[$r['type']] ?? $r['type']) . '</td><td>' . esc_html($r['status']) . '</td><td>' . (int) $r['n'] . '</td></tr>';
        echo '</tbody></table>';
    }
    echo '<h2>Preferências confirmadas</h2><ul>';
    foreach (agce_preference_summary() as $key => $total) echo '<li>' . esc_html(AGCE_PREFERENCES[$key]) . ': ' . (int) $total . '</li>';
    echo '</ul>';
    $run = get_option('agce_reconcile_last');
    $hook = (int) get_option('agce_webhook_last');
    echo '<h2>Pagamentos PagBank</h2><p>Último aviso (webhook) processado desde esta versão: ' . ($hook ? esc_html(wp_date('d/m/Y H:i', $hook)) : 'nenhum') . '.<br>Última reconciliação: '
        . ($run ? esc_html(sprintf('%s — %d na fila, %d consultados, %d atualizados, %d sem resposta%s', wp_date('d/m/Y H:i', $run['time']), $run['due'], $run['checked'], $run['changed'], $run['unknown'], $run['stopped'] ? ' (' . $run['stopped'] . ')' : '')) : 'ainda não registrada') . '.</p>';
    echo '<h2>Captura e avisos</h2><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
    wp_nonce_field('agce_settings');
    echo '<input type="hidden" name="action" value="agce_settings">';
    echo '<p><label><input type="checkbox" name="enabled" ' . checked($settings['enabled'], '1', false) . '> Ativar formulários de aviso e preferências (exige política de privacidade publicada)</label></p>';
    echo '<p><label><input type="checkbox" name="interest" ' . checked($settings['interest'], '1', false) . '> Oferecer também aviso de preço e contato em produtos disponíveis</label></p>';
    echo '<p><label><input type="checkbox" name="alerts" ' . checked($settings['alerts'], '1', false) . '> Enviar os avisos confirmados quando o estoque ou o preço mudar</label></p>';
    // Com o Mail Mint desativado a opção não tem efeito e não é oferecida.
    if (defined('MAIL_MINT_VERSION')) echo '<p><label><input type="checkbox" name="mint" ' . checked($settings['mint'], '1', false) . '> Registrar preferências de marketing confirmadas no Mail Mint (etiquetas “Preferência: …”)</label></p>';
    echo '<h2>Google Analytics 4</h2><p><label>ID de métricas<br><input type="text" name="ga4_id" class="regular-text" placeholder="G-XXXXXXXXXX" value="' . esc_attr($ga4['id']) . '"></label></p>';
    echo '<p><label>Segredo do Measurement Protocol (opcional, para Pix e boleto)<br><input type="password" name="ga4_secret" class="regular-text" autocomplete="new-password" placeholder="' . ($ga4['secret'] ? 'configurado — deixe vazio para manter' : '') . '"></label></p>';
    if (!$ga4['secret'] && $ga4['secret_for'] && $ga4['secret_for'] !== $ga4['id']) echo '<p class="description">Há um segredo guardado para ' . esc_html($ga4['secret_for']) . ', desativado nesta propriedade. Crie um no fluxo de ' . esc_html($ga4['id']) . ' e cole acima; até lá, a compra é enviada pelo navegador na página do pedido.</p>';
    submit_button('Salvar');
    echo '</form></div>';
}

/*
 * Gravações usadas pela tela Oportunidades do ArchPanel (archgti-panel/src/Opportunities.php).
 * Histórico: a tela e estas ações nasceram juntas em includes/panel.php, registradas por `archpanel/register`;
 * ao virar módulo nativo do painel, ficaram aqui apenas as regras e a gravação.
 */
function agce_panel_url($args)
{
    return add_query_arg(['page' => 'archgti-panel'] + $args, admin_url('admin.php'));
}

/** Retorno para a tela do painel quando a ação partiu dela. */
function agce_return_url($fallback)
{
    $referer = (string) wp_get_referer();
    return false !== strpos($referer, 'page=archgti-panel') ? $referer : $fallback;
}

add_action('admin_post_agce_panel_flags', static function () {
    if (!current_user_can('manage_woocommerce')) wp_die('Sem permissão.', '', ['response' => 403]);
    check_admin_referer('agce_panel_flags');
    $flags = [];
    foreach (['enabled', 'interest', 'alerts', 'mint'] as $flag) $flags[$flag] = empty($_POST[$flag]) ? '' : '1';
    update_option('agce_leads_settings', $flags, false);
    agce_purge();
    wp_safe_redirect(agce_panel_url(['route' => 'opportunities', 'view' => 'settings', 'saved' => 1]));
    exit;
});

add_action('admin_post_agce_panel_save', static function () {
    $id = absint($_POST['id'] ?? 0);
    if (!current_user_can('manage_woocommerce') || ($id && 'agce_campaign' !== get_post_type($id))) wp_die('Sem permissão.', '', ['response' => 403]);
    check_admin_referer('agce_panel_save_' . $id);
    $input = isset($_POST['agce']) && is_array($_POST['agce']) ? wp_unslash($_POST['agce']) : [];
    $meta = [];
    foreach (array_keys(agce_meta_schema()) as $key) {
        $value = $input[$key] ?? '';
        $meta[$key] = is_array($value) ? implode(',', array_filter($value, 'is_scalar')) : (is_scalar($value) ? (string) $value : '');
    }
    $title = isset($_POST['title']) && is_string($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '';
    // meta_input grava as regras antes dos ganchos que agendam a limpeza de cache.
    $saved = wp_insert_post(wp_slash([
        'ID' => $id, 'post_type' => 'agce_campaign', 'post_title' => $title,
        'post_content' => isset($_POST['content']) && is_string($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '',
        'post_status' => 'publish' === ($_POST['status'] ?? '') ? 'publish' : 'draft',
        'meta_input' => $meta,
    ]), true);
    if (is_wp_error($saved)) wp_die(esc_html($saved->get_error_message()), '', ['response' => 400, 'back_link' => true]);
    wp_safe_redirect(agce_panel_url(['route' => 'opportunity', 'id' => $saved, 'saved' => 1]));
    exit;
});
