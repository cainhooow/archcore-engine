<?php
if (!defined('ABSPATH')) {
    exit;
}

// Geographic eligibility, kept apart from rate pricing (SHIPPING-ELIGIBILITY-01).

// Vale do Ribeira. The merchant edits this in WooCommerce > Settings > Shipping.
const DELIREVEY_PICKUP_DEFAULT = '11800000-11999999';

function delirevey_bairro_key($value, $strip_generic = false)
{
    $value = mb_strtolower(trim((string) $value), 'UTF-8');
    $value = preg_replace('/[^a-z0-9]+/', ' ', remove_accents($value));
    $value = trim($value);
    return $strip_generic
        ? preg_replace('/^(?:(?:jardim|jd|vila|vl|parque|pq|bairro|conjunto|residencial) )+/', '', $value)
        : $value;
}

function delirevey_rules()
{
    $rules = [];
    foreach (get_posts(['post_type' => 'motorista_regra', 'posts_per_page' => -1, 'post_status' => 'publish']) as $post) {
        $rules[$post->ID] = [
            'start'   => delirevey_postcode(get_post_meta($post->ID, '_cep_inicial', true)),
            'end'     => delirevey_postcode(get_post_meta($post->ID, '_cep_final', true)),
            'price'   => (float) get_post_meta($post->ID, '_valor_frete', true),
            'bairros' => array_values(array_filter(array_map('trim', array_map('strval', (array) get_post_meta($post->ID, '_bairros_responsaveis', true))))),
        ];
    }
    return $rules;
}

/**
 * At most one rule per destination. Status: ok, outside, need_neighborhood, unknown_neighborhood.
 */
function delirevey_resolve(array $rules, $postcode, $neighborhood)
{
    $postcode = delirevey_postcode($postcode);
    $candidates = array_filter($rules, function ($rule) use ($postcode) {
        return $postcode !== '' && $rule['start'] !== '' && $rule['end'] !== ''
            && strcmp($postcode, $rule['start']) >= 0 && strcmp($postcode, $rule['end']) <= 0;
    });
    if (!$candidates) {
        return ['status' => 'outside', 'rule' => null];
    }
    $by_bairro = array_filter($candidates, function ($rule) {
        return (bool) $rule['bairros'];
    });
    if (!$by_bairro) {
        uasort($candidates, function ($a, $b) {
            return $a['price'] <=> $b['price'];
        });
        return ['status' => 'ok', 'rule' => array_key_first($candidates)];
    }
    if (delirevey_bairro_key($neighborhood) === '') {
        return ['status' => 'need_neighborhood', 'rule' => null];
    }
    foreach ([false, true] as $strip) {
        $wanted = delirevey_bairro_key($neighborhood, $strip);
        $found = [];
        foreach ($by_bairro as $id => $rule) {
            foreach ($rule['bairros'] as $name) {
                if ($wanted !== '' && delirevey_bairro_key($name, $strip) === $wanted) {
                    $found[$id] = true;
                }
            }
        }
        if (count($found) === 1) {
            return ['status' => 'ok', 'rule' => array_key_first($found)];
        }
    }
    return ['status' => 'unknown_neighborhood', 'rule' => null];
}

function delirevey_pickup_allowed($postcode, $country = 'BR')
{
    $postcode = delirevey_postcode($postcode);
    if ($postcode === '' || !in_array(strtoupper((string) $country), ['', 'BR'], true)) {
        return false;
    }
    $setting = (string) get_option('delirevey_pickup_ranges', DELIREVEY_PICKUP_DEFAULT);
    if (trim($setting) === '') {
        $setting = DELIREVEY_PICKUP_DEFAULT;
    }
    preg_match_all('/(\d{5})-?(\d{3})(?:\s*(?:-|a|até)\s*(\d{5})-?(\d{3}))?/u', $setting, $ranges, PREG_SET_ORDER);
    foreach ($ranges as $range) {
        $start = $range[1] . $range[2];
        $end = isset($range[3]) ? $range[3] . $range[4] : $start;
        if (strcmp($postcode, $start) >= 0 && strcmp($postcode, $end) <= 0) {
            return true;
        }
    }
    return false;
}

