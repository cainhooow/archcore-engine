<?php
/**
 * Interesse por produto/variação e central de preferências, com confirmação por e-mail (dupla confirmação).
 * Camada própria apenas para o que o Mail Mint não representa; os contatos de marketing ficam no Mail Mint.
 */

defined('ABSPATH') || exit;

const AGCE_INTEREST_TYPES = ['restock' => 'Reposição de estoque', 'size' => 'Disponibilidade do tamanho/variação', 'price' => 'Redução de preço', 'launch' => 'Lançamento', 'interest' => 'Contato sobre o produto', 'prefs' => 'Preferências'];
const AGCE_PREFERENCES = ['promocoes' => 'Promoções', 'relampago' => 'Ofertas por tempo limitado', 'lancamentos' => 'Novidades', 'cupons' => 'Cupons que eu possa usar', 'precos' => 'Mudanças de preço', 'disponibilidade' => 'Reposição de produtos', 'tamanhos' => 'Disponibilidade de tamanhos'];

function agce_lead_settings()
{
    return wp_parse_args((array) get_option('agce_leads_settings', []), ['enabled' => '', 'interest' => '', 'alerts' => '', 'mint' => '']);
}

/** Captura só funciona com política de privacidade publicada. */
function agce_leads_enabled()
{
    $page = (int) get_option('wp_page_for_privacy_policy');
    return agce_lead_settings()['enabled'] && $page && 'publish' === get_post_status($page);
}

/** Administradores podem ver os formulários em pré-visualização; o envio continua bloqueado enquanto desligado. */
function agce_leads_visible()
{
    return agce_leads_enabled() || (isset($_GET['agce_preview']) && current_user_can('manage_woocommerce'));
}

function agce_consent_text($type)
{
    $texts = [
        'restock' => 'Quero receber um aviso por e-mail somente sobre a reposição deste produto.',
        'size' => 'Quero receber um aviso por e-mail somente quando esta variação voltar ao estoque.',
        'price' => 'Quero receber um aviso por e-mail somente se o preço deste produto baixar.',
        'launch' => 'Quero receber um aviso por e-mail somente quando este produto estiver à venda.',
        'interest' => 'Quero ser contatado por e-mail somente sobre este produto.',
        'prefs' => 'Quero receber por e-mail somente os assuntos que marquei. Posso alterar ou cancelar quando quiser.',
    ];
    return $texts[$type] ?? $texts['interest'];
}

/** Avisos que fazem sentido para o produto no estado atual dele. */
function agce_interest_options($product)
{
    $more = (bool) agce_lead_settings()['interest'];
    if (!$product->is_purchasable() && '' === (string) $product->get_price()) return ['launch' => 'Avise-me quando estiver à venda'];
    $options = [];
    if (!$product->is_in_stock()) $options['restock'] = 'Avise-me quando voltar ao estoque';
    elseif ($product->is_type('variable')) $options['size'] = 'Avise-me quando o tamanho/variação escolhido voltar';
    if ($more && (float) $product->get_price() > 0) $options['price'] = 'Avise-me se o preço baixar';
    if ($more && $product->is_in_stock()) $options['interest'] = 'Quero atendimento sobre este produto';
    // Esgotado não volta: sem pedidos de reposição; os já registrados permanecem guardados.
    if (function_exists('agce_sellable_only') && agce_sellable_only()) unset($options['restock'], $options['size']);
    return $options;
}

function agce_privacy_label($type)
{
    return esc_html(agce_consent_text($type)) . ' <a href="' . esc_url((string) get_privacy_policy_url()) . '">Política de privacidade</a>.';
}

