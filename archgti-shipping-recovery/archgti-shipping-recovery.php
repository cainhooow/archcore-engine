<?php
/**
 * Plugin Name: ArchGTi Shipping Recovery
 * Description: Recupera a cotação nacional autorizada e classifica falhas do simulador.
 * Version: 1.1.0
 * Author: ArchGTi / Cainhooow
 * Requires Plugins: woocommerce, melhor-envio-cotacao
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * The Integrador may be connected before it has delivered its quotation token.
 * The merchant's production legacy credential remains usable for the same
 * shipping-calculate endpoint. Never replace a token received from Integrador.
 */
function archgti_shipping_quotation_token($pre)
{
    static $reading = false;
    if ($reading || get_option('melhor_envio_ui_mode') !== 'integrador') {
        return $pre;
    }
    $reading = true;
    $configured = get_option('melhor_envio_integrador_quotation_token', false);
    $reading = false;
    if (is_string($configured) && $configured !== '') {
        return $pre;
    }
    if (get_option('wpmelhorenvio_token_environment') !== 'production') {
        return $pre;
    }
    $token = get_option('wpmelhorenvio_token', '');
    if (!is_string($token) || $token === '') {
        return $pre;
    }
    $parts = explode('.', $token);
    if (count($parts) !== 3) {
        return $pre;
    }
    $claims = json_decode(base64_decode(strtr($parts[1], '-_', '+/'), true), true);
    if (!is_array($claims)
        || !isset($claims['exp'], $claims['scopes'])
        || !is_numeric($claims['exp'])
        || (int) $claims['exp'] <= time() + 60
        || !is_array($claims['scopes'])
        || !in_array('shipping-calculate', $claims['scopes'], true)) {
        return $pre;
    }
    return $token;
}
add_filter('pre_option_melhor_envio_integrador_quotation_token', 'archgti_shipping_quotation_token');

// A syntactically valid CEP can still be nonexistent. Keep lookup outages distinct.
add_action('wc_shipping_simulator_validate_request_data', function ($data) {
    if (($data['country'] ?? '') !== 'BR' || !class_exists('Shipping_Simulator\\Calculadora_Api')) {
        return;
    }
    $postcode = preg_replace('/\D/', '', (string) ($data['postcode'] ?? ''));
    if (strlen($postcode) !== 8) {
        return; // The simulator's own format validation supplies this error.
    }
    $cache_key = 'archgti_shipping_cep_' . $postcode;
    $cached = get_transient($cache_key);
    if ($cached === 'valid') {
        return;
    }
    if ($cached === 'nonexistent') {
        throw new Shipping_Simulator\Error('O CEP informado não existe. Confira o número e tente novamente.');
    }
    $response = wp_remote_get('https://viacep.com.br/ws/' . $postcode . '/json/', ['timeout' => 3]);
    if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (is_array($body) && !empty($body['cep'])) {
            set_transient($cache_key, 'valid', DAY_IN_SECONDS);
            return;
        }
        if (is_array($body) && !empty($body['erro'])) {
            set_transient($cache_key, 'nonexistent', HOUR_IN_SECONDS);
            throw new Shipping_Simulator\Error('O CEP informado não existe. Confira o número e tente novamente.');
        }
    }
    // ViaCEP outage: an independent positive lookup permits the quote.
    $lookup = Shipping_Simulator\Calculadora_Api::lookup_cep($postcode);
    if (!empty($lookup['status'])) {
        return;
    }
    throw new Shipping_Simulator\Error('Não foi possível consultar o CEP agora. Tente novamente mais tarde.');
}, 20);

function archgti_shipping_provider_status($set = null)
{
    static $status = 'unknown';
    if ($set !== null) {
        $status = $set;
    }
    return $status;
}

add_action('http_api_debug', function ($response, $context, $class, $args, $url) {
    if ($context !== 'response' || strpos($url, '/api/v2/me/shipment/calculate') === false) {
        return;
    }
    if (is_wp_error($response)) {
        archgti_shipping_provider_status('temporary');
        return;
    }
    $code = wp_remote_retrieve_response_code($response);
    if ($code === 401 || $code === 403) {
        archgti_shipping_provider_status('authentication');
        return;
    }
    if ($code !== 200) {
        archgti_shipping_provider_status('temporary');
        return;
    }
    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (!is_array($body)) {
        archgti_shipping_provider_status('temporary');
        return;
    }
    if ($body === []) {
        archgti_shipping_provider_status('no_coverage');
        return;
    }
    $all_outside = true;
    foreach ($body as $service) {
        if (!is_array($service) || !isset($service['error'])
            || stripos(remove_accents((string) $service['error']), 'nao atende este trecho') === false) {
            $all_outside = false;
            break;
        }
    }
    archgti_shipping_provider_status($all_outside ? 'no_coverage' : 'unknown');
}, 10, 5);

/**
 * Services chosen by the merchant. The account selection is not exposed to the store by the
 * provider API, so the store keeps its own list. Null means "never configured".
 */
function archgti_shipping_enabled_services(): ?array
{
    $stored = get_option('archgti_shipping_services', null);
    return is_array($stored) ? array_values(array_map('strval', $stored)) : null;
}

