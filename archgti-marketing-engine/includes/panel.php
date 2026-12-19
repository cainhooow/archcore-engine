<?php
/**
 * Área "Marketing" da ArchPanel, registrada pela API de extensão (`archpanel/register`):
 * nenhum arquivo do painel é alterado. As regras continuam nos serviços deste plugin.
 */

defined('ABSPATH') || exit;

const AGME_CAP = 'manage_woocommerce';

add_action('archpanel/register', static function ($registry) {
    $registry->route('marketing', ['label' => 'Marketing', 'capability' => AGME_CAP, 'icon' => 'pages', 'render' => 'agme_panel_render']);
});

/** Produtos em promoção e disponíveis para a mensagem de teste. */
function agme_sample_products($limit = 2)
{
    $out = [];
    foreach (array_slice((array) wc_get_product_ids_on_sale(), 0, 80) as $id) {
        $p = wc_get_product($id);
        if ($p && !$p->get_parent_id() && agme_product_data($id) && $p->get_image_id()) $out[] = $id;
        if (count($out) >= $limit) break;
    }
    return $out;
}

/**
 * Mensagem de teste com dados sintéticos, somente para endereços da lista de teste.
 * @return int|WP_Error id na fila
 */
function agme_send_test($email, $key = '', $when = 0)
{
    $email = agme_email($email);
    if (!$email || !in_array($email, agme_test_recipients(), true)) return new WP_Error('agme_test', 'Endereço fora da lista de teste.');
    $id = agme_upsert_contact($email, ['first_name' => 'Cliente Teste', 'source' => 'teste']);
    agme_add_group($id, 'list', 'Teste interno');
    return agme_enqueue($id, $key ?: 'test:' . $id . ':' . wp_generate_password(12, false), [
        'subject' => '[ARCHGTI TEST] {{nome|Olá}}, ofertas selecionadas', 'campaign' => 'archgti-teste',
        'blocks' => [
            ['type' => 'heading', 'value' => 'Olá, {{nome|cliente}}!'],
            ['type' => 'text', 'value' => 'Separamos alguns produtos em promoção na {{loja}} para você.'],
            ['type' => 'products', 'ids' => agme_sample_products()],
            ['type' => 'button', 'value' => 'Ver a loja', 'url' => home_url('/')],
        ],
    ], 'test', $when);
}

function agme_panel_url($view = '', $args = [])
{
    return add_query_arg(['page' => 'archgti-panel', 'route' => 'marketing'] + ($view ? ['view' => $view] : []) + $args, admin_url('admin.php'));
}

function agme_form($do, $inner)
{
    return '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" style="display:inline"><input type="hidden" name="action" value="agme_panel"><input type="hidden" name="do" value="' . esc_attr($do) . '">' . wp_nonce_field('agme_panel', '_wpnonce', true, false) . $inner . '</form>';
}

function agme_panel_render()
{
    if (!current_user_can(AGME_CAP)) return;
    $views = ['' => 'Visão geral', 'templates' => 'Modelos de e-mail', 'campaigns' => 'Campanhas', 'automations' => 'Automações', 'segments' => 'Segmentos', 'health' => 'Saúde de entrega', 'queue' => 'Fila de envio', 'contacts' => 'Contatos', 'settings' => 'Envio e teste'];
    $view = isset($_GET['view']) ? sanitize_key(wp_unslash($_GET['view'])) : '';
    $editing = 'editor' === $view || ('automations' === $view && !empty($_GET['id']));
    if (!$editing && !isset($views[$view])) $view = '';
    echo '<style>.agme-tabs{display:flex;gap:8px;flex-wrap:wrap;margin:0 0 16px}.agme-scroll{overflow-x:auto}.agme-scroll table{width:100%;border-collapse:collapse}.agme-scroll td,.agme-scroll th{padding:8px;text-align:left;border-bottom:1px solid #8884;vertical-align:top;overflow-wrap:anywhere}@media(max-width:700px){.agme-scroll thead{display:none}.agme-scroll table,.agme-scroll tbody,.agme-scroll tr,.agme-scroll td{display:block;width:100%;box-sizing:border-box}.agme-scroll td{border:0;padding:4px 0}.agme-scroll tr{border-bottom:1px solid #8884;padding:8px 0}}.agme-fields label{display:block;margin:0 0 12px}.agme-fields input:not([type=hidden]),.agme-fields select,.agme-fields textarea{display:block;width:100%;max-width:32rem;box-sizing:border-box}</style>';
    echo '<h1>Marketing</h1>';
    // No editor o espaço é da área de trabalho: a volta é pelo botão "Modelos".
    if ($editing) echo '<style>.ap-app h1{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)}</style>';
    else {
        echo '<nav class="agme-tabs" aria-label="Seções de marketing">';
        foreach ($views as $key => $label) echo '<a class="button' . ($key === $view ? ' button-primary' : '') . '" href="' . esc_url(agme_panel_url($key)) . '">' . esc_html($label) . '</a>';
        echo '</nav>';
    }
    if (isset($_GET['msg'])) echo '<div class="notice notice-info" role="status"><p>' . esc_html(sanitize_text_field(wp_unslash($_GET['msg']))) . '</p></div>';
    echo '<section class="' . ($editing ? 'agme-editor-section' : 'ap-card') . '">';
    call_user_func('agme_view_' . ($view ?: 'overview'));
    echo '</section>';
}