function agce_lead_form($product)
{
    if (!agce_leads_visible() || !($options = agce_interest_options($product))) return '';
    agce_assets();
    $field = 'agce-email-' . $product->get_id();
    // Com somente o aviso de variação, o bloco aparece quando uma variação esgotada é escolhida.
    $only_size = ['size'] === array_keys($options);
    ob_start();
    ?>
    <div class="agce-lead-box" data-agce-dialog="Receber um aviso"<?php echo $only_size ? ' data-agce-only-size hidden' : ''; ?>>
        <button type="button" class="agce-trigger" aria-haspopup="dialog">
            <span class="agce-trigger-text"><span class="agce-title"><?php echo $product->is_in_stock() ? 'Receber um aviso sobre este produto' : 'Produto esgotado: quero ser avisado'; ?></span></span>
            <span class="agce-pill">Avisar-me</span>
        </button>
        <div class="agce-sheet" hidden><div class="agce-content">
        <form class="agce-lead" data-agce-product="<?php echo (int) $product->get_id(); ?>">
            <fieldset><legend class="screen-reader-text">Tipo de aviso</legend>
            <?php $first = true; foreach ($options as $type => $label): ?>
                <label class="agce-check" data-agce-option="<?php echo esc_attr($type); ?>"><input type="checkbox" name="types" value="<?php echo esc_attr($type); ?>"<?php checked($first && 'size' !== $type); ?>> <?php echo esc_html($label); ?></label>
            <?php $first = false; endforeach; ?>
            </fieldset>
            <label for="<?php echo esc_attr($field); ?>">Seu e-mail</label>
            <div class="agce-row"><input id="<?php echo esc_attr($field); ?>" type="email" name="email" required maxlength="190" autocomplete="email"><button type="submit">Quero o aviso</button></div>
            <label class="agce-consent"><input type="checkbox" name="consent" required> Quero receber por e-mail somente os avisos marcados sobre este produto. <a href="<?php echo esc_url((string) get_privacy_policy_url()); ?>">Política de privacidade</a>.</label>
            <input type="hidden" name="variation" value="0">
            <input type="text" name="website" class="agce-hp" tabindex="-1" autocomplete="off" aria-hidden="true">
            <?php do_action('mundom_turnstile_widget', 'lead'); ?>
            <p class="agce-status" role="status"></p>
        </form>
        </div></div>
    </div>
    <?php
    return ob_get_clean();
}

function agce_preference_terms($taxonomy)
{
    if (!taxonomy_exists($taxonomy)) return [];
    $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => true, 'parent' => 0, 'number' => 80, 'orderby' => 'name']);
    return is_wp_error($terms) ? [] : array_column(array_map(static function ($t) { return [$t->term_id, $t->name]; }, array_filter($terms, static function ($t) { return 'uncategorized' !== $t->slug && 'sem-categoria' !== $t->slug; })), 1, 0);
}

function agce_preference_fields($data = [])
{
    $data = wp_parse_args($data, ['interests' => [], 'categories' => [], 'brands' => []]);
    $box = static function ($name, $value, $label, $selected) {
        return '<label class="agce-check"><input type="checkbox" name="' . esc_attr($name) . '[]" value="' . esc_attr($value) . '"' . (in_array($value, $selected, false) ? ' checked' : '') . '> ' . esc_html($label) . '</label>';
    };
    $html = '<fieldset class="agce-grid"><legend>O que você quer saber</legend>';
    foreach (AGCE_PREFERENCES as $key => $label) $html .= $box('interests', $key, $label, $data['interests']);
    $html .= '</fieldset>';
    foreach (['categories' => ['product_cat', 'Categorias preferidas'], 'brands' => ['product_brand', 'Marcas preferidas']] as $name => [$taxonomy, $title]) {
        if (!$terms = agce_preference_terms($taxonomy)) continue;
        $html .= '<details' . ($data[$name] ? ' open' : '') . '><summary>' . esc_html($title) . ' (opcional)</summary><fieldset class="agce-grid"><legend class="screen-reader-text">' . esc_html($title) . '</legend>';
        foreach ($terms as $id => $label) $html .= $box($name, $id, $label, $data[$name]);
        $html .= '</fieldset></details>';
    }
    return $html;
}