function delirevey_is_pickup($method_id)
{
    return in_array($method_id, ['local_pickup', 'pickup_location'], true);
}

// Applies to quotes, cart, checkout, Store API and the product simulator.
add_filter('woocommerce_package_rates', function ($rates, $package) {
    $destination = $package['destination'] ?? [];
    if (!delirevey_pickup_allowed($destination['postcode'] ?? '', $destination['country'] ?? 'BR')) {
        foreach ($rates as $key => $rate) {
            if (delirevey_is_pickup($rate->get_method_id())) {
                unset($rates[$key]);
            }
        }
    }
    return $rates;
}, 1000, 2);

// Last barrier: a stale session or forged method never becomes an order.
add_action('woocommerce_checkout_create_order', function ($order) {
    $postcode = $order->get_shipping_postcode() ?: $order->get_billing_postcode();
    $country = $order->get_shipping_country() ?: $order->get_billing_country();
    foreach ($order->get_shipping_methods() as $item) {
        $rule = (int) $item->get_meta('regra_id');
        $denied = delirevey_is_pickup($item->get_method_id()) && !delirevey_pickup_allowed($postcode, $country);
        if ($item->get_method_id() === 'motorista') {
            $rules = delirevey_rules();
            $neighborhood = (string) $order->get_meta('_shipping_neighborhood', true);
            $shipping_postcode = delirevey_postcode($order->get_shipping_postcode());
            $billing_postcode = delirevey_postcode($order->get_billing_postcode());
            if ($neighborhood === '' && ($shipping_postcode === '' || $shipping_postcode === $billing_postcode)) {
                $neighborhood = (string) $order->get_meta('_billing_neighborhood', true);
            }
            $resolved = delirevey_resolve($rules, $postcode, $neighborhood);
            $denied = strtoupper((string) $country) !== 'BR'
                || $resolved['status'] !== 'ok'
                || (int) $resolved['rule'] !== $rule;
        }
        if ($denied) {
            throw new Exception('A forma de entrega escolhida não atende este endereço. Atualize a página e escolha outra opção.');
        }
    }
}, 20);

// Whenever the CEP is split by neighbourhood, the customer types it right there and sees the price.
function delirevey_hint($postcode, $neighborhood)
{
    $rules = delirevey_rules();
    $status = delirevey_resolve($rules, $postcode, $neighborhood)['status'];
    $names = delirevey_bairro_names($rules, $postcode);
    if ($status === 'outside' || !$names) {
        return '';
    }
    $messages = [
        'need_neighborhood'    => 'Entrega local: digite seu bairro para ver o valor.',
        'unknown_neighborhood' => 'Não encontramos esse bairro na entrega local. Confira o nome ou escolha outra opção de entrega.',
        'ok'                   => 'Entrega calculada para o seu bairro. Para outro bairro, altere abaixo.',
    ];
    $id = 'delirevey-bairros-' . wp_unique_id();
    $html = '<div class="delirevey-bairro" data-cep="' . esc_attr(delirevey_postcode($postcode)) . '">'
        . '<p role="status">' . esc_html($messages[$status]) . '</p>'
        . '<input type="text" class="input-text" list="' . $id . '" value="' . esc_attr($neighborhood) . '" placeholder="Seu bairro" aria-label="Seu bairro" autocomplete="off" maxlength="80">'
        . '<button type="button" class="button">Ver valor</button><datalist id="' . $id . '">';
    foreach ($names as $name) {
        $html .= '<option value="' . esc_attr($name) . '"></option>';
    }
    return $html . '</datalist></div>';
}

function delirevey_bairro_names(array $rules, $postcode = null)
{
    $cep = $postcode === null ? null : delirevey_postcode($postcode);
    $names = [];
    foreach ($rules as $rule) {
        if ($cep === null || ($cep !== '' && $rule['start'] !== '' && strcmp($cep, $rule['start']) >= 0 && strcmp($cep, $rule['end']) <= 0)) {
            foreach ($rule['bairros'] as $name) {
                $names[] = mb_convert_case($name, MB_CASE_TITLE, 'UTF-8');
            }
        }
    }
    sort($names);
    return array_values(array_unique($names));
}