function agme_view_automations()
{
    echo '<div id="agme-auto" data-view="automations"><p>Carregando…</p><noscript>As automações precisam de JavaScript.</noscript></div>';
}

function agme_view_segments()
{
    echo '<div id="agme-auto" data-view="segments"><p>Carregando…</p><noscript>Os segmentos precisam de JavaScript.</noscript></div>';
}

function agme_view_overview()
{
    global $wpdb;
    $q = agme_queue_health();
    $n = static function ($keys) use ($q) { return array_sum(array_intersect_key($q['counts'], array_flip($keys))); };
    echo '<p><strong>' . ('live' === agme_settings()['mode'] ? 'Envios ativos.' : 'Modo de teste: os clientes ainda não recebem mensagens.') . '</strong></p><ul>';
    echo '<li>Contatos: ' . (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . agme_table('contacts')) . '</li>';
    echo '<li>Mensagens enviadas: ' . (int) $n(['accepted']) . '</li><li>Aguardando envio: ' . (int) $n(['queued', 'retry', 'sending']) . '</li><li>Com problema: ' . (int) $n(['failed', 'ambiguous']) . '</li>';
    echo '<li>Último envio: ' . esc_html($q['last_accepted'] ? get_date_from_gmt($q['last_accepted'], 'd/m/Y H:i') : 'nenhum') . '</li></ul>';
}