function agce_preferences_form()
{
    if (!agce_leads_visible()) return '';
    agce_assets();
    return '<div class="agce-prefs-box" data-agce-dialog="Escolha o que quer receber"><button type="button" class="agce-trigger" aria-haspopup="dialog">'
        . '<span class="agce-trigger-text"><span class="agce-title">Receba só o que interessa a você</span></span><span class="agce-pill">Escolher</span></button>'
        . '<div class="agce-sheet" hidden><div class="agce-content"><form class="agce-lead agce-prefs">' . agce_preference_fields()
        . '<label for="agce-pref-email">Seu e-mail</label><div class="agce-row"><input id="agce-pref-email" type="email" name="email" required maxlength="190" autocomplete="email"><button type="submit">Salvar preferências</button></div>'
        . '<label class="agce-consent"><input type="checkbox" name="consent" required> ' . agce_privacy_label('prefs') . '</label>'
        . '<p class="agce-terms">Já cadastrou? Envie o mesmo e-mail para receber o link de edição.</p>'
        . '<input type="text" name="website" class="agce-hp" tabindex="-1" autocomplete="off" aria-hidden="true">' . agce_challenge_widget() . '<p class="agce-status" role="status"></p></form></div></div></div>';
}
add_shortcode('agce_preferencias', static function () {
    do_action('litespeed_tag_add', 'agce');
    return agce_preferences_form();
});

/** Somente valores conhecidos. */
function agce_clean_preferences($raw)
{
    $list = static function ($v) { return is_array($v) ? array_values(array_unique(array_filter($v, 'is_scalar'))) : []; };
    return [
        'interests' => array_values(array_intersect(array_keys(AGCE_PREFERENCES), $list($raw['interests'] ?? []))),
        'categories' => array_values(array_intersect(array_keys(agce_preference_terms('product_cat')), array_map('absint', $list($raw['categories'] ?? [])))),
        'brands' => array_values(array_intersect(array_keys(agce_preference_terms('product_brand')), array_map('absint', $list($raw['brands'] ?? [])))),
    ];
}

function agce_lead_link($action, $token)
{
    return add_query_arg(['agce_lead' => $action, 'token' => $token], home_url('/'));
}

function agce_campaign_from_cookie()
{
    return agce_consent_allows('marketing') ? agce_active_id(absint($_COOKIE['agce_c'] ?? 0)) : 0;
}

/**
 * Grava um pedido pendente. Devolve true quando é preciso enviar a confirmação.
 * Registro já confirmado não muda sem o link recebido por e-mail.
 */
function agce_upsert_interest($email, $type, $product_id, $variation_id, $token, $data, $price)
{
    global $wpdb;
    $table = $wpdb->prefix . 'agce_leads';
    $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE email=%s AND type=%s AND product_id=%d AND variation_id=%d", $email, $type, $product_id, $variation_id));
    if ($row && ('confirmed' === $row->status || ('pending' === $row->status && strtotime($row->sent_at . ' UTC') > time() - DAY_IN_SECONDS))) return false;
    $now = current_time('mysql', true);
    $values = ['status' => 'pending', 'token' => $token, 'consent' => agce_consent_text($type), 'sent_at' => $now, 'confirmed_at' => null, 'notified_at' => null, 'data' => wp_json_encode($data), 'price' => $price];
    if ($row) return (bool) $wpdb->update($table, $values, ['id' => $row->id]);
    return (bool) $wpdb->insert($table, $values + ['email' => $email, 'type' => $type, 'product_id' => $product_id, 'variation_id' => $variation_id, 'created_at' => $now]);
}