/** Applies to every Melhor Envio quote, whichever credential produced it. Other methods are untouched. */
function archgti_shipping_filter_rates($rates)
{
    $enabled = archgti_shipping_enabled_services();
    if ($enabled === null || !is_array($rates)) {
        return $rates;
    }
    foreach ($rates as $key => $rate) {
        if ($rate->get_method_id() !== 'melhor_envio') {
            continue;
        }
        $meta = $rate->get_meta_data();
        if (!in_array((string) ($meta['me_service_id'] ?? ''), $enabled, true)) {
            unset($rates[$key]);
            archgti_shipping_filtered(true);
        }
    }
    return $rates;
}
add_filter('woocommerce_package_rates', 'archgti_shipping_filter_rates', 100);

function archgti_shipping_filtered($set = null): bool
{
    static $filtered = false;
    if ($set !== null) {
        $filtered = (bool) $set;
    }
    return $filtered;
}

// Cached package rates live in customer sessions; a new selection must discard them.
function archgti_shipping_invalidate()
{
    if (class_exists('WC_Cache_Helper')) {
        WC_Cache_Helper::get_transient_version('shipping', true);
    }
}
add_action('add_option_archgti_shipping_services', 'archgti_shipping_invalidate');
add_action('update_option_archgti_shipping_services', 'archgti_shipping_invalidate');
add_action('delete_option_archgti_shipping_services', 'archgti_shipping_invalidate');

/** Services offered by the provider (id => name), cached for a day. */
function archgti_shipping_service_catalog(): array
{
    $cached = get_transient('archgti_shipping_service_catalog');
    if (is_array($cached) && $cached) {
        return $cached;
    }
    $token = get_option('melhor_envio_integrador_quotation_token') ?: get_option('wpmelhorenvio_token');
    $response = wp_remote_get('https://melhorenvio.com.br/api/v2/me/shipment/services', [
        'timeout' => 8,
        'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json', 'User-Agent' => 'ArchGTi Shipping'],
    ]);
    $body = is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200 ? null : json_decode(wp_remote_retrieve_body($response), true);
    $catalog = [];
    foreach (is_array($body) ? $body : [] as $service) {
        if (isset($service['id'], $service['name'])) {
            $catalog[(string) $service['id']] = trim(sanitize_text_field(($service['company']['name'] ?? '') . ' ' . $service['name']));
        }
    }
    if ($catalog) {
        set_transient('archgti_shipping_service_catalog', $catalog, DAY_IN_SECONDS);
    }
    return $catalog;
}

add_filter('woocommerce_get_sections_shipping', function ($sections) {
    $sections['archgti_services'] = 'Transportadoras Melhor Envio';
    return $sections;
});
add_filter('woocommerce_get_settings_shipping', function ($settings, $section = '') {
    if ($section !== 'archgti_services') {
        return $settings;
    }
    $options = archgti_shipping_service_catalog();
    foreach (archgti_shipping_enabled_services() ?? [] as $id) {
        $options[$id] = $options[$id] ?? 'Serviço ' . $id; // Keep the choice if the catalog is unavailable.
    }
    return [
        ['type' => 'title', 'id' => 'archgti_shipping', 'title' => 'Transportadoras mostradas aos clientes', 'desc' => 'Só os serviços marcados aqui aparecem no produto, no carrinho e no checkout, e apenas quando atendem o CEP e o pacote. Entrega local e retirada não mudam. O painel do Melhor Envio não envia essa escolha para a loja: ao mudar lá, mude aqui também.'],
        ['type' => 'multiselect', 'id' => 'archgti_shipping_services', 'title' => 'Serviços habilitados', 'class' => 'wc-enhanced-select', 'options' => $options],
        ['type' => 'sectionend', 'id' => 'archgti_shipping'],
    ];
}, 10, 2);

// An empty result is not evidence that the address lies outside carrier coverage.
add_filter('wc_shipping_simulator_no_results_notice', function ($notice) {
    if (get_option('melhor_envio_ui_mode') !== 'integrador') {
        return $notice;
    }
    if (!get_option('melhor_envio_integrador_quotation_token')) {
        return 'Não foi possível consultar as transportadoras: a integração de frete precisa ser reconectada. Tente novamente mais tarde.';
    }
    if (archgti_shipping_filtered()) {
        return 'As transportadoras que a loja usa não atendem este CEP no momento.';
    }
    $provider_status = archgti_shipping_provider_status();
    if ($provider_status === 'authentication') {
        return 'Não foi possível consultar as transportadoras: a autorização da integração de frete falhou. Tente novamente mais tarde.';
    }
    if ($provider_status === 'temporary') {
        return 'A consulta às transportadoras está temporariamente indisponível. Tente novamente mais tarde.';
    }
    $product_id = isset($_POST['variation_id']) ? absint(wp_unslash($_POST['variation_id'])) : 0;
    if (!$product_id) {
        $product_id = isset($_POST['product_id']) ? absint(wp_unslash($_POST['product_id'])) : 0;
    }
    $product = $product_id ? wc_get_product($product_id) : false;
    if ($product && (!$product->get_weight() || !$product->get_length() || !$product->get_width() || !$product->get_height())) {
        return 'Não foi possível calcular o frete: faltam peso ou medidas de envio deste produto. Entre em contato com a loja.';
    }
    if ($provider_status === 'no_coverage') {
        return 'Não há transportadoras disponíveis para este CEP no momento.';
    }
    return 'Não foi possível confirmar opções de frete para este CEP agora. Tente novamente mais tarde ou entre em contato com a loja.';
});

register_activation_hook(__FILE__, function () {
    if (class_exists('WC_Cache_Helper')) {
        WC_Cache_Helper::get_transient_version('shipping', true);
    }
});