// No nonce: product pages are cached; it only writes the visitor's own session.
function delirevey_save_neighborhood($postcode, $neighborhood)
{
    $postcode = delirevey_postcode($postcode);
    if ($postcode === '' || !WC()->session || !WC()->customer) {
        return false;
    }
    if (!WC()->session->has_session()) {
        WC()->session->set_customer_session_cookie(true);
    }
    $data = [];
    foreach (['billing', 'shipping'] as $prefix) {
        if (delirevey_postcode(WC()->customer->{"get_{$prefix}_postcode"}()) !== $postcode) {
            WC()->customer->{"set_{$prefix}_postcode"}(substr($postcode, 0, 5) . '-' . substr($postcode, 5));
            WC()->customer->{"set_{$prefix}_city"}('');
        }
        WC()->customer->{"set_{$prefix}_country"}('BR');
        $data[$prefix . '_neighborhood'] = mb_substr(delirevey_address_text($neighborhood), 0, 80);
    }
    // O bairro vale para este CEP, não para a cidade/UF que a conta já tinha salva: estado e cidade ficam em
    // branco (curinga) para o endereço guardado casar com o destino do simulador (cliente logado de outra cidade).
    $session = delirevey_get_wc_session();
    if ($session) {
        $addresses = (array) $session->get('delirevey_addresses', []);
        foreach (['billing', 'shipping'] as $prefix) {
            $addresses[$prefix] = ['country' => 'BR', 'state' => '', 'city' => '', 'postcode' => $postcode, 'neighborhood' => $data[$prefix . '_neighborhood']];
        }
        $session->set('delirevey_addresses', $addresses);
        $session->set('delirevey_address_source', 'shipping');
    }
    WC()->customer->save();
    return true;
}

add_action('wc_ajax_delirevey_bairro', function () {
    $cep = isset($_POST['cep']) ? wp_unslash($_POST['cep']) : '';
    $bairro = isset($_POST['bairro']) ? wp_unslash($_POST['bairro']) : '';
    delirevey_save_neighborhood($cep, $bairro) ? wp_send_json_success() : wp_send_json_error(null, 400);
});

add_action('wp_footer', function () {
    if (!is_product() && !is_cart() && !is_checkout()) {
        return;
    }
    $url = esc_url_raw(WC_AJAX::get_endpoint('delirevey_bairro'));
    ?>
    <style>.delirevey-bairro{display:flex;flex-wrap:wrap;gap:8px;margin:8px 0;text-align:left}.delirevey-bairro p{flex:0 0 100%;margin:0}.delirevey-bairro input{flex:1 1 160px;min-width:0;min-height:44px}.delirevey-bairro button{min-height:44px}</style>
    <script>
    (function () {
        function send(box) {
            var input = box.querySelector('input'), button = box.querySelector('button');
            if (!input.value.trim()) { input.focus(); return; }
            button.disabled = true;
            fetch(<?php echo wp_json_encode($url); ?>, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams({ cep: box.dataset.cep, bairro: input.value.trim() }) })
                .then(function (r) { if (!r.ok) throw new Error(); })
                .then(function () {
                    var simulator = box.closest('#wc-shipping-sim') && document.getElementById('wc-shipping-sim-form');
                    if (simulator) { simulator.requestSubmit(); return; }
                    var fields = document.querySelectorAll('#billing_neighborhood,#shipping_neighborhood');
                    if (fields.length && window.jQuery) {
                        fields.forEach(function (f) { f.value = input.value.trim(); });
                        window.jQuery(document.body).trigger('update_checkout');
                    } else { location.reload(); }
                })
                .catch(function () { button.disabled = false; box.querySelector('p').textContent = 'Não foi possível calcular agora. Tente de novo.'; });
        }
        document.addEventListener('click', function (e) { var b = e.target.closest('.delirevey-bairro button'); if (b) { e.preventDefault(); send(b.parentNode); } });
        document.addEventListener('keydown', function (e) { if (e.key === 'Enter' && e.target.closest('.delirevey-bairro')) { e.preventDefault(); send(e.target.parentNode); } });
    })();
    </script>
    <?php
});