function agce_save_lead(WP_REST_Request $request)
{
    global $wpdb;
    $fail = static function ($message, $status = 400) { return new WP_REST_Response(['message' => $message], $status); };
    if (!agce_leads_enabled()) return $fail('Cadastro indisponível.', 403);
    // Resposta idêntica para e-mail novo ou já cadastrado.
    $ok = new WP_REST_Response(['message' => 'Se o e-mail estiver correto, você receberá uma mensagem para confirmar.']);
    if ('' !== (string) $request->get_param('website')) return $ok;
    $challenge = apply_filters('mundom_turnstile_check', true, 'lead');
    if (is_wp_error($challenge)) return $fail($challenge->get_error_message(), 403);
    $email = $request->get_param('email');
    $email = is_string($email) && strlen($email) <= 190 ? strtolower(sanitize_email($email)) : '';
    if (!is_email($email)) return $fail('Informe um e-mail válido.');
    if (!$request->get_param('consent')) return $fail('É necessário autorizar o contato.');
    $types = array_values(array_filter((array) ($request->get_param('types') ?? $request->get_param('type')), 'is_string'));
    $prefs = ['prefs'] === $types;
    $product = null;
    $variation = null;
    $data = ['campaign' => agce_campaign_from_cookie()];
    if ($prefs) {
        $data += agce_clean_preferences($request->get_params());
        if (!$data['interests']) return $fail('Marque ao menos um assunto.');
    } else {
        $product = wc_get_product(absint($request->get_param('product')));
        if (!$product || $product->get_parent_id() || 'publish' !== get_post_status($product->get_id())) return $fail('Produto inválido.');
        if ($id = absint($request->get_param('variation'))) {
            $variation = wc_get_product($id);
            if (!$variation || $variation->get_parent_id() !== $product->get_id() || 'publish' !== $variation->get_status()) return $fail('Variação inválida.');
        }
        $allowed = agce_interest_options($product);
        // Uma variação esgotada também pode ser acompanhada quando o produto como um todo não está.
        if ($variation && !$variation->is_in_stock()) $allowed['size'] = true;
        if (!$types || array_diff($types, array_keys($allowed))) return $fail('Escolha o tipo de aviso.');
        if (in_array('size', $types, true) && (!$variation || $variation->is_in_stock())) return $fail('Escolha um tamanho/variação esgotado.');
    }
    if (!agce_rate_ok('lead', 5, HOUR_IN_SECONDS)) return $fail('Muitas tentativas. Tente mais tarde.', 429);
    // Evita que um endereço de terceiro receba uma sequência de confirmações.
    $per_email = 'agce_mail_' . substr(hash_hmac('sha256', $email, wp_salt()), 0, 32);
    if ((int) get_transient($per_email) >= 4) return $ok;

    $token = bin2hex(random_bytes(32));
    if ($prefs) {
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}agce_leads WHERE email=%s AND type='prefs'", $email));
        if ($row && 'confirmed' === $row->status) {
            if (strtotime($row->sent_at . ' UTC') < time() - HOUR_IN_SECONDS) {
                $wpdb->update($wpdb->prefix . 'agce_leads', ['sent_at' => current_time('mysql', true)], ['id' => $row->id]);
                set_transient($per_email, (int) get_transient($per_email) + 1, DAY_IN_SECONDS);
                wp_mail($email, 'Suas preferências — ' . get_bloginfo('name'), "Para alterar suas escolhas:\n" . agce_lead_link('manage', $row->token) . "\n\nPara cancelar:\n" . agce_lead_link('cancel', $row->token) . "\n");
            }
            return $ok;
        }
    }
    $send = false;
    foreach ($types as $type) {
        $target = $variation ?: $product;
        $variation_id = $variation && in_array($type, ['size', 'price', 'restock'], true) ? $variation->get_id() : 0;
        $price = 'price' === $type ? (float) ($variation_id ? $target->get_price() : $product->get_price()) : null;
        $changed = agce_upsert_interest($email, $type, $product ? $product->get_id() : 0, $variation_id, $token, $data, $price);
        $send = $send || $changed;
        if ($changed && $data['campaign'] && in_array($type, ['price', 'restock', 'size'], true)) agce_count($data['campaign'], 'price' === $type ? 'price_watch' : 'restock_watch');
    }
    if (!$send) return $ok;
    if ($data['campaign']) agce_count($data['campaign'], 'lead');
    set_transient($per_email, (int) get_transient($per_email) + 1, DAY_IN_SECONDS);
    $subject = $prefs ? 'suas preferências' : 'o produto: ' . ($variation ?: $product)->get_name();
    wp_mail($email, 'Confirme seu pedido — ' . get_bloginfo('name'),
        "Recebemos um pedido sobre {$subject}\n\nPara confirmar:\n" . agce_lead_link('confirm', $token) .
        "\n\nSe não foi você, ignore esta mensagem ou cancele:\n" . agce_lead_link('cancel', $token) . "\n");
    return $ok;
}