function agme_feedback_form()
{
    echo '<details><summary>Registrar devolução ou reclamação</summary><p>Abra o aviso recebido na caixa do remetente, copie o código-fonte (“mostrar original”) e cole abaixo. Devolução definitiva e reclamação bloqueiam novos envios ao endereço.</p><div class="agme-fields">'
        . agme_form('feedback', '<label>Código-fonte do aviso<textarea name="raw" rows="8" required></textarea></label><button class="button">Registrar aviso</button>') . '</div></details>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

function agme_view_queue()
{
    agme_feedback_form();
    global $wpdb;
    $page = max(1, absint($_GET['paged'] ?? 1));
    $rows = $wpdb->get_results($wpdb->prepare('SELECT m.id,m.subject,m.campaign,m.purpose,m.status,m.feedback,m.attempts,m.detail,m.updated_at,c.email FROM ' . agme_table('messages') . ' m LEFT JOIN ' . agme_table('contacts') . ' c ON c.id=m.contact_id ORDER BY m.id DESC LIMIT 25 OFFSET %d', ($page - 1) * 25), ARRAY_A);
    if (!$rows) { echo '<p>Nenhuma mensagem. Use "Envio e teste" para mandar uma mensagem de teste.</p>'; return; }
    echo '<div class="agme-scroll" tabindex="0"><table><thead><tr><th>Mensagem</th><th>Destinatário</th><th>Situação</th><th>Ações</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $actions = '';
        $id = '<input type="hidden" name="id" value="' . (int) $r['id'] . '">';
        if (in_array($r['status'], ['queued', 'retry', 'held'], true)) $actions .= agme_form('cancel', $id . '<button class="button">Cancelar</button>');
        if (in_array($r['status'], ['failed', 'ambiguous', 'held'], true)) $actions .= ' ' . agme_form('requeue', $id . '<button class="button"' . ('ambiguous' === $r['status'] ? ' onclick="return confirm(\'Esta mensagem pode já ter sido entregue. Enviar de novo?\')"' : '') . '>Reenviar</button>');
        echo '<tr><td>' . esc_html($r['subject']) . '<br><small>' . esc_html(get_date_from_gmt($r['updated_at'], 'd/m H:i')) . '</small></td><td>' . esc_html($r['email'] ?: 'removido') . '</td><td>'
            . esc_html((AGME_STATUS_LABELS[$r['status']] ?? $r['status']) . (isset(AGME_FEEDBACK_LABELS[$r['feedback']]) ? ' · ' . AGME_FEEDBACK_LABELS[$r['feedback']] : '')) . '</td><td>' . $actions . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    echo '</tbody></table></div><p>' . ($page > 1 ? '<a href="' . esc_url(agme_panel_url('queue', ['paged' => $page - 1])) . '">Anterior</a> ' : '') . (25 === count($rows) ? '<a href="' . esc_url(agme_panel_url('queue', ['paged' => $page + 1])) . '">Próxima</a>' : '') . '</p>';
}

function agme_view_contacts()
{
    $q = isset($_GET['q']) ? sanitize_text_field(wp_unslash($_GET['q'])) : '';
    $page = max(1, absint($_GET['paged'] ?? 1));
    $review = !empty($_GET['review']);
    $result = agme_search_contacts($q, $page, 25, $review);
    echo '<form method="get"><input type="hidden" name="page" value="archgti-panel"><input type="hidden" name="route" value="marketing"><input type="hidden" name="view" value="contacts"><label>Buscar por nome ou e-mail <input type="search" name="q" value="' . esc_attr($q) . '"></label> <label style="display:inline-block"><input type="checkbox" name="review" value="1"' . checked($review, true, false) . '> Somente em revisão</label> <button class="button">Buscar</button></form>';
    if (!$result['items']) { echo '<p>Nenhum contato encontrado.</p>'; return; }
    if ($review) echo '<p>Contatos importados não recebem promoções até a revisão. Só pode ser liberado quem já tem consentimento registrado e nenhuma supressão; os demais precisam de nova adesão.</p><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="agme_panel"><input type="hidden" name="do" value="review">' . wp_nonce_field('agme_panel', '_wpnonce', true, false);
    echo '<p>' . (int) $result['total'] . ' contato(s).</p><div class="agme-scroll" tabindex="0"><table><thead><tr><th>Contato</th><th>Consentimento</th><th>Pode receber promoções</th></tr></thead><tbody>';
    foreach ($result['items'] as $c) {
        $state = ['granted' => 'concedido', 'revoked' => 'revogado', 'unknown' => 'desconhecido'][agme_consent_state($c['id'])];
        $why = agme_suppressions($c['email']);
        $pick = '';
        if ($review) {
            $proof = '';
            foreach (agme_timeline($c['id']) as $row) if ('marketing' === $row['purpose']) $proof = $row['source'] . ', ' . get_date_from_gmt($row['occurred_at'], 'd/m/Y H:i') . ': ' . $row['evidence'];
            $pick = '<label><input type="checkbox" name="ids[]" value="' . (int) $c['id'] . '"> <span class="screen-reader-text">Selecionar ' . esc_html($c['email']) . '</span></label> ';
        }
        echo '<tr><td>' . $pick . esc_html($c['email']) . '<br><small>' . esc_html(trim($c['first_name'] . ' ' . $c['last_name']) . ' · ' . $c['source']) . '</small></td><td>' . esc_html($state . ($c['review_required'] ? ' (em revisão)' : '') . ($why ? ' · suprimido: ' . implode(', ', $why) : '')) . ($review ? '<br><small>' . esc_html($proof ?: 'Sem prova registrada.') . '</small>' : '') . '</td><td>' . (agme_can_market($c['email']) ? 'Sim' : 'Não') . '</td></tr>';
    }
    echo '</tbody></table></div>';
    if ($review) echo '<p><button class="button button-primary" name="decision" value="release" onclick="return confirm(\'Liberar os selecionados para receber promoções?\')">Liberar selecionados</button> <button class="button" name="decision" value="block" onclick="return confirm(\'Bloquear os selecionados?\')">Bloquear selecionados</button></p></form>';
    echo '<p>' . ($page > 1 ? '<a href="' . esc_url(agme_panel_url('contacts', ['q' => $q, 'review' => (int) $review, 'paged' => $page - 1])) . '">Anterior</a> ' : '') . ($page * 25 < $result['total'] ? '<a href="' . esc_url(agme_panel_url('contacts', ['q' => $q, 'review' => (int) $review, 'paged' => $page + 1])) . '">Próxima</a>' : '') . '</p>';
}

function agme_view_settings()
{
    $s = agme_settings();
    $field = static function ($name, $label, $type = 'text') use ($s) {
        return '<label>' . esc_html($label) . '<input type="' . $type . '" name="' . esc_attr($name) . '" value="' . esc_attr($s[$name]) . '"></label>';
    };
    $options = '';
    foreach (agme_transports() as $key => $t) $options .= '<option value="' . esc_attr($key) . '"' . selected($s['transport'], $key, false) . '>' . esc_html($t['label']) . '</option>';
    $inner = '<label>Forma de envio<select name="transport">' . $options . '</select></label>' . $field('from_name', 'Nome do remetente') . $field('from_email', 'E-mail do remetente', 'email') . $field('reply_to', 'Responder para', 'email')
        . '<label>Endereços de teste (um por linha)<textarea name="test_recipients" rows="3">' . esc_textarea($s['test_recipients']) . '</textarea></label>'
          . $field('batch', 'Mensagens por lote', 'number') . $field('hourly', 'Limite por hora', 'number') . $field('test_daily', 'Limite de testes por dia', 'number') . '<button class="button button-primary">Salvar</button>';
    $inner = str_replace('<button class="button button-primary">Salvar</button>', '<label>Inscrição aberta ao público (somente o pedido de confirmação é enviado; campanhas seguem o modo de envio)<select name="public_signup"><option value="0">Não</option><option value="1"' . selected((int) $s['public_signup'], 1, false) . '>Sim</option></select></label><label>Formulário de inscrição no rodapé<select name="signup_footer"><option value="0">Não</option><option value="1"' . selected((int) $s['signup_footer'], 1, false) . '>Sim</option></select></label><label>Inscrição e preferências na Minha conta<select name="signup_account"><option value="0">Não</option><option value="1"' . selected((int) $s['signup_account'], 1, false) . '>Sim</option></select></label><label>Pedir no checkout autorização para avaliação<select name="review_optin_checkout"><option value="0">Não</option><option value="1"' . selected((int) $s['review_optin_checkout'], 1, false) . '>Sim (caixa desmarcada)</option></select></label>' . $field('review_alert_to', 'Atendimento em modo real: e-mail para avaliações negativas (vazio desliga; em teste vai para suporte@archgti.com.br)', 'email') . $field('review_alert_max', 'Avisar quando a nota for até (1 a 4)', 'number') . '<button class="button button-primary">Salvar</button>', $inner);
    $brand = agme_brand();
    $raw = (array) get_option('agme_settings', []);
    $input = static function ($name, $label, $value, $type = 'text') { return '<label>' . esc_html($label) . '<input type="' . $type . '" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '"></label>'; };
    $fonts = '';
    foreach (AGME_FONTS as $key => $stack) $fonts .= '<option value="' . esc_attr($key) . '"' . selected($brand['font_key'], $key, false) . '>' . esc_html(ucfirst($key)) . '</option>';
    $inner = str_replace('<button class="button button-primary">Salvar</button>', '', $inner) . '<h2>Aparência dos e-mails</h2>' . $input('brand_logo', 'Logo (endereço da imagem)', $brand['logo'], 'url') . '<label>Fonte<select name="brand_font">' . $fonts . '</select></label>';
    foreach (['brand_bg' => 'Fundo externo', 'brand_surface' => 'Fundo do conteúdo', 'brand_text' => 'Texto', 'brand_muted' => 'Texto secundário', 'brand_accent' => 'Botões', 'brand_on_accent' => 'Texto dos botões'] as $key => $label) $inner .= $input($key, $label, $brand[substr($key, 6)], 'color');
    $inner .= $input('brand_header_text', 'Frase no cabeçalho', $brand['header_text']) . $input('brand_title', 'Nome em destaque no rodapé', $brand['title']) . $input('brand_legal_name', 'Nome após o ©', $brand['legal_name']) . $input('brand_footer_text', 'Texto do rodapé', $brand['footer_text']);
    foreach (AGME_SOCIAL as $key => $label) $inner .= $input("social_$key", $label . ' (endereço)', $raw["social_$key"] ?? '', 'url');
    $inner .= $input('brand_signature', 'Assinatura institucional', $brand['signature']) . $input('brand_signature_url', 'Link da assinatura', $brand['signature_url'], 'url') . '<label>Posição do link<select name="brand_signature_separate"><option value="0">No último trecho da assinatura</option><option value="1"' . selected($brand['signature_separate'], true, false) . '>Endereço ao lado, sem alterar a assinatura</option></select></label><button class="button button-primary">Salvar</button>';
    echo '<div class="agme-fields">' . agme_form('save', $inner) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    if ($list = agme_test_recipients()) {
        $to = '';
        foreach ($list as $email) $to .= '<option>' . esc_html($email) . '</option>';
        echo '<h2>Enviar teste</h2><div class="agme-fields">' . agme_form('test', '<label>Para<select name="email">' . $to . '</select></label><button class="button">Enviar mensagem de teste</button>') . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
}

/** @return string mensagem para o administrador */
function agme_panel_apply($do, $input)
{
    if ('review' === $do) {
        $ids = array_slice(array_unique(array_map('absint', (array) ($input['ids'] ?? []))), 0, 100);
        $done = 0;
        foreach ($ids as $id) $done += agme_review_contact($id, sanitize_key($input['decision'] ?? '')) ? 1 : 0;
        return $ids ? sprintf('%d de %d contato(s) atualizado(s). Os demais não atendem aos requisitos.', $done, count($ids)) : 'Nenhum contato selecionado.';
    }
    if ('feedback' === $do) return agme_ingest_feedback((string) ($input['raw'] ?? ''), 'aviso colado no painel')['message'];
    if ('cancel' === $do) return agme_cancel(absint($input['id'] ?? 0)) ? 'Mensagem cancelada.' : 'A mensagem não pode mais ser cancelada.';
    if ('requeue' === $do) return agme_requeue(absint($input['id'] ?? 0)) ? 'Mensagem de volta à fila.' : 'A mensagem não pode ser reenviada.';
    if ('test' === $do) {
        $r = agme_send_test(sanitize_email($input['email'] ?? ''));
        return is_wp_error($r) ? $r->get_error_message() : 'Teste colocado na fila.';
    }
    if ('save' === $do) {
        $current = agme_settings();
        $new = [
            'transport' => isset(agme_transports()[$input['transport'] ?? '']) ? $input['transport'] : 'wp_mail',
            'from_name' => sanitize_text_field(str_replace(['<', '>'], '', $input['from_name'] ?? '')),
            'from_email' => agme_email($input['from_email'] ?? ''), 'reply_to' => agme_email($input['reply_to'] ?? ''),
            'test_recipients' => implode("\n", array_slice(array_filter(array_map('agme_email', preg_split('/[\s,;]+/', (string) ($input['test_recipients'] ?? '')))), 0, 5)),
            'batch' => max(1, min(50, absint($input['batch'] ?? 20))), 'hourly' => max(1, min(1000, absint($input['hourly'] ?? 100))), 'test_daily' => max(1, min(AGME_TEST_CAP, absint($input['test_daily'] ?? 10))),
        ];
        if (isset($input['review_alert_to'])) $new += ['review_alert_to' => agme_email($input['review_alert_to']), 'review_alert_max' => max(1, min(4, absint($input['review_alert_max'] ?? 2)))];
        if (isset($input['review_optin_checkout'])) $new['review_optin_checkout'] = '1' === (string) $input['review_optin_checkout'] ? 1 : 0;
        foreach (['public_signup', 'signup_footer', 'signup_account'] as $flag) if (isset($input[$flag])) $new[$flag] = '1' === (string) $input[$flag] ? 1 : 0;
        $new += agme_clean_brand($input);
        // O modo real não é alterável por este formulário; opções ausentes do envio são preservadas.
        update_option('agme_settings', $new + $current, false);
        return 'Configurações salvas.';
    }
    return 'Ação desconhecida.';
}

add_action('admin_post_agme_panel', static function () {
    if (!current_user_can(AGME_CAP)) wp_die('Sem permissão.', '', ['response' => 403]);
    check_admin_referer('agme_panel');
    $input = wp_unslash($_POST);
    $do = sanitize_key($input['do'] ?? '');
    if (0 === strpos($do, 'campaign_')) {
        [$msg, $campaign] = agme_campaign_panel($do, $input);
        wp_safe_redirect(agme_panel_url('campaigns', ['id' => $campaign, 'msg' => rawurlencode($msg)]));
        exit;
    }
    $msg = agme_panel_apply($do, $input);
    if ('review' === $do) {
        wp_safe_redirect(agme_panel_url('contacts', ['review' => 1, 'msg' => rawurlencode($msg)]));
        exit;
    }
    wp_safe_redirect(agme_panel_url('save' === $do || 'test' === $do ? 'settings' : 'queue', ['msg' => rawurlencode($msg)]));
    exit;
});