function delirevey_session_hint()
{
    if (!function_exists('WC') || !WC()->customer || !WC()->cart || !WC()->cart->needs_shipping()) {
        return '';
    }
    $destination = WC()->cart->get_shipping_packages()[0]['destination'] ?? [];
    return delirevey_hint($destination['postcode'] ?? '', $destination['neighborhood'] ?? '');
}

foreach (['woocommerce_review_order_after_shipping', 'woocommerce_cart_totals_after_shipping'] as $hook) {
    add_action($hook, function () {
        $hint = delirevey_session_hint();
        if ($hint !== '') {
            echo '<tr class="delirevey-hint"><td colspan="2">' . $hint . '</td></tr>'; // escaped in delirevey_hint()
        }
    }, 5);
}

// Bairro que o visitante acabou de informar para ESTE CEP (sessão), sem depender de cidade/UF salvas na conta ou
// devolvidas pela consulta de CEP: é a escolha explícita dele naquele CEP.
function delirevey_session_bairro_for($postcode)
{
    $postcode = delirevey_postcode($postcode);
    $session = $postcode !== '' ? delirevey_get_wc_session() : null;
    foreach ((array) ($session ? $session->get('delirevey_addresses', []) : []) as $address) {
        if (delirevey_postcode($address['postcode'] ?? '') === $postcode && delirevey_address_text($address['neighborhood'] ?? '') !== '') {
            return delirevey_address_text($address['neighborhood']);
        }
    }
    return '';
}

function delirevey_simulator_bairro($cep)
{
    $b = delirevey_session_bairro_for($cep);
    return $b !== '' ? $b : delirevey_package_neighborhood(['country' => 'BR', 'postcode' => $cep]);
}

// O simulador monta o destino só com CEP/cidade/UF; passa o bairro explicitamente para o cálculo da entrega da loja.
add_filter('wc_shipping_simulator_destination_fields', function ($fields) {
    return $fields + ['neighborhood' => ''];
});
add_filter('wc_shipping_simulator_request_update_package', function ($package, $data) {
    if (is_object($package) && method_exists($package, 'set_destination')) {
        $package->set_destination(['neighborhood' => delirevey_simulator_bairro($data['postcode'] ?? '')]);
    }
    return $package;
}, 30, 2);

add_filter('wc_shipping_simulator_request_results_html', function ($html, $rates, $data) {
    $cep = $data['postcode'] ?? '';
    return $html . delirevey_hint($cep, delirevey_simulator_bairro($cep));
}, 10, 3);

// Suggest the configured neighbourhood spellings.
add_filter('woocommerce_checkout_fields', function ($fields) {
    foreach (['billing', 'shipping'] as $prefix) {
        if (isset($fields[$prefix][$prefix . '_neighborhood'])) {
            $fields[$prefix][$prefix . '_neighborhood']['custom_attributes']['list'] = 'delirevey-bairros';
        }
    }
    return $fields;
}, 2000);

add_action('wp_footer', function () {
    if (!is_checkout()) {
        return;
    }
    echo '<datalist id="delirevey-bairros">';
    foreach (delirevey_bairro_names(delirevey_rules()) as $name) {
        echo '<option value="' . esc_attr($name) . '"></option>';
    }
    echo '</datalist>';
});

add_filter('woocommerce_shipping_settings', function ($settings) {
    $settings[] = ['title' => 'Retirada na loja', 'type' => 'title', 'id' => 'delirevey_pickup'];
    $settings[] = [
        'title'   => 'CEPs com retirada',
        'type'    => 'textarea',
        'id'      => 'delirevey_pickup_ranges',
        'default' => DELIREVEY_PICKUP_DEFAULT,
        'desc'    => 'Uma faixa por linha (ex.: 11800000-11999999). Vazio usa o Vale do Ribeira.',
    ];
    $settings[] = ['type' => 'sectionend', 'id' => 'delirevey_pickup'];
    return $settings;
});

// Drop rates cached in customer sessions by the previous rules.
add_action('woocommerce_init', function () {
    if (get_option('delirevey_eligibility_version') !== '1') {
        WC_Cache_Helper::get_transient_version('shipping', true);
        update_option('delirevey_eligibility_version', '1');
    }
});