/** Desafio anti-robô do Core, quando ligado para formulários; sem o Core ou desligado, não imprime nada. */
function agce_challenge_widget(): string
{
    ob_start();
    do_action('mundom_turnstile_widget', 'lead');

    return (string) ob_get_clean();
}

add_action('rest_api_init', static function () {
    register_rest_route('agce/v1', '/lead', ['methods' => 'POST', 'permission_callback' => '__return_true', 'callback' => 'agce_save_lead']);
});

/** Aplica a ação pedida pelo link recebido por e-mail a todos os registros daquele envio. */
function agce_lead_apply($action, $token, $input = [])
{
    global $wpdb;
    $table = $wpdb->prefix . 'agce_leads';
    $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE token=%s", $token));
    foreach ($rows as $row) {
        $data = (array) json_decode((string) $row->data, true);
        if ('cancel' === $action) {
            $wpdb->update($table, ['status' => 'unsubscribed'], ['id' => $row->id]);
            if ('prefs' === $row->type) {
                agce_mint_remove($row->email);
                do_action('agce_preferences_changed', $row->email, $data, 'cancel');
            }
        } elseif ('confirm' === $action && 'pending' === $row->status) {
            $wpdb->update($table, ['status' => 'confirmed', 'confirmed_at' => current_time('mysql', true)], ['id' => $row->id]);
            if (!empty($data['campaign'])) agce_count((int) $data['campaign'], 'lead_confirmed');
            if ('prefs' === $row->type) {
                agce_mint_sync($row->email, $data);
                // Contrato com o serviço de contatos (Marketing Engine), sem dependência direta.
                do_action('agce_preferences_changed', $row->email, $data + ['consent_text' => (string) ($wpdb->get_var($wpdb->prepare("SELECT consent FROM $table WHERE id=%d", $row->id)))], 'confirm');
            }
        } elseif ('manage' === $action && 'prefs' === $row->type && 'confirmed' === $row->status) {
            $clean = agce_clean_preferences($input);
            if (!$clean['interests']) return false;
            $data = array_merge($data, $clean);
            $wpdb->update($table, ['data' => wp_json_encode($data)], ['id' => $row->id]);
            agce_mint_sync($row->email, $data);
            do_action('agce_preferences_changed', $row->email, $data, 'manage');
        }
    }
    return (bool) $rows;
}

/* Confirmação, edição e cancelamento exigem um clique no botão: leitores automáticos de e-mail só fazem GET. */
/* Com o Marketing Engine, usa a identidade da loja; sem ele, a página simples do WordPress. $body já vem escapado. */
function agce_public_page($title, $status, $body)
{
    if (function_exists('agme_public_page')) agme_public_page($title, $status, $body);
    wp_die('<style>label{display:block;margin:6px 0}</style>' . $body, esc_html($title), ['response' => (int) $status]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

add_action('template_redirect', static function () {
    global $wpdb;
    $action = isset($_GET['agce_lead']) ? sanitize_key(wp_unslash($_GET['agce_lead'])) : '';
    if (!in_array($action, ['confirm', 'cancel', 'manage'], true)) return;
    nocache_headers();
    header('Referrer-Policy: no-referrer');
    do_action('litespeed_control_set_nocache', 'agce lead');
    $token = isset($_GET['token']) && is_string($_GET['token']) && preg_match('/^[a-f0-9]{64}$/D', $_GET['token']) ? $_GET['token'] : '';
    $row = $token ? $wpdb->get_row($wpdb->prepare("SELECT id,status,type,data FROM {$wpdb->prefix}agce_leads WHERE token=%s ORDER BY (type='prefs') DESC LIMIT 1", $token)) : null;
    $title = ['confirm' => 'Confirmar pedido', 'cancel' => 'Cancelar avisos', 'manage' => 'Minhas preferências'][$action];
    if (!$row || ('manage' === $action && ('prefs' !== $row->type || 'confirmed' !== $row->status))) agce_public_page($title, 404, '<p>Link inválido ou já substituído.</p>');
    if ('POST' === ($_SERVER['REQUEST_METHOD'] ?? '')) {
        if (!agce_lead_apply($action, $token, wp_unslash($_POST))) agce_public_page($title, 400, '<p>Marque ao menos um assunto.</p>');
        $done = ['confirm' => 'Pedido registrado.', 'cancel' => 'Pronto. Você não receberá avisos sobre este pedido.', 'manage' => 'Preferências atualizadas.'][$action];
        if ('prefs' === $row->type && 'confirm' === $action) $done .= ' <a href="' . esc_url(agce_lead_link('manage', $token)) . '">Alterar preferências</a>';
        agce_public_page($title, 200, '<p>' . $done . '</p>');
    }
    $body = 'manage' === $action ? agce_preference_fields((array) json_decode((string) $row->data, true)) : '<p>' . esc_html($title) . '?</p>';
    $extra = 'manage' === $action ? '<p><a href="' . esc_url(agce_lead_link('cancel', $token)) . '">Cancelar tudo</a></p>' : '';
    agce_public_page($title, 200, '<form method="post">' . $body . '<p><button type="submit">' . esc_html('manage' === $action ? 'Salvar' : $title) . '</button></p></form>' . $extra);
});

/* Direitos do titular pelas ferramentas nativas de privacidade do WordPress. */
add_filter('wp_privacy_personal_data_exporters', static function ($list) {
    $list['agce'] = ['exporter_friendly_name' => 'Avisos e preferências', 'callback' => static function ($email) {
        global $wpdb;
        $data = [];
        foreach ($wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}agce_leads WHERE email=%s", strtolower($email))) as $r) {
            $data[] = ['group_id' => 'agce', 'group_label' => 'Avisos e preferências', 'item_id' => 'agce-' . $r->id, 'data' => [
                ['name' => 'E-mail', 'value' => $r->email], ['name' => 'Produto', 'value' => $r->product_id ? get_the_title($r->variation_id ?: $r->product_id) : ''],
                ['name' => 'Tipo', 'value' => AGCE_INTEREST_TYPES[$r->type] ?? $r->type], ['name' => 'Preferências', 'value' => (string) $r->data], ['name' => 'Situação', 'value' => $r->status], ['name' => 'Consentimento', 'value' => $r->consent], ['name' => 'Data', 'value' => $r->created_at]]];
        }
        return ['data' => $data, 'done' => true];
    }];
    return $list;
});
add_filter('wp_privacy_personal_data_erasers', static function ($list) {
    $list['agce'] = ['eraser_friendly_name' => 'Avisos e preferências', 'callback' => static function ($email) {
        global $wpdb;
        $n = (int) $wpdb->delete($wpdb->prefix . 'agce_leads', ['email' => strtolower($email)]);
        return ['items_removed' => $n > 0, 'items_retained' => false, 'messages' => [], 'done' => true];
    }];
    return $list;
});
